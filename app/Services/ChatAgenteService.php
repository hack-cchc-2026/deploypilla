<?php
namespace App\Services;

final class ChatAgenteService
{
    public function __construct(private PedidosService $pedidos, private ?array $ia = null)
    {
        $this->ia ??= (require BASE_PATH . '/config/mensajeria.php')['agente'];
    }

    private static function normalizar(string $texto): string
    {
        $texto = strtr(mb_strtolower($texto), ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u']);
        return trim(preg_replace('/[^\p{L}\d]+/u', ' ', $texto));
    }

    private function intencion(string $q): ?string
    {
        $patrones = [
            'atrasos'=>'atras|retras|tardi|vencid|demor',
            'stock'=>'stock|existencias',
            'recepcion'=>'faltant|diferencia|inconform|recepcion|recepciones|rechaz|parcial|dañ',
            'preparacion'=>'prepar|empac',
            'puntualidad'=>'puntual|a tiempo|ventana|anticipad',
            'ruta'=>'en ruta|en camino|viajando',
            'general'=>'proveedor|compara|comportamiento|desempeño|rendimiento|resumen|analiza|analisis|riesgo|problema|incumplimiento|cumplimiento|incidencia|prioriza|desglose',
            'lista'=>'pedidos?|ordenes|entregas?|retiros?|estado|lista|despachos?',
        ];
        foreach ($patrones as $nombre=>$patron) {
            if (preg_match('/\b(?:' . $patron . ')/u', $q)) {
                return $nombre;
            }
        }
        if (!$this->ia['habilitado']) {
            return null;
        }
        // El modelo solo clasifica la pregunta. No recibe registros ni controla filtros o SQL.
        try {
            $ia = new AgenteService(['timeout_seg'=>8, 'max_tokens'=>64] + $this->ia);
            $json = $ia->responder('Clasifica la pregunta logística. Devuelve solo {"tipo":"valor"}. Valores permitidos: '
                . implode(', ', array_keys($patrones)) . '. Para otros temas, acciones o dudas usa desconocido.',
                [['role'=>'user','content'=>$q]], true);
            $tipo = json_decode($json, true)['tipo'] ?? null;
            return is_string($tipo) && isset($patrones[$tipo]) ? $tipo : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function periodo(string $texto, string $q): array
    {
        $hoy = new \DateTimeImmutable('today', new \DateTimeZone('America/Santiago'));
        if (preg_match_all('~\b(?:\d{4}-\d{2}-\d{2}|\d{2}/\d{2}/\d{4})\b~', $texto, $m)) {
            $fechas = [];
            foreach ($m[0] as $valor) {
                $fmt = str_contains($valor, '/') ? 'd/m/Y' : 'Y-m-d';
                $fecha = \DateTimeImmutable::createFromFormat('!' . $fmt, $valor);
                if (!$fecha || $fecha->format($fmt) !== $valor) {
                    throw new \DomainException('Indica una fecha válida en formato DD/MM/AAAA.');
                }
                $fechas[] = $fecha->format('Y-m-d');
            }
            if (count($fechas) > 2 || $fechas[0] > end($fechas)) {
                throw new \DomainException('Indica una fecha o un intervalo ordenado de inicio a fin.');
            }
            return [$fechas[0], end($fechas)];
        }
        $fin = $hoy;
        if (preg_match('/\bultimos? (\d{1,4}) dias?\b/', $q, $m)) {
            $inicio = $hoy->modify('-' . max(0, (int) $m[1] - 1) . ' days');
        } elseif (str_contains($q, 'este mes')) {
            $inicio = $hoy->modify('first day of this month');
        } elseif (str_contains($q, 'mes pasado')) {
            $inicio = $hoy->modify('first day of last month');
            $fin = $hoy->modify('last day of last month');
        } elseif (str_contains($q, 'esta semana')) {
            $inicio = $hoy->modify('monday this week');
        } elseif (preg_match('/\b(hoy|ayer)\b/', $q, $m)) {
            $inicio = $fin = $m[1] === 'ayer' ? $hoy->modify('-1 day') : $hoy;
        } else {
            return [];
        }
        return [$inicio->format('Y-m-d'), $fin->format('Y-m-d')];
    }

    private static function nombres(string $q, array $filas, string $campo): array
    {
        $coinciden = [];
        foreach (array_column($filas, $campo, 'Id' . $campo) as $id=>$nombre) {
            $clave = preg_replace('/ (ltda|s a|spa)$/', '', self::normalizar($nombre));
            if ($clave !== '' && str_contains(" $q ", " $clave ")) {
                $coinciden[$id] = $nombre;
            }
        }
        return $coinciden;
    }

    public function responder(array $ctx, string $pregunta, array $anterior): array
    {
        $q = self::normalizar($pregunta);
        if (preg_match('/\b(envia(?:r|le)?|manda(?:r|le)?|genera(?:r)?|cambia(?:r)?|modifica(?:r)?|borra(?:r)?|elimina(?:r)?|aprueba|contacta(?:r)?|crea(?:r)?|cierra|confirma(?:r)?)\b/u', $q)) {
            return ['Este chat es de consulta. No cambia órdenes, genera enlaces ni contacta a proveedores.', $anterior];
        }
        $model = $this->pedidos->model();
        $filas = $model->datosChat($ctx['alcance']);
        if (!$filas) {
            return ['No hay órdenes visibles para analizar.', []];
        }
        if (preg_match_all('~\bOC[-_][\p{L}\d][\p{L}\d./_-]*~iu', $pregunta, $m)) {
            $folios = array_unique(array_map(static fn($v) => mb_strtoupper(rtrim($v, '.')), $m[0]));
            $seleccion = array_filter($filas, static fn($p) => in_array(mb_strtoupper($p['NumeroOC']), $folios, true));
            if (count($seleccion) !== count($folios)) {
                return ['No encontré todos los folios entre tus órdenes visibles. Revisa el número completo.', $anterior];
            }
            if (count($seleccion) > 5) {
                return ['Consulta hasta cinco folios a la vez para ver su detalle.', $anterior];
            }
            $textos = [];
            foreach ($seleccion as $p) {
                $textos[] = AnalisisProveedores::detalle($p, $model->items((int) $p['IdOrdenCompra']));
            }
            return [implode("\n\n", $textos), ['folios'=>array_values($folios), 'tipo'=>'detalle']];
        }
        $obras = self::nombres($q, $filas, 'Obra');
        $proveedores = self::nombres($q, $filas, 'Proveedor');
        try {
            $periodo = self::periodo($pregunta, $q);
        } catch (\DomainException $e) {
            return [$e->getMessage(), $anterior];
        }
        $objetivo = match (true) {
            (bool) preg_match('/\b(primero|urgente|priori\w*|recom\w*|que hago|que debo hacer|que accion\w*)\b/u', $q) => 'prioridad',
            (bool) preg_match('/\b(por que|causa\w*|motivo\w*|explica\w*)\b/u', $q) => 'causas',
            (bool) preg_match('/\b(compara\w*|mejor|peor|ranking)\b/u', $q) => 'comparacion',
            default => 'diagnostico',
        };
        $desglose = (bool) preg_match('/\b(desglose|informe completo|fichas|uno por uno|detalle por proveedor)\b/', $q);
        $repregunta = in_array($objetivo, ['prioridad','causas'], true) || $desglose;
        $seguir = $repregunta || preg_match('/^(y |tambien |de esos |de esas |en |solo |para )|\b(es[ae]s?|mism[oa]s?|sus|alli|ahi)\b/u', $q);
        $excluir = [];
        if ($seguir && !empty($anterior['folios'])) {
            $previas = array_filter($filas, static fn($p) => in_array(mb_strtoupper($p['NumeroOC']), $anterior['folios'], true));
            if (!$previas) {
                return ['La selección anterior ya no está disponible.', []];
            }
            if (str_contains($q, 'obra') && !str_contains($q, 'proveedor') && !$obras) {
                $obras = array_column($previas, 'Obra', 'IdObra');
            } elseif (!$proveedores && !$obras) {
                $proveedores = array_column($previas, 'Proveedor', 'IdProveedor');
            }
            if (str_contains($q, 'otras obras')) {
                $excluir = array_column($previas, 'Obra', 'IdObra');
            }
        }
        if ($seguir) {
            if (str_contains($q, 'otras obras') && !$excluir) {
                $excluir = $anterior['obras'] ?? [];
            } elseif (!$obras && !str_contains($q, 'todas las obras')) {
                $excluir = $anterior['excluir'] ?? $excluir;
            }
            $obras = $obras ?: ($anterior['obras'] ?? []);
            $proveedores = $proveedores ?: ($anterior['proveedores'] ?? []);
            $periodo = $periodo ?: ($anterior['periodo'] ?? []);
        }
        if (preg_match('/\b(todas las obras|otras obras)\b/', $q)) {
            $obras = [];
        }
        if (str_contains($q, 'todos los proveedores')) {
            $proveedores = [];
        }
        if ((!$obras && preg_match('/\bobra (?!de\b|en\b|con\b|tiene\b|es\b)\w+/u', $q))
            || (!$proveedores && !$repregunta && preg_match('/\bproveedor (?!se\b|con\b|mas\b|que\b|tiene\b|tuvo\b|en\b|de\b|es\b|por\b|cumpl\w*|tarda\w*)\w+/u', $q))) {
            return ['No pude identificar el nombre. Indica la obra o la empresa tal como figura en la OC.', $anterior];
        }
        $tipo = $repregunta && !preg_match('/\b(stock|recepcion|preparacion|puntualidad|atrasos?)\b/', $q)
            ? ($anterior['tipo'] ?? 'general') : $this->intencion($q);
        if ($tipo === 'detalle' || ($repregunta && $tipo === 'lista')) $tipo = 'general';
        if (!$tipo && ($seguir || $obras || $proveedores || $periodo)) {
            $tipo = $anterior['tipo'] ?? 'general';
            if ($tipo === 'detalle') {
                $tipo = 'general';
            }
        }
        if (!$tipo) {
            return ['Puedo revisar un folio, listar pedidos en ruta o comparar proveedores. ¿Qué quieres consultar?', $anterior];
        }
        $contexto = compact('tipo','obras','proveedores','periodo','excluir');
        $filas = array_filter(AnalisisProveedores::operativos($filas), static function ($p) use ($obras, $proveedores, $periodo, $excluir) {
            $dia = AnalisisProveedores::fecha($p['FechaCreacion'], 'Y-m-d');
            return !isset($excluir[$p['IdObra']]) && (!$obras || isset($obras[$p['IdObra']])) && (!$proveedores || isset($proveedores[$p['IdProveedor']]))
                && (!$periodo || ($dia >= $periodo[0] && $dia <= $periodo[1]));
        });
        $ambito = implode(' · ', array_filter([implode(', ', $obras), $excluir ? 'Excepto ' . implode(', ', $excluir) : '', implode(', ', $proveedores),
            $periodo ? 'Registro: ' . implode(' a ', $periodo) . ' (Chile)' : 'Todo el historial']));
        if (!$filas) {
            return [$ambito . "\nNo hay pedidos operativos para esta selección.", $contexto];
        }
        if ($tipo === 'ruta' && $repregunta) {
            $filas = array_filter($filas, static fn($p) => $p['EstadoActual'] === 'EN_RUTA');
            if (!$filas) return ['No hay pedidos en ruta para esta selección.', $contexto];
            $tipo = 'general';
        }
        if ($desglose) {
            $texto = AnalisisProveedores::comparar($filas, 'general');
        } elseif (in_array($tipo, ['ruta','lista'], true)) {
            $lineas = [];
            foreach ($filas as $p) {
                $tardia = AnalisisProveedores::llegada($p) === 'tardia';
                $pendiente = !$p['Llegada'] && $p['VentanaHasta'] && strtotime($p['VentanaHasta']) < time()
                    && !in_array($p['EstadoActual'], PedidosService::ESTADOS_FINALES, true);
                if ($tipo === 'ruta' && $p['EstadoActual'] !== 'EN_RUTA') {
                    continue;
                }
                $nota = $tardia ? ' · Llegada tardía' : ($pendiente ? ' · Ventana vencida sin llegada registrada' : '');
                $lineas[] = "{$p['NumeroOC']} · {$p['Proveedor']} · {$p['Obra']}\n" . PedidosService::etiquetaEstado($p['EstadoActual']) . $nota;
            }
            $texto = $lineas ? implode("\n\n", $lineas) : 'No hay pedidos que coincidan con esa condición.';
        } else {
            $texto = (new DiagnosticoProveedores($model, $this->ia))->responder($filas, $tipo, $objetivo);
        }
        return [$ambito . "\n\n" . $texto, $contexto];
    }
}
