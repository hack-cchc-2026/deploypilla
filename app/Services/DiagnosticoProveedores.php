<?php
namespace App\Services;

use App\Models\PedidosModel;

final class DiagnosticoProveedores
{
    public function __construct(private PedidosModel $model, private array $ia) {}

    private function diferencia(array $p, bool $stock): string
    {
        $lineas = [];
        foreach ($this->model->items((int) $p['IdOrdenCompra']) as $item) {
            $base = $item[$stock ? 'CantidadSolicitada' : 'CantidadDespachada'];
            $real = $item[$stock ? 'CantidadDespachada' : 'CantidadRecibida'];
            if ($real === null || $base === null || $real >= $base) {
                continue;
            }
            $lineas[] = $item['Descripcion'] . ': ' . (float) $real . ' de ' . (float) $base
                . ' (faltan ' . round($base - $real, 3) . ')';
        }
        return implode('; ', $lineas);
    }

    public function evaluar(array $filas, string $tipo): array
    {
        $conteo = ['enVentana'=>0,'anticipada'=>0,'tardia'=>0,'sinLlegada'=>0,'sinVentana'=>0,'vencida'=>0];
        $casos = $duraciones = [];
        $grupos = [];
        foreach ($filas as $p) {
            $id = $p['IdProveedor'];
            $grupos[$id] = ($grupos[$id] ?? 0) + 1;
            $llegada = AnalisisProveedores::llegada($p);
            $conteo[$llegada ?? ($p['Llegada'] ? 'sinVentana' : 'sinLlegada')]++;
            $estado = $p['EstadoActual'];
            $abierto = !in_array($estado, ['CERRADA','INGRESADO_A_BODEGA','RECEPCION_CONFORME'], true);
            $vencida = $abierto && !$p['Llegada'] && $p['VentanaHasta'] && strtotime($p['VentanaHasta']) < time();
            $conteo['vencida'] += (int) $vencida;
            $riesgos = [];
            if ($p['Diferencia'] && in_array($tipo, ['general','recepcion'], true)) {
                $riesgos['recepcion'] = $abierto && in_array($estado, ['RECEPCION_PARCIAL','RECEPCION_RECHAZADA','EN_DISPUTA_O_REPOSICION'], true);
            }
            if ($p['StockParcial'] && in_array($tipo, ['general','stock'], true)) {
                $riesgos['stock'] = $estado === 'REVISION_CON_DIFERENCIAS';
            }
            if (in_array($tipo, ['general','puntualidad','atrasos'], true)) {
                if ($vencida) $riesgos['vencida'] = true;
                if ($llegada === 'tardia') $riesgos['tardia'] = false;
                if ($estado === 'INCIDENCIA_RUTA') $riesgos['incidencia'] = true;
            }
            if ($p['Inicio'] && $p['Listo']) {
                $seg = strtotime($p['Listo']) - strtotime($p['Inicio']);
                if ($seg >= 0) $duraciones[] = ['seg'=>$seg, 'pedido'=>$p];
            }
            foreach ($riesgos as $clase=>$pendiente) {
                $casos[] = compact('clase','pendiente') + ['pedido'=>$p];
            }
        }
        usort($casos, static fn($a,$b) => [$b['pendiente'], $b['clase']==='recepcion'] <=> [$a['pendiente'], $a['clase']==='recepcion']);
        usort($duraciones, static fn($a,$b) => $b['seg'] <=> $a['seg']);
        return compact('conteo','grupos','casos','duraciones') + [
            'stock'=>array_sum(array_column($filas,'StockParcial')), 'revisiones'=>array_sum(array_column($filas,'Revisado')),
            'diferencias'=>array_sum(array_column($filas,'Diferencia')), 'inspecciones'=>array_sum(array_column($filas,'Inspeccion')),
        ];
    }

    private function explicar(array $caso): string
    {
        $p = $caso['pedido'];
        $pendiente = $caso['pendiente'];
        [$hecho,$accion] = match ($caso['clase']) {
            'recepcion'=>['Recepción con diferencias', 'Contrasta la guía con el acta de recepción y acuerda cómo resolver la diferencia.'],
            'stock'=>['Stock parcial', 'Confirma el saldo y la fecha de reposición antes de coordinar el retiro.'],
            'vencida'=>['Ventana vencida sin llegada registrada', 'Verifica la ubicación y solicita una nueva estimación.'],
            'incidencia'=>['Incidencia en ruta', 'Consulta al transportista por el impacto en la llegada.'],
            'tardia'=>['Llegada posterior al cierre de la ventana', 'Compara salida y llegada antes de atribuir el retraso.'],
        };
        if ($pendiente && in_array($caso['clase'], ['recepcion','stock'], true)) {
            $detalle = $this->diferencia($p, $caso['clase'] === 'stock');
            if ($detalle) $hecho .= ' · ' . $detalle;
        } elseif (!$pendiente && $caso['clase'] !== 'tardia') {
            $accion = 'Es un antecedente; el estado actual es ' . PedidosService::etiquetaEstado($p['EstadoActual']) . '.';
        }
        return "{$p['Proveedor']} · {$p['NumeroOC']} · {$p['Obra']}\n{$hecho}. {$accion}";
    }

    private function interpretar(array $d, string $tipo, string $objetivo): ?array
    {
        if (empty($this->ia['habilitado'])) return null;
        $hallazgos = [];
        $proveedores = [];
        foreach (array_slice($d['casos'], 0, 15) as $i=>$caso) {
            $id = $caso['pedido']['IdProveedor'];
            $proveedores[$id] ??= 'P' . count($proveedores);
            $hallazgos['H'.$i] = [
                'tipo'=>$caso['clase'], 'pendiente'=>$caso['pendiente'],
                'grupo'=>$proveedores[$id], 'muestraGrupo'=>$d['grupos'][$id],
            ];
        }
        $entrada = [
            'tema'=>$tipo, 'objetivo'=>$objetivo, 'pedidos'=>array_sum($d['grupos']),
            'proveedores'=>count($d['grupos']), 'hallazgos'=>$hallazgos,
        ];
        if (in_array($tipo, ['general','puntualidad','atrasos'], true)) $entrada['llegadas'] = $d['conteo'];
        if (in_array($tipo, ['general','stock'], true)) $entrada['stockParcial'] = [$d['stock'],$d['revisiones']];
        if (in_array($tipo, ['general','recepcion'], true)) $entrada['recepcionesConDiferencias'] = [$d['diferencias'],$d['inspecciones']];
        if ($tipo === 'preparacion') {
            $entrada['preparacionesCompletas'] = count($d['duraciones']);
            $entrada['maximoSegundos'] = $d['duraciones'][0]['seg'] ?? null;
        }
        $instruccion = <<<'PROMPT'
Analiza los indicadores logísticos en español de Chile. Los pares son [casos, base].
Devuelve solo JSON {"orden":["H0"],"lectura":"..."}.
Ordena todos los identificadores H presentes, sin repetir ni inventar, pendientes antes de antecedentes.
En lectura responde al objetivo en dos frases breves: interpreta el riesgo y recomienda una comprobación concreta,
sin listar datos. Si piden prioridad, justifica qué atender primero. Si piden causas, separa evidencia de hipótesis.
Si hay pendientes, centra la lectura en el impacto de resolverlos, no en los horarios. No repitas las cifras.
Expresa causas posibles en condicional. Nunca deduzcas fallas de coordinación solo por anticipos.
No incluyas identificadores, números, nombres, enlaces ni fechas en lectura; se añaden localmente.
Una llegada anticipada no es un atraso. La falta de llegada no implica atraso. No atribuyas culpas,
no infieras tendencias de un solo caso ni afirmes que se ejecutaron acciones. Si faltan datos, indícalo.
PROMPT;
        try {
            $agente = new AgenteService(['timeout_seg'=>12, 'max_tokens'=>360] + $this->ia);
            $json = $agente->responder($instruccion, [['role'=>'user','content'=>json_encode($entrada, JSON_THROW_ON_ERROR)]], true);
            $salida = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
            $orden = $salida['orden'] ?? null;
            $lectura = $salida['lectura'] ?? null;
            if (!is_array($orden) || !array_is_list($orden) || count($orden) !== count($hallazgos)
                || !is_string($lectura) || trim($lectura) === '' || mb_strlen($lectura) > 550
                || preg_match('~\d|https?:|www\.|@|[<>]~iu', $lectura)) return null;
            $casos = [];
            $historico = false;
            foreach ($orden as $clave) {
                if (!is_string($clave) || !isset($hallazgos[$clave])) return null;
                $caso = $d['casos'][(int) substr($clave, 1)];
                if ($historico && $caso['pendiente']) return null;
                $historico = !$caso['pendiente'];
                $casos[] = $caso;
                unset($hallazgos[$clave]);
            }
            return ['lectura'=>trim($lectura),'casos'=>array_merge($casos, array_slice($d['casos'], 15))];
        } catch (\Throwable) {
            return null;
        }
    }

    public function responder(array $filas, string $tipo, string $objetivo): string
    {
        $d = $this->evaluar($filas, $tipo);
        $c = $d['conteo'];
        $n = count($filas);
        $resumen = [];
        if (in_array($tipo, ['general','recepcion'], true)) {
            $resumen[] = $d['inspecciones'] ? "Recepción: {$d['diferencias']} con diferencias de {$d['inspecciones']} inspecciones resueltas."
                : 'Todavía no hay inspecciones resueltas.';
        }
        if (in_array($tipo, ['general','stock'], true)) {
            $resumen[] = $d['revisiones'] ? "Stock parcial: {$d['stock']} de {$d['revisiones']} revisiones con resultado."
                : 'Todavía no hay resultados de stock.';
        }
        if (in_array($tipo, ['general','puntualidad','atrasos'], true)) {
            $resumen[] = "Llegadas: {$c['tardia']} tardías, {$c['anticipada']} anticipadas y {$c['enVentana']} dentro de ventana."
                . " Sin llegada registrada: {$c['sinLlegada']}; con ventana vencida y pedido abierto: {$c['vencida']}."
                . ($c['sinVentana'] ? " Sin ventana comparable: {$c['sinVentana']}." : '');
            if ($c['anticipada']) $resumen[] = 'Llegar antes no es un atraso. Revisa si la obra podía recibir fuera de horario.';
        }
        if ($tipo === 'preparacion') {
            $tiempos = $d['duraciones'];
            if (!$tiempos) return 'No hay preparaciones con inicio y fin registrados para comparar.';
            $max = $tiempos[0];
            $resumen[] = count($tiempos) . " de {$n} casos tienen tiempos completos.";
            $resumen[] = $max['seg'] < 60 ? 'Todos duran menos de un minuto. Verifica las marcas de tiempo antes de comparar proveedores.'
                : "Mayor tiempo observado: {$max['pedido']['Proveedor']} · {$max['pedido']['NumeroOC']} (" . round($max['seg']/60,1) . ' min).';
        }
        $interpretacion = $this->interpretar($d, $tipo, $objetivo);
        $casos = $interpretacion['casos'] ?? $d['casos'];
        $limite = $objetivo === 'prioridad' ? 1 : 3;
        $bloques = [];
        foreach (array_slice($casos, 0, $limite) as $i=>$caso) {
            $bloques[] = ($i+1) . '. ' . $this->explicar($caso);
        }
        $nota = count($d['grupos']) . (count($d['grupos']) === 1 ? ' proveedor' : ' proveedores')
            . " · {$n}" . ($n === 1 ? ' caso.' : ' casos.');
        if (max($d['grupos']) === 1) $nota .= ' Solo hay un caso por proveedor; no se puede establecer recurrencia.';
        if ($objetivo === 'causas') {
            array_unshift($bloques, 'Los registros muestran qué ocurrió, no quién lo causó.');
        } elseif ($casos) {
            array_unshift($bloques, $casos[0]['pendiente'] ? 'Revisaría primero los casos pendientes:' : 'Antecedentes para revisar:');
        }
        if ($interpretacion) $bloques[] = 'Interpretación de IA para verificar: ' . $interpretacion['lectura'];
        else $nota .= ' Análisis local.';
        if ($casos && $objetivo === 'prioridad') $resumen = [];
        if (count($casos) > $limite) $bloques[] = 'Otros hallazgos: ' . (count($casos)-$limite) . '. Pide el desglose para revisarlos.';
        return implode("\n\n", [...$bloques, implode("\n", $resumen), $nota]);
    }
}
