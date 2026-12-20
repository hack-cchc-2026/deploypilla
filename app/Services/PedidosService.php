<?php
/**
 * ObraSync - Servicio del módulo Pedidos (trazabilidad de órdenes de compra)
 *
 * Reúne las reglas de negocio: máquina de estados (datos en prc.PedidosTransiciones),
 * permisos por rol y por fila, validaciones (ETA, cantidades por ítem, evidencia),
 * registro inmutable de eventos, evaluación de riesgo y alertas, e indicadores por proveedor.
 *
 * La identidad y el rol del actor SIEMPRE salen de la sesión (contexto), nunca del cliente.
 * Lo usan el controlador web, el proceso en segundo plano (alertas) y el asistente de IA,
 * que solo propone: ejecuta siempre una persona.
 */

namespace App\Services;

use App\Core\Audit;
use App\Core\Logger;
use App\Models\PedidosModel;

class PedidosService
{
    public const ESTADOS_FINALES = ['RECHAZADA', 'INGRESADO_A_BODEGA', 'CERRADA'];
    private const TZ = 'America/Santiago';

    /** Nombre del rol en sis.Roles → código de actor en la máquina de estados. */
    private const ROL_A_ACTOR = [
        'comprador'     => 'EMISOR',
        'aprobador'     => 'APROBADOR',
        'proveedor'     => 'BODEGA_ORIGEN',
        'repartidor'    => 'REPARTIDOR',
        'recepcionista' => 'RECEPCIONISTA',
    ];

    private PedidosModel $model;
    private array $cfg;
    private ?array $cacheTransiciones = null;

    public function __construct(?PedidosModel $model = null, ?array $cfg = null)
    {
        $this->model = $model ?? new PedidosModel();
        $this->cfg   = $cfg ?? require BASE_PATH . '/config/pedidos.php';
    }

    public function config(): array
    {
        return $this->cfg;
    }

    public function model(): PedidosModel
    {
        return $this->model;
    }

    // ========================================================
    // CONTEXTO DEL USUARIO (rol y visibilidad)
    // ========================================================

    /**
     * @return array{idUsuario:string, esAdmin:bool, actores:string[], alcance:array, idContacto:?int, solo_lectura:bool}
     */
    public function contexto(string $idUsuario): array
    {
        $nombres = array_map(fn($n) => mb_strtolower(trim((string) $n)), $this->model->rolesDeUsuario($idUsuario));
        $esAdmin = in_array('admin', $nombres, true);

        $actores = [];
        foreach ($nombres as $n) {
            if (isset(self::ROL_A_ACTOR[$n])) {
                $actores[] = self::ROL_A_ACTOR[$n];
            }
        }
        $actores = array_values(array_unique($actores));

        // Quien tiene algún rol interno (admin, operador, auditor, comprador, aprobador, recepcionista) ve todo.
        // Proveedor y repartidor ven solo lo suyo (visibilidad por fila, verificada en el backend).
        $soloExternos = $nombres !== [] && !array_diff($nombres, ['proveedor', 'repartidor']);
        $contacto = in_array('proveedor', $nombres, true) ? $this->model->contactoDeUsuario($idUsuario) : null;

        $alcance = ['todos' => !$soloExternos && $nombres !== []];
        if ($soloExternos) {
            if ($contacto) {
                $alcance['idContacto'] = (int) $contacto['IdContacto'];
            }
            if (in_array('repartidor', $nombres, true)) {
                $alcance['idUsuario'] = $idUsuario;
            }
        }

        return [
            'idUsuario'  => $idUsuario,
            'esAdmin'    => $esAdmin,
            'actores'    => $actores,
            'alcance'    => $alcance,
            'idContacto' => $contacto ? (int) $contacto['IdContacto'] : null,
        ];
    }

    /**
     * Contexto interno del sistema (sin usuario): solo puede ejecutar las
     * transiciones con rol SISTEMA (p.ej. la aprobación automática del correo).
     */
    public function contextoSistema(): array
    {
        return [
            'idUsuario'  => null,
            'esAdmin'    => false,
            'actores'    => ['SISTEMA'],
            'alcance'    => ['todos' => true],
            'idContacto' => null,
        ];
    }

    private function tieneActor(array $ctx, string $actor): bool
    {
        return $ctx['esAdmin'] || in_array($actor, $ctx['actores'], true);
    }

    /** ¿Puede el usuario actuar con ese rol sobre este pedido concreto? */
    public function puedeActuarComo(array $ctx, string $actor, array $p): bool
    {
        if (!$this->tieneActor($ctx, $actor)) {
            return false;
        }
        if ($ctx['esAdmin']) {
            return !($actor === 'APROBADOR' && strcasecmp((string) $p['IdEmisor'], $ctx['idUsuario']) === 0); // BR-07 también para admin
        }
        return match ($actor) {
            'EMISOR'        => strcasecmp((string) $p['IdEmisor'], $ctx['idUsuario']) === 0,
            'APROBADOR'     => strcasecmp((string) $p['IdEmisor'], $ctx['idUsuario']) !== 0, // BR-07
            'BODEGA_ORIGEN' => $ctx['idContacto'] !== null && (int) $p['IdProveedor'] === $ctx['idContacto'],
            'REPARTIDOR'    => $p['IdRepartidor'] !== null
                ? strcasecmp((string) $p['IdRepartidor'], (string) $ctx['idUsuario']) === 0
                : ($ctx['alcance']['despacho'] ?? null) === (int) $p['IdOrdenCompra'],
            'RECEPCIONISTA' => true,
            'SISTEMA'       => true, // solo lo trae el contexto interno (contextoSistema)
            default         => false,
        };
    }

    public function visible(array $ctx, array $p): bool
    {
        if (isset($ctx['alcance']['despacho'])) {
            return $ctx['alcance']['despacho'] === (int) $p['IdOrdenCompra'];
        }
        if (!empty($ctx['alcance']['todos'])) {
            return true;
        }
        if (!empty($ctx['alcance']['idContacto']) && (int) $p['IdProveedor'] === (int) $ctx['alcance']['idContacto']) {
            return true;
        }
        return !empty($ctx['alcance']['idUsuario'])
            && $p['IdRepartidor'] !== null
            && strcasecmp((string) $p['IdRepartidor'], (string) $ctx['alcance']['idUsuario']) === 0;
    }

    // ========================================================
    // MÁQUINA DE ESTADOS
    // ========================================================

    private function transiciones(): array
    {
        return $this->cacheTransiciones ??= $this->model->transiciones();
    }

    /** Transiciones que ESTE usuario puede ejecutar ahora sobre el pedido. */
    public function transicionesDisponibles(array $ctx, array $p): array
    {
        $salida = [];
        foreach ($this->transiciones() as $t) {
            if ($t['EstadoOrigen'] !== $p['EstadoActual'] || isset($salida[$t['EstadoDestino']])) {
                continue;
            }
            if ($this->puedeActuarComo($ctx, $t['Rol'], $p)) {
                $salida[$t['EstadoDestino']] = [
                    'estadoNuevo'        => $t['EstadoDestino'],
                    'etiqueta'           => $t['Etiqueta'],
                    'rol'                => $t['Rol'],
                    'requiereEta'        => (bool) $t['RequiereEta'],
                    'requiereObservacion' => (bool) $t['RequiereObservacion'],
                    'requiereEvidencia'  => (bool) $t['RequiereEvidencia'],
                    'items'              => $t['ItemsRequeridos'],
                    'requiereRepartidor' => $t['EstadoDestino'] === 'ENTREGADO_A_TRANSPORTISTA',
                ];
            }
        }
        return array_values($salida);
    }

    /** Roles que deben actuar a continuación (quién tiene la pelota). @return string[] */
    public function siguientesActores(string $estado): array
    {
        $roles = [];
        foreach ($this->transiciones() as $t) {
            if ($t['EstadoOrigen'] === $estado) {
                $roles[$t['Rol']] = true;
            }
        }
        return array_keys($roles);
    }

    // ========================================================
    // FECHAS Y NORMALIZACIÓN
    // ========================================================

    private static function ahora(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone(self::TZ));
    }

    /** Fecha leída de la BD (o null). */
    private static function dt(?string $v): ?\DateTimeImmutable
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($v);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function iso(?string $v): ?string
    {
        $d = self::dt($v);
        return $d ? $d->format('c') : null;
    }

    /** ISO-8601 de entrada; sin zona horaria se asume la de Chile. @throws PedidosException */
    private static function parseFecha(mixed $v, string $campo): \DateTimeImmutable
    {
        $s = is_string($v) ? trim($v) : '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/', $s)) {
            throw new PedidosException("La fecha '{$campo}' debe tener formato ISO-8601.", 422, [$campo => 'Formato ISO-8601 requerido.']);
        }
        try {
            return new \DateTimeImmutable($s, new \DateTimeZone(self::TZ));
        } catch (\Throwable) {
            throw new PedidosException("La fecha '{$campo}' no es válida.", 422, [$campo => 'Fecha inválida.']);
        }
    }

    private static function textoLimpio(mixed $v, int $max): ?string
    {
        if (!is_string($v)) {
            return null;
        }
        $t = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '');
        if ($t === '') {
            return null;
        }
        return mb_substr($t, 0, $max);
    }

    /** @return float|null cantidad válida (0 a 1.000.000, 2 decimales) */
    private static function cantidad(mixed $v): ?float
    {
        if (is_string($v)) {
            $v = str_replace(',', '.', trim($v));
        }
        if (!is_numeric($v)) {
            return null;
        }
        $f = round((float) $v, 2);
        return ($f >= 0 && $f <= 1000000) ? $f : null;
    }

    private static function igual(float $a, float $b): bool
    {
        return abs($a - $b) < 0.005;
    }

    private const ETIQUETAS = [
        'BORRADOR' => 'Borrador', 'PENDIENTE_APROBACION' => 'Pendiente de aprobación', 'RECHAZADA' => 'Rechazada',
        'DEVUELTA_EMISOR' => 'Devuelta al emisor', 'APROBADA' => 'Aprobada', 'EN_REVISION_ORIGEN' => 'En revisión en origen',
        'REVISION_CON_DIFERENCIAS' => 'Revisión con diferencias', 'EN_PREPARACION' => 'En preparación', 'EMPACADO' => 'Empacado',
        'LISTO_PARA_RETIRO' => 'Listo para retiro', 'EN_EJECUCION' => 'En ejecución', 'CERRADA' => 'Cerrada', 'ENTREGADO_A_TRANSPORTISTA' => 'Entregado al transportista',
        'EN_RUTA' => 'En ruta', 'REPROGRAMADO' => 'Reprogramado', 'INCIDENCIA_RUTA' => 'Incidencia en ruta',
        'ENTREGADO_EN_DESTINO' => 'Entregado en destino', 'EN_INSPECCION_RECEPCION' => 'En inspección de recepción',
        'RECEPCION_CONFORME' => 'Recepción conforme', 'RECEPCION_PARCIAL' => 'Recepción parcial',
        'RECEPCION_RECHAZADA' => 'Recepción rechazada', 'EN_DISPUTA_O_REPOSICION' => 'En disputa o reposición',
        'INGRESADO_A_BODEGA' => 'Ingresado a bodega',
    ];

    public static function etiquetaEstado(string $estado): string
    {
        return self::ETIQUETAS[$estado] ?? ucfirst(mb_strtolower(str_replace('_', ' ', $estado)));
    }

    /** Fecha pensada para leerse en voz alta: "19 de diciembre a las 15:00". */
    private static function fechaHablada(\DateTimeImmutable $d): string
    {
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $l = $d->setTimezone(new \DateTimeZone(self::TZ));
        return $l->format('j') . ' de ' . $meses[(int) $l->format('n') - 1] . ' a las ' . $l->format('H:i');
    }

    private static function fechaCorta(\DateTimeImmutable $d): string
    {
        return $d->setTimezone(new \DateTimeZone(self::TZ))->format('d-m H:i');
    }

    // ========================================================
    // RIESGO (determinista, sin IA)
    // ========================================================

    /**
     * Evalúa si un pedido va bien, en riesgo o atrasado. Función pura (recibe la hora): el aviso
     * debe llegar ANTES del atraso (informe CChC-Gemines 2026, cap. 10 y 19).
     *
     * @return array{nivel:string, alertas:array<int, array{tipo:string, mensaje:string}>}
     */
    public static function evaluarRiesgo(array $p, \DateTimeImmutable $ahora, array $cfg): array
    {
        $estado = (string) $p['EstadoActual'];
        $vacio  = ['nivel' => 'OK', 'alertas' => []];
        // La orden de compra con retiros en curso no tiene entrega propia: el riesgo se mide en cada retiro
        if ($estado === 'BORRADOR' || $estado === 'EN_EJECUCION' || in_array($estado, $cfg['estados_finales'], true)) {
            return $vacio;
        }

        $desde = self::dt($p['VentanaDesde'] ?? null);
        $hasta = self::dt($p['VentanaHasta'] ?? null);
        $eta   = self::dt($p['FechaEstimadaEntrega'] ?? null);
        $ultimo = self::dt($p['FechaUltimoEvento'] ?? null);
        $preRuta = in_array($estado, $cfg['estados_pre_ruta'], true);
        $enRuta  = in_array($estado, $cfg['estados_en_ruta'], true);
        $alertas = [];

        if (($preRuta || $enRuta) && $hasta && $ahora > $hasta) {
            $alertas[] = ['tipo' => 'ATRASADO', 'nivel' => 'ATRASADO',
                'mensaje' => 'Pasó la ventana de entrega comprometida (' . self::fechaCorta($hasta) . ') y el pedido sigue en "' . self::etiquetaEstado($estado) . '".'];
        }
        if ($enRuta && $eta && $ahora > $eta) {
            $alertas[] = ['tipo' => 'ETA_VENCIDA', 'nivel' => 'ATRASADO',
                'mensaje' => 'La hora estimada de llegada (' . self::fechaCorta($eta) . ') ya pasó y el pedido no figura entregado.'];
        }
        if (($enRuta || $estado === 'ENTREGADO_A_TRANSPORTISTA') && $eta && $desde && $hasta) {
            if ($eta > $hasta) {
                $alertas[] = ['tipo' => 'ETA_FUERA', 'nivel' => 'EN_RIESGO',
                    'mensaje' => 'La hora estimada de entrega informada (' . self::fechaCorta($eta) . ') queda DESPUÉS de la ventana comprometida (hasta ' . self::fechaCorta($hasta) . '): el pedido llegará tarde.'];
            } elseif ($eta < $desde) {
                $alertas[] = ['tipo' => 'ETA_FUERA', 'nivel' => 'EN_RIESGO',
                    'mensaje' => 'La hora estimada de entrega informada (' . self::fechaCorta($eta) . ') queda ANTES de la ventana (desde ' . self::fechaCorta($desde) . '): puede saturar la bodega de obra.'];
            }
        }
        if ($preRuta && $desde && $hasta && $ahora <= $hasta) {
            $limite = $desde->modify('-' . (int) $cfg['aviso_sin_despacho_horas'] . ' hours');
            if ($ahora >= $limite) {
                $horas = max(0, (int) round(($desde->getTimestamp() - $ahora->getTimestamp()) / 3600));
                $texto = $ahora < $desde ? "Faltan {$horas} h para la ventana de entrega" : 'Ya comenzó la ventana de entrega';
                $alertas[] = ['tipo' => 'SIN_DESPACHO', 'nivel' => 'EN_RIESGO',
                    'mensaje' => $texto . ' y el pedido aún está en "' . self::etiquetaEstado($estado) . '".'];
            }
        }
        // Seguimiento: un pedido que viaja y no responde es un riesgo antes de que venza la ventana
        $viaja = $enRuta || $estado === 'ENTREGADO_A_TRANSPORTISTA';
        if ($viaja && $ultimo) {
            $silencio = (int) ($cfg['seguimiento_silencio_horas'] ?? 3);
            $h = (int) floor(($ahora->getTimestamp() - $ultimo->getTimestamp()) / 3600);
            if ($silencio > 0 && $h >= $silencio) {
                $alertas[] = ['tipo' => 'SIN_SEGUIMIENTO', 'nivel' => 'EN_RIESGO',
                    'mensaje' => "Sin respuesta del seguimiento hace {$h} h: el pedido está en \"" . self::etiquetaEstado($estado) . '" y nadie ha informado su posición ni su llegada.'];
            }
        }
        if ($enRuta && !$eta && $desde && $hasta && $ahora <= $hasta) {
            $limite = $desde->modify('-' . (int) ($cfg['aviso_sin_eta_horas'] ?? 4) . ' hours');
            if ($ahora >= $limite) {
                $alertas[] = ['tipo' => 'SIN_ETA', 'nivel' => 'EN_RIESGO',
                    'mensaje' => 'El pedido va en ruta pero no hay hora estimada de llegada y ' . ($ahora < $desde ? 'la ventana de entrega comienza pronto (' . self::fechaCorta($desde) . ').' : 'la ventana de entrega ya comenzó.')];
            }
        }
        if ($estado === 'EN_DISPUTA_O_REPOSICION' && $ultimo) {
            $dias = (int) floor(($ahora->getTimestamp() - $ultimo->getTimestamp()) / 86400);
            if ($dias >= (int) $cfg['disputa_dias_max']) {
                $alertas[] = ['tipo' => 'DISPUTA_LARGA', 'nivel' => 'EN_RIESGO',
                    'mensaje' => "La disputa o reposición lleva {$dias} días sin resolverse (objetivo: {$cfg['disputa_dias_max']})."];
            }
        } elseif ($ultimo && !$viaja) {   // los pedidos que viajan se vigilan con SIN_SEGUIMIENTO (umbral en horas, no en días)
            $umbral = (int) ($cfg['inactividad_horas'][$estado] ?? $cfg['inactividad_horas']['default']);
            $horas = (int) floor(($ahora->getTimestamp() - $ultimo->getTimestamp()) / 3600);
            if ($horas >= $umbral) {
                $alertas[] = ['tipo' => 'INACTIVIDAD', 'nivel' => 'EN_RIESGO',
                    'mensaje' => "Sin novedades hace {$horas} h en \"" . self::etiquetaEstado($estado) . "\" (umbral {$umbral} h)."];
            }
        }

        $nivel = 'OK';
        foreach ($alertas as $a) {
            if ($a['nivel'] === 'ATRASADO') {
                $nivel = 'ATRASADO';
                break;
            }
            $nivel = 'EN_RIESGO';
        }
        return [
            'nivel'   => $nivel,
            'alertas' => array_map(fn($a) => ['tipo' => $a['tipo'], 'mensaje' => $a['mensaje']], $alertas),
        ];
    }

    // ========================================================
    // FORMATO DE SALIDA
    // ========================================================

    private function resumenPedido(array $p, array $riesgo, ?array $ctx = null): array
    {
        $r = [
            'id'                   => (int) $p['IdOrdenCompra'],
            'numeroOC'             => $p['NumeroOC'],
            'registro'             => self::iso($p['FechaCreacion']),
            'estado'               => $p['EstadoActual'],
            'obra'                 => ['id' => (int) $p['IdObra'], 'nombre' => $p['ObraNombre']],
            'proveedor'            => ['id' => (int) $p['IdProveedor'], 'nombre' => $p['ProveedorNombre'], 'organizacion' => $p['ProveedorOrganizacion']],
            'ventanaDesde'         => self::iso($p['VentanaDesde']),
            'ventanaHasta'         => self::iso($p['VentanaHasta']),
            'fechaEstimadaEntrega' => self::iso($p['FechaEstimadaEntrega']),
            'plazoPagoDias'        => (int) $p['PlazoPagoDias'],
            'responsableRecepcion' => $p['ResponsableRecepcion'],
            'totalItems'           => isset($p['TotalItems']) ? (int) $p['TotalItems'] : null,
            'ultimoEvento'         => self::iso($p['FechaUltimoEvento']),
            'fechaIngresoBodega'   => self::iso($p['FechaIngresoBodega']),
            'riesgo'               => $riesgo['nivel'],
            'alertas'              => $riesgo['alertas'],
            'siguienteActor'       => in_array($p['EstadoActual'], self::ESTADOS_FINALES, true) ? [] : $this->siguientesActores($p['EstadoActual']),
            'transportista'        => $p['Transportista'] ?? null,
            'tipo'                 => $p['Tipo'] ?? 'COMPRA',
            'idOrdenCompraPadre'   => isset($p['IdOrdenCompraPadre']) && $p['IdOrdenCompraPadre'] !== null ? (int) $p['IdOrdenCompraPadre'] : null,
            'numeroPadre'          => $p['NumeroPadre'] ?? null,
        ];
        if ($ctx !== null) {
            $r['accionesDisponibles'] = count($this->transicionesDisponibles($ctx, $p));
        }
        return $r;
    }

    // ========================================================
    // LECTURA
    // ========================================================

    /**
     * Lista los pedidos visibles para el usuario, con riesgo y un resumen de cabecera.
     * Filtros: estado, obra, proveedor, texto, riesgo (OK|EN_RIESGO|ATRASADO), mios (bool), activos (bool).
     */
    public function listar(array $ctx, array $f): array
    {
        $filas = $this->model->listar($ctx['alcance'], $f['estado'] ?? null, $f['obra'] ?? null, $f['proveedor'] ?? null, $f['texto'] ?? null);
        $ahora = self::ahora();

        $lista = [];
        $kpi = ['total' => 0, 'activos' => 0, 'enRiesgo' => 0, 'atrasados' => 0, 'enDisputa' => 0, 'pendientesMios' => 0];
        foreach ($filas as $p) {
            $riesgo = self::evaluarRiesgo($p, $ahora, $this->cfg);
            $item = $this->resumenPedido($p, $riesgo, $ctx);
            $final = in_array($p['EstadoActual'], self::ESTADOS_FINALES, true);
            $item['pendienteMio'] = !$final && $item['accionesDisponibles'] > 0;

            $kpi['total']++;
            if (!$final) {
                $kpi['activos']++;
                if ($riesgo['nivel'] === 'ATRASADO') {
                    $kpi['atrasados']++;
                } elseif ($riesgo['nivel'] === 'EN_RIESGO') {
                    $kpi['enRiesgo']++;
                }
                if ($p['EstadoActual'] === 'EN_DISPUTA_O_REPOSICION') {
                    $kpi['enDisputa']++;
                }
                if ($item['pendienteMio']) {
                    $kpi['pendientesMios']++;
                }
            }
            $item['_final'] = $final;
            $lista[] = $item;
        }

        // Filtros que dependen del cálculo en PHP
        $riesgoF = isset($f['riesgo']) ? strtoupper((string) $f['riesgo']) : null;
        $lista = array_values(array_filter($lista, function ($i) use ($f, $riesgoF) {
            if (!empty($f['activos']) && $i['_final']) return false;
            if (!empty($f['mios']) && !$i['pendienteMio']) return false;
            if ($riesgoF && $i['riesgo'] !== $riesgoF) return false;
            return true;
        }));

        $peso = ['ATRASADO' => 0, 'EN_RIESGO' => 1, 'OK' => 2];
        usort($lista, fn($a, $b) => [$peso[$a['riesgo']], $b['ultimoEvento']] <=> [$peso[$b['riesgo']], $a['ultimoEvento']]);
        foreach ($lista as &$i) {
            unset($i['_final']);
        }
        unset($i);

        return ['pedidos' => $lista, 'resumen' => $kpi];
    }

    public function seguimiento(array $ctx, int $id): array
    {
        $p = $this->model->pedido($id);
        if (!$p || !$this->visible($ctx, $p)) {
            throw new PedidosException('Pedido no encontrado.', 404);
        }
        $d = $this->resumenPedido($p, self::evaluarRiesgo($p, self::ahora(), $this->cfg));
        unset($d['plazoPagoDias'], $d['totalItems']);
        $d['destinoEtapa'] = (new EnlacesService($this))->destinoEtapa($ctx, $p);
        $d['relacionados'] = [];
        $padre = $d['idOrdenCompraPadre'];
        $relacionados = $padre ? [$this->model->pedido($padre)] : $this->model->retiros($id);
        foreach ($relacionados as $r) {
            if ($r && $this->visible($ctx, $r)) {
                $d['relacionados'][] = ['id' => (int) $r['IdOrdenCompra'], 'numeroOC' => $r['NumeroOC'], 'estado' => $r['EstadoActual']];
            }
        }
        unset($d['idOrdenCompraPadre'], $d['numeroPadre']);
        $d['eventos'] = [];
        foreach ($this->model->eventos($id) as $e) {
            if ($e['EstadoAnterior'] === $e['EstadoNuevo']) {
                continue;
            }
            $d['eventos'][] = [
                'estadoNuevo' => $e['EstadoNuevo'], 'fecha' => self::iso($e['FechaEvento']),
                'actor' => $e['Actor'], 'rol' => $e['RolActor'], 'canal' => $e['CanalOrigen'],
                'eta' => self::iso($e['FechaEstimadaEntrega']),
            ];
        }
        return $d;
    }

    /** Detalle completo: cabecera, líneas, línea de tiempo y acciones disponibles para el usuario. */
    public function detalle(array $ctx, int $id): array
    {
        $p = $this->model->pedido($id);
        if (!$p || !$this->visible($ctx, $p)) {
            throw new PedidosException('Pedido no encontrado.', 404);
        }
        $riesgo = self::evaluarRiesgo($p, self::ahora(), $this->cfg);
        $base = $this->resumenPedido($p, $riesgo, $ctx);

        $items = array_map(fn($i) => [
            'sku'        => $i['SKU'],
            'descripcion' => $i['Descripcion'],
            'solicitada' => (float) $i['CantidadSolicitada'],
            'despachada' => $i['CantidadDespachada'] !== null ? (float) $i['CantidadDespachada'] : null,
            'recibida'   => $i['CantidadRecibida'] !== null ? (float) $i['CantidadRecibida'] : null,
            'estado'     => $i['EstadoItem'],
        ], $this->model->items($id));

        $eventos = array_map(function ($e) {
            $ev = $e['EvidenciaJson'] ? json_decode((string) $e['EvidenciaJson'], true) : null;
            return [
                'id'             => (int) $e['IdPedidoEvento'],
                'estadoAnterior' => $e['EstadoAnterior'],
                'estadoNuevo'    => $e['EstadoNuevo'],
                'rol'            => $e['RolActor'],
                'actor'          => $e['Actor'],
                'canal'          => $e['CanalOrigen'],
                'fecha'          => self::iso($e['FechaEvento']),
                'eta'            => self::iso($e['FechaEstimadaEntrega']),
                'observaciones'  => $e['Observaciones'],
                'evidencia'      => is_array($ev) ? $ev : null,
            ];
        }, $this->model->eventos($id));

        $base += [
            'observaciones'       => $p['Observaciones'],
            'items'               => $items,
            'eventos'             => $eventos,
            'acciones'            => $this->transicionesDisponibles($ctx, $p),
            'repartidorAsignado'  => $p['IdRepartidor'] !== null,
            'motivoCierre'        => $p['MotivoCierre'] ?? null,
            'puedeEditar'         => in_array($p['EstadoActual'], ['BORRADOR', 'DEVUELTA_EMISOR'], true)
                                     && $this->puedeActuarComo($ctx, 'EMISOR', $p),
        ];
        if ($p['EstadoActual'] === 'EN_INSPECCION_RECEPCION' && $this->puedeActuarComo($ctx, 'RECEPCIONISTA', $p)) {
            $informadas = array_filter($items, static fn($i) => $i['despachada'] !== null);
            $base['inspeccion'] = ['parcial' => count($informadas) < count($items) && !empty($informadas)];
            if (!$informadas) {
                $base['acciones'] = array_values(array_filter($base['acciones'], static fn($a) =>
                    in_array($a['estadoNuevo'], ['RECEPCION_CONFORME', 'RECEPCION_PARCIAL'], true)));
                foreach ($base['acciones'] as &$accion) {
                    $accion['items'] = 'NINGUNO';
                    $accion['requiereObservacion'] = $accion['requiereEvidencia'] = false;
                }
                unset($accion);
            }
        }

        // Orden de compra con entregas: sus retiros y el saldo por producto
        if (($p['Tipo'] ?? 'COMPRA') === 'COMPRA') {
            $retiros = $this->model->retiros($id);
            if ($retiros || in_array($p['EstadoActual'], ['APROBADA', 'EN_EJECUCION', 'CERRADA'], true)) {
                $saldo = array_values($this->saldoDe($id));
                $abierta = in_array($p['EstadoActual'], ['APROBADA', 'EN_EJECUCION'], true);
                $emisor = $this->puedeActuarComo($ctx, 'EMISOR', $p);
                $ahora = self::ahora();
                $base['retiros'] = array_map(fn($r) => $this->resumenPedido($r, self::evaluarRiesgo($r, $ahora, $this->cfg), $ctx), $retiros);
                $base['saldo'] = $saldo;
                $base['puedeProgramarRetiros'] = $abierta && $emisor && array_sum(array_column($saldo, 'saldo')) > 0;
                $base['puedeCerrar'] = $p['EstadoActual'] === 'EN_EJECUCION' && $emisor;
            }
        }
        return $base;
    }

    /**
     * Pedidos sobre los que el usuario puede actuar ahora, con sus acciones (insumo del asistente de IA).
     * @return array<int, array{p:array, acciones:array}>
     */
    public function candidatosParaAsistente(array $ctx, int $limite = 12, ?int $soloPedido = null, ?array $rolesPermitidos = null): array
    {
        $salida = [];
        foreach ($this->model->listar($ctx['alcance'], null, null, null, null, 100) as $p) {
            if (in_array($p['EstadoActual'], self::ESTADOS_FINALES, true)) {
                continue;
            }
            if ($soloPedido !== null && (int) $p['IdOrdenCompra'] !== $soloPedido) {
                continue;
            }
            $acciones = $this->transicionesDisponibles($ctx, $p);
            if ($rolesPermitidos !== null) {
                $acciones = array_values(array_filter($acciones, fn($a) => in_array($a['rol'], $rolesPermitidos, true)));
            }
            if (!$acciones) {
                continue;
            }
            $salida[] = ['p' => $p, 'acciones' => $acciones];
            if (count($salida) >= $limite) {
                break;
            }
        }
        return $salida;
    }

    /**
     * Respuesta a "¿cómo va?" armada solo con datos del sistema (sin IA, sin inventar). Sirve para leerse en voz alta.
     * @param array $d resultado de detalle()
     */
    public function respuestaConsulta(array $d): string
    {
        $f = fn(?string $iso) => $iso ? self::fechaHablada(new \DateTimeImmutable($iso)) : null;
        $t = 'La orden ' . $d['numeroOC'] . ' de la obra ' . $d['obra']['nombre'] . ' está en "' . self::etiquetaEstado($d['estado']) . '".';
        if (in_array($d['estado'], ['EN_EJECUCION', 'CERRADA'], true) && ($d['tipo'] ?? 'COMPRA') === 'COMPRA') {
            // La orden se entrega por retiros: cada uno tiene su ventana y su ETA
            return $t . ($d['estado'] === 'CERRADA' && !empty($d['motivoCierre']) ? ' Motivo del cierre: ' . $d['motivoCierre'] . '.' : '');
        }
        if ($d['ventanaDesde'] && $d['ventanaHasta']) {
            $t .= ' La ventana de entrega es desde el ' . $f($d['ventanaDesde']) . ' hasta el ' . $f($d['ventanaHasta']) . '.';
        }
        $t .= $d['fechaEstimadaEntrega'] ? ' La hora estimada de llegada informada es ' . $f($d['fechaEstimadaEntrega']) . '.' : ' Aún no hay hora estimada de llegada informada.';
        if ($d['alertas']) {
            $t .= ' Atención: ' . implode(' ', array_map(fn($a) => $a['mensaje'], $d['alertas']));
        }
        if ($d['siguienteActor']) {
            $nombres = ['EMISOR' => 'al comprador', 'APROBADOR' => 'al aprobador', 'BODEGA_ORIGEN' => 'a la bodega del proveedor',
                        'REPARTIDOR' => 'al repartidor', 'RECEPCIONISTA' => 'al recepcionista'];
            $t .= ' Ahora le toca ' . implode(' o ', array_map(fn($r) => $nombres[$r] ?? $r, $d['siguienteActor'])) . '.';
        }
        return $t;
    }

    /** Datos de apoyo para los formularios. */
    public function catalogos(array $ctx): array
    {
        $puedeCrear = $this->tieneActor($ctx, 'EMISOR');
        $puedeAsignar = $this->tieneActor($ctx, 'BODEGA_ORIGEN');
        $ventanasObras = (new \App\Models\ObrasModel())->ventanasPorObra();
        return [
            'obras'       => array_map(fn($o) => [
                'id' => (int) $o['IdObra'], 'nombre' => $o['Nombre'], 'direccion' => $o['Direccion'],
                'responsable' => $o['ResponsableRecepcion'],
                'horarios' => ObrasService::describirHorarios($ventanasObras[(int) $o['IdObra']] ?? []),
            ], $this->model->obras()),
            'proveedores' => $puedeCrear ? array_map(fn($c) => [
                'id' => (int) $c['IdContacto'], 'nombre' => $c['Nombre'], 'organizacion' => $c['Organizacion'], 'conAcceso' => $c['IdUsuario'] !== null,
                'rubro' => $c['Rubro'],
                'condicionPagoDias' => $c['CondicionPagoDias'] !== null ? (int) $c['CondicionPagoDias'] : null,
                'plazoEntregaDias' => $c['PlazoEntregaDias'] !== null ? (int) $c['PlazoEntregaDias'] : null,
            ], $this->model->proveedores()) : [],
            'repartidores' => $puedeAsignar ? array_map(fn($u) => [
                'id' => $u['IdUsuario'], 'nombre' => trim((string) $u['Nombre']) !== '' ? trim((string) $u['Nombre']) : $u['Email'], 'email' => $u['Email'],
            ], $this->model->repartidores()) : [],
            'permisos'    => [
                'crear'    => $puedeCrear,
                'actores'  => $ctx['esAdmin'] ? ['ADMIN'] : $ctx['actores'],
            ],
        ];
    }

    // ========================================================
    // ESCRITURA: OBRAS Y ÓRDENES DE COMPRA
    // ========================================================

    public function crearObra(array $ctx, array $in): array
    {
        if (!$this->tieneActor($ctx, 'EMISOR')) {
            throw new PedidosException('No tiene permiso para crear obras.', 403);
        }
        $nombre = self::textoLimpio($in['nombre'] ?? null, 150);
        if ($nombre === null || mb_strlen($nombre) < 2) {
            throw new PedidosException('El nombre de la obra es obligatorio.', 422, ['nombre' => 'Obligatorio (mín. 2 caracteres).']);
        }
        if ($this->model->obraPorNombre($nombre)) {
            throw new PedidosException('Ya existe una obra con ese nombre.', 409);
        }
        $id = $this->model->crearObra($nombre, self::textoLimpio($in['direccion'] ?? null, 250), $ctx['idUsuario']);
        Audit::log('OBRA_CREADA', 'Obra', (string) $id, ['nombre' => $nombre], null, $ctx['idUsuario']);
        return ['id' => $id, 'nombre' => $nombre];
    }

    /** Valida los datos de la OC (estándar mínimo del informe, cap. 19). @throws PedidosException */
    private function validarDatosOc(array $in, ?int $exceptoOc = null): array
    {
        $err = [];

        $idObra = isset($in['idObra']) && ctype_digit((string) $in['idObra']) ? (int) $in['idObra'] : 0;
        if ($idObra <= 0 || !$this->model->obra($idObra)) {
            $err['idObra'] = 'Seleccione una obra válida.';
        }
        $idProv = isset($in['idProveedor']) && ctype_digit((string) $in['idProveedor']) ? (int) $in['idProveedor'] : 0;
        if ($idProv <= 0 || !$this->model->proveedor($idProv)) {
            $err['idProveedor'] = 'Seleccione un proveedor válido.';
        }

        $desde = $hasta = null;
        try {
            $desde = self::parseFecha($in['ventanaDesde'] ?? null, 'ventanaDesde');
        } catch (PedidosException $e) {
            $err['ventanaDesde'] = 'Fecha y hora de inicio de la ventana obligatoria.';
        }
        try {
            $hasta = self::parseFecha($in['ventanaHasta'] ?? null, 'ventanaHasta');
        } catch (PedidosException $e) {
            $err['ventanaHasta'] = 'Fecha y hora de término de la ventana obligatoria.';
        }
        if ($desde && $hasta) {
            if ($hasta <= $desde) {
                $err['ventanaHasta'] = 'La ventana debe terminar después de iniciar.';
            } elseif ($hasta <= self::ahora()) {
                $err['ventanaHasta'] = 'La ventana de entrega debe estar en el futuro.';
            } elseif ($idObra > 0 && !isset($err['idObra'])) {
                // Si la obra define horarios de recepción, la ventana debe caber en uno de ellos
                $obras = new ObrasService();
                $motivo = $obras->validarVentana($idObra, $desde, $hasta);
                if ($motivo !== null) {
                    $err['ventanaEntrega'] = $motivo;
                } elseif (($choque = $obras->validarReserva($idObra, $desde, $hasta, $exceptoOc)) !== null) {
                    // Otra orden ya ocupa ese espacio del calendario de la obra
                    $err['ventanaEntrega'] = $choque['mensaje'];
                }
            }
        }

        $plazo = $in['plazoPagoDias'] ?? null;
        if (!is_numeric($plazo) || (int) $plazo != $plazo || (int) $plazo < 0 || (int) $plazo > 365) {
            $err['plazoPagoDias'] = 'Plazo de pago en días (0 a 365).';
        }
        $resp = self::textoLimpio($in['responsableRecepcion'] ?? null, 150);
        if ($resp === null || mb_strlen($resp) < 2) {
            $err['responsableRecepcion'] = 'Indique el responsable de la recepción en obra.';
        }
        $obs = self::textoLimpio($in['observaciones'] ?? null, 1000);

        // Líneas
        $items = [];
        $vistos = [];
        $crudos = is_array($in['items'] ?? null) ? $in['items'] : [];
        if (!$crudos) {
            $err['items'] = 'Agregue al menos una línea.';
        } elseif (count($crudos) > 200) {
            $err['items'] = 'Máximo 200 líneas por orden.';
        }
        foreach (array_slice($crudos, 0, 200) as $i => $it) {
            $n = $i + 1;
            $sku = is_array($it) ? self::textoLimpio($it['sku'] ?? null, 50) : null;
            $desc = is_array($it) ? self::textoLimpio($it['descripcion'] ?? null, 200) : null;
            $cant = is_array($it) ? self::cantidad($it['cantidad'] ?? null) : null;
            if ($sku === null || !preg_match('/^[A-Za-z0-9._\-\/ ]{1,50}$/', $sku)) {
                $err["items.{$n}"] = "Línea {$n}: SKU inválido.";
                continue;
            }
            if ($desc === null) {
                $err["items.{$n}"] = "Línea {$n}: descripción obligatoria.";
                continue;
            }
            if ($cant === null || $cant <= 0) {
                $err["items.{$n}"] = "Línea {$n}: la cantidad debe ser mayor que 0.";
                continue;
            }
            if (isset($vistos[mb_strtolower($sku)])) {
                $err["items.{$n}"] = "Línea {$n}: SKU repetido ({$sku}).";
                continue;
            }
            $vistos[mb_strtolower($sku)] = true;
            $items[] = ['sku' => $sku, 'descripcion' => $desc, 'cantidad' => $cant];
        }

        if ($err) {
            throw new PedidosException('Datos de la orden de compra incompletos o inválidos.', 422, $err);
        }

        return [
            'idObra' => $idObra, 'idProveedor' => $idProv,
            'ventanaDesde' => $desde->format('c'), 'ventanaHasta' => $hasta->format('c'),
            'plazoPagoDias' => (int) $plazo, 'responsableRecepcion' => $resp,
            'observaciones' => $obs, 'items' => $items,
        ];
    }

    /** @param string $canal WEB | ENLACE (cómo se ingresó: queda en el primer evento de la línea de tiempo) */
    public function crear(array $ctx, array $in, string $canal = 'WEB'): array
    {
        if (!$this->tieneActor($ctx, 'EMISOR')) {
            throw new PedidosException('No tiene permiso para emitir órdenes de compra.', 403);
        }
        $d = $this->validarDatosOc($in);
        $d['idEmisor'] = $ctx['idUsuario'];

        $numero = self::textoLimpio($in['numeroOC'] ?? null, 50);
        if ($numero !== null && !preg_match('/^[A-Za-z0-9._\-\/]{3,50}$/', $numero)) {
            throw new PedidosException('Número de OC inválido (3 a 50 caracteres: letras, números . _ - /).', 422, ['numeroOC' => 'Formato inválido.']);
        }
        if ($numero !== null && $this->model->numeroEnUso($numero)) {
            throw new PedidosException('Ya existe una orden con ese número.', 409, ['numeroOC' => 'Ya existe.']);
        }

        $db = $this->model->db();
        $etiqueta = $ctx['idUsuario'];
        $resultado = $db->transaction(function () use ($d, $numero, $ctx, $etiqueta, $canal) {
            (new ObrasService())->exigirLibre($d['idObra'], $d['ventanaDesde'], $d['ventanaHasta']);
            $d['numeroOC'] = $numero ?? $this->model->siguienteNumero();
            $id = $this->model->crear($d, $etiqueta);
            $this->model->reemplazarItems($id, $d['items'], $etiqueta);
            $idEv = $this->model->insertarEvento([
                'idOrdenCompra' => $id, 'estadoAnterior' => null, 'estadoNuevo' => 'BORRADOR',
                'rolActor' => 'EMISOR', 'idUsuarioActor' => $ctx['idUsuario'], 'canal' => in_array($canal, ['WEB', 'ENLACE', 'CORREO'], true) ? $canal : 'WEB', 'eta' => null,
                'observaciones' => 'Orden de compra creada.', 'evidenciaJson' => null,
                'itemsJson' => json_encode($d['items'], JSON_UNESCAPED_UNICODE),
            ], $etiqueta);
            return ['id' => $id, 'numeroOC' => $d['numeroOC'], 'idEvento' => $idEv];
        });

        Audit::log('PEDIDO_CREADO', 'OrdenCompra', (string) $resultado['id'], [
            'numeroOC' => $resultado['numeroOC'], 'proveedor' => $d['idProveedor'], 'obra' => $d['idObra'], 'lineas' => count($d['items']),
        ], null, $ctx['idUsuario']);
        return $resultado;
    }

    public function actualizar(array $ctx, int $id, array $in): array
    {
        $d = $this->validarDatosOc($in, $id);
        $db = $this->model->db();
        $db->transaction(function () use ($ctx, $id, $d) {
            (new ObrasService())->exigirLibre($d['idObra'], $d['ventanaDesde'], $d['ventanaHasta'], $id);
            $p = $this->model->pedido($id, true);
            if (!$p || !$this->visible($ctx, $p)) {
                throw new PedidosException('Pedido no encontrado.', 404);
            }
            if (!in_array($p['EstadoActual'], ['BORRADOR', 'DEVUELTA_EMISOR'], true)) {
                throw new PedidosException('Solo se puede editar una orden en borrador o devuelta por el aprobador.', 409);
            }
            if (!$this->puedeActuarComo($ctx, 'EMISOR', $p)) {
                throw new PedidosException('Solo el emisor de la orden puede editarla.', 403);
            }
            $this->model->actualizarDatos($id, $d);
            $this->model->reemplazarItems($id, $d['items'], $ctx['idUsuario']);
        });
        Audit::log('PEDIDO_EDITADO', 'OrdenCompra', (string) $id, ['lineas' => count($d['items'])], null, $ctx['idUsuario']);
        return ['id' => $id];
    }

    // ========================================================
    // TRANSICIONES
    // ========================================================

    /**
     * Valida una transición sin ejecutarla. Lo usan la ejecución real y el asistente de IA
     * (que solo propone). @return array{t:array, datos:array} datos normalizados para ejecutar.
     * @throws PedidosException 403 (sin permiso), 409 (transición inválida), 422 (datos faltantes)
     */
    public function validarTransicion(array $ctx, array $p, string $estadoNuevo, array $in): array
    {
        $estadoNuevo = strtoupper(trim($estadoNuevo));
        if (!preg_match('/^[A-Z_]{3,30}$/', $estadoNuevo)) {
            throw new PedidosException("El campo 'estadoNuevo' es obligatorio.", 422, ['estadoNuevo' => 'Obligatorio.']);
        }

        $existe = false;
        $t = null;
        foreach ($this->transiciones() as $fila) {
            if ($fila['EstadoOrigen'] !== $p['EstadoActual'] || $fila['EstadoDestino'] !== $estadoNuevo) {
                continue;
            }
            $existe = true;
            if ($this->puedeActuarComo($ctx, $fila['Rol'], $p)) {
                $t = $fila;
                break;
            }
        }
        if (!$existe) {
            throw new PedidosException(
                'Transición inválida: desde "' . self::etiquetaEstado($p['EstadoActual']) . '" no se puede pasar a "' . self::etiquetaEstado($estadoNuevo) . '".', 409
            );
        }
        if ($t === null) {
            $esAprob = in_array($estadoNuevo, ['APROBADA', 'RECHAZADA', 'DEVUELTA_EMISOR'], true) && $p['EstadoActual'] === 'PENDIENTE_APROBACION';
            if ($esAprob && strcasecmp((string) $p['IdEmisor'], $ctx['idUsuario']) === 0) {
                throw new PedidosException('Segregación de funciones: quien emitió la orden no puede aprobarla.', 403);
            }
            throw new PedidosException('Su rol no puede ejecutar esta transición sobre este pedido.', 403);
        }

        $err = [];
        $datos = [
            'estadoNuevo' => $estadoNuevo, 'rol' => $t['Rol'], 'eta' => null, 'observaciones' => null,
            'evidencia' => null, 'items' => [], 'idRepartidor' => null, 'transportista' => null, 'extra' => [],
        ];
        $ahora = self::ahora();

        $itemsBd = $this->model->items((int) $p['IdOrdenCompra']);
        $lineas = $t['ItemsRequeridos'] === 'RECEPCION'
            ? array_filter($itemsBd, static fn($i) => $i['CantidadDespachada'] !== null)
            : $itemsBd;
        // La ausencia de detalle se determina desde la BD, nunca desde el formulario.
        if ($p['EstadoActual'] === 'EN_INSPECCION_RECEPCION' && $t['Rol'] === 'RECEPCIONISTA' && !$lineas) {
            if (!in_array($estadoNuevo, ['RECEPCION_CONFORME', 'RECEPCION_PARCIAL'], true) || !empty($in['items'])) {
                throw new PedidosException('Sin detalle de despacho solo se admite una decisión global.', 422);
            }
            $t['RequiereObservacion'] = $t['RequiereEvidencia'] = false;
            $t['ItemsRequeridos'] = 'NINGUNO';
            $datos['hayDiferencias'] = $estadoNuevo === 'RECEPCION_PARCIAL';
        }

        // Observaciones
        $obs = self::textoLimpio($in['observaciones'] ?? null, 1000);
        $datos['observaciones'] = $obs;
        if ($t['RequiereObservacion'] && $obs === null) {
            $err['observaciones'] = 'Las observaciones (motivo) son obligatorias en este paso.';
        }

        // ETA (BR-03 / BR-04)
        if ($t['RequiereEta']) {
            try {
                $eta = self::parseFecha($in['fechaEstimadaEntrega'] ?? null, 'fechaEstimadaEntrega');
                if ($eta <= $ahora) {
                    $err['fechaEstimadaEntrega'] = 'La hora estimada de llegada debe estar en el futuro.';
                } else {
                    $datos['eta'] = $eta->format('c');
                    $desde = self::dt($p['VentanaDesde']);
                    $hasta = self::dt($p['VentanaHasta']);
                    $fuera = ($hasta && $eta > $hasta) || ($desde && $eta < $desde);
                    if ($fuera && $obs === null) {
                        $err['observaciones'] = 'La hora estimada de entrega queda fuera de la ventana comprometida: explique el motivo en las observaciones.';
                    }
                }
            } catch (PedidosException $e) {
                $err['fechaEstimadaEntrega'] = 'Indique la hora estimada de entrega.';
            }
        } elseif (!empty($in['fechaEstimadaEntrega'])) {
            // ETA opcional informada fuera de un paso que la exige: se ignora (no se persiste dato no pedido)
        }

        // Líneas (BR-02)
        if ($t['ItemsRequeridos'] !== 'NINGUNO') {
            $this->validarItems($t, $lineas, $in['items'] ?? null, $datos, $err);
        }

        // Evidencia (BR-05)
        $evidencia = $this->validarEvidencia($in['evidencia'] ?? null, $err);
        if ($t['RequiereEvidencia'] && empty($evidencia['numeroGuia']) && empty($evidencia['urlFoto'])) {
            $err['evidencia'] = 'Adjunte evidencia: número de guía o enlace a una foto.';
        }
        $datos['evidencia'] = $evidencia ?: null;

        // Transportista al entregar la carga: basta su nombre (persona o empresa); no necesita ser usuario del sistema
        if ($estadoNuevo === 'ENTREGADO_A_TRANSPORTISTA') {
            $nombre = self::textoLimpio($in['transportista'] ?? null, 150) ?? (isset($p['Transportista']) ? trim((string) $p['Transportista']) : '');
            if (mb_strlen($nombre) < 2) {
                $err['transportista'] = 'Indique el nombre de quien retira (transportista).';
            } else {
                $datos['transportista'] = $nombre;
            }
            // Repartidor del sistema: si se informa un usuario con rol Repartidor queda asignado
            // (con él puede operar los pasos de ruta y recibir el seguimiento por Telegram)
            $idRep = isset($in['idRepartidor']) ? trim((string) $in['idRepartidor']) : '';
            if ($idRep !== '') {
                if (preg_match('/^[0-9a-f]{8}-([0-9a-f]{4}-){3}[0-9a-f]{12}$/i', $idRep) && $this->model->usuarioEsRepartidor($idRep)) {
                    $datos['idRepartidor'] = $idRep;
                } else {
                    $err['idRepartidor'] = 'El repartidor debe ser un usuario activo con rol Repartidor.';
                }
            }
        }

        // Estándar mínimo antes de pedir aprobación
        if ($estadoNuevo === 'PENDIENTE_APROBACION') {
            $hasta = self::dt($p['VentanaHasta']);
            if (!$hasta || $hasta <= $ahora) {
                $err['ventanaHasta'] = 'La ventana de entrega ya pasó: edite la orden antes de enviarla a aprobación.';
            }
        }

        if ($err) {
            throw new PedidosException('No se puede registrar el cambio: faltan datos o hay errores.', 422, $err);
        }
        return ['t' => $t, 'datos' => $datos, 'items' => $itemsBd];
    }

    /** Cantidades por SKU y coherencia con el estado destino. */
    private function validarItems(array $t, array $itemsBd, mixed $crudos, array &$datos, array &$err): void
    {
        $campo = $t['ItemsRequeridos'] === 'DESPACHO' ? 'cantidadDespachada' : 'cantidadRecibida';
        if (!is_array($crudos) || !$crudos) {
            $err['items'] = 'Informe las cantidades de todas las líneas.';
            return;
        }
        $porSku = [];
        foreach ($crudos as $it) {
            if (is_array($it) && isset($it['sku']) && is_string($it['sku'])) {
                $porSku[mb_strtolower(trim($it['sku']))] = $it;
            }
        }

        if (count($porSku) !== count($itemsBd) || count($crudos) !== count($itemsBd)) {
            $err['items'] = 'Informe una cantidad por cada producto de esta entrega.';
            return;
        }
        $hayDif = false;
        $normal = [];
        foreach ($itemsBd as $b) {
            $clave = mb_strtolower($b['SKU']);
            if (!isset($porSku[$clave])) {
                $err['items'] = "Falta informar el SKU {$b['SKU']}.";
                return;
            }
            $it = $porSku[$clave];
            $cant = self::cantidad($it[$campo] ?? null);
            $solicitada = (float) $b['CantidadSolicitada'];
            $esperada = $campo === 'cantidadRecibida' ? (float) $b['CantidadDespachada'] : $solicitada;
            if ($cant === null) {
                $err["items.{$b['SKU']}"] = "SKU {$b['SKU']}: cantidad inválida.";
                continue;
            }
            if ($cant > $esperada + 0.005) {
                $limite = $campo === 'cantidadRecibida' ? 'despachado' : 'solicitado';
                $err["items.{$b['SKU']}"] = "SKU {$b['SKU']}: no puede superar lo {$limite} ({$esperada}).";
                continue;
            }
            $estadoItem = 'OK';
            if ($t['ItemsRequeridos'] === 'RECEPCION') {
                $danado = isset($it['estadoItem']) && strtoupper((string) $it['estadoItem']) === 'DANADO';
                if ($cant < $esperada - 0.005) {
                    $estadoItem = 'FALTANTE';
                } elseif ($danado) {
                    $estadoItem = 'DANADO';
                }
                if ($estadoItem !== 'OK') {
                    $hayDif = true;
                }
            } elseif ($cant < $solicitada - 0.005) {
                $hayDif = true;
                $estadoItem = 'FALTANTE';
            }
            $normal[] = ['idDetalle' => (int) $b['IdOrdenCompraDetalle'], 'sku' => $b['SKU'], 'cantidad' => $cant,
                         'solicitada' => $solicitada, 'estadoItem' => $estadoItem, 'campo' => $campo];
        }
        if ($err) {
            return;
        }

        $destino = $datos['estadoNuevo'];
        if ($destino === 'RECEPCION_CONFORME' && $hayDif) {
            $err['items'] = 'Hay faltantes o daños: registre la recepción como parcial, no como conforme.';
        } elseif ($destino === 'RECEPCION_PARCIAL' && !$hayDif) {
            $err['items'] = 'No hay diferencias entre lo despachado y lo recibido: use recepción conforme.';
        } elseif ($destino === 'EN_PREPARACION' && $hayDif) {
            $err['items'] = 'Hay diferencias de stock: use "Informar diferencias de stock".';
        } elseif ($destino === 'REVISION_CON_DIFERENCIAS' && !$hayDif) {
            $err['items'] = 'El stock cubre todo lo solicitado: use "Confirmar stock y preparar".';
        }
        $datos['items'] = $normal;
        $datos['hayDiferencias'] = $hayDif;
    }

    /** @return array<string, string> evidencia normalizada (numeroGuia, urlFoto, firma) */
    private function validarEvidencia(mixed $ev, array &$err): array
    {
        if (!is_array($ev)) {
            return [];
        }
        $salida = [];
        $guia = self::textoLimpio($ev['numeroGuia'] ?? null, 50);
        if ($guia !== null) {
            if (!preg_match('/^[A-Za-z0-9._\-\/ ]{1,50}$/', $guia)) {
                $err['evidencia.numeroGuia'] = 'Número de guía inválido.';
            } else {
                $salida['numeroGuia'] = $guia;
            }
        }
        $url = self::textoLimpio($ev['urlFoto'] ?? null, 500);
        if ($url !== null) {
            if (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                $err['evidencia.urlFoto'] = 'El enlace de la foto debe comenzar con http:// o https://';
            } else {
                $salida['urlFoto'] = $url;
            }
        }
        $firma = self::textoLimpio($ev['firma'] ?? null, 150);
        if ($firma !== null) {
            $salida['firma'] = $firma;
        }
        return $salida;
    }

    /**
     * Ejecuta una transición validada y registra el evento (inmutable).
     *
     * @param string $canal WEB | AGENTE_IA | VOZ | ENLACE (el actor sigue siendo la persona; AGENTE_IA y VOZ indican propuesta confirmada)
     * @return array resumen del cambio
     */
    public function transicionar(array $ctx, int $id, array $in, string $canal = 'WEB'): array
    {
        $canal = in_array($canal, ['WEB', 'AGENTE_IA', 'ENLACE', 'VOZ', 'CORREO'], true) ? $canal : 'WEB';
        $estadoNuevo = (string) ($in['estadoNuevo'] ?? '');
        $db = $this->model->db();

        $r = $db->transaction(function () use ($ctx, $id, $in, $estadoNuevo, $canal) {
            $p = $this->model->pedido($id, true);
            if (!$p || !$this->visible($ctx, $p)) {
                throw new PedidosException('Pedido no encontrado.', 404);
            }
            $v = $this->validarTransicion($ctx, $p, $estadoNuevo, $in);
            $t = $v['t'];
            $d = $v['datos'];
            $usuario = $ctx['idUsuario'];

            // 1. Líneas
            foreach ($d['items'] as $it) {
                $columna = $it['campo'] === 'cantidadDespachada' ? 'CantidadDespachada' : 'CantidadRecibida';
                $campos = [$columna => $it['cantidad']];
                if ($it['campo'] === 'cantidadRecibida') {
                    $campos['EstadoItem'] = $it['estadoItem'];
                }
                $this->model->actualizarItem($it['idDetalle'], $campos);
            }

            // 2. Cabecera
            $extra = [];
            if ($d['eta'] !== null) {
                $extra['FechaEstimadaEntrega'] = $d['eta'];
            }
            if ($d['estadoNuevo'] === 'APROBADA') {
                $extra['IdAprobador'] = $usuario;
            }
            if ($d['transportista'] !== null) {
                $extra['Transportista'] = $d['transportista'];
            }
            if ($d['idRepartidor'] !== null || ($d['transportista'] !== null && isset($ctx['externo']))) {
                $extra['IdRepartidor'] = $d['idRepartidor'];
            }
            if ($d['estadoNuevo'] === 'INGRESADO_A_BODEGA') {
                $extra['FechaIngresoBodega'] = date('c');
            }
            $this->model->aplicarEstado($id, $d['estadoNuevo'], $extra);

            // 3. Evento inmutable con la foto de las cantidades (BR-01)
            $fotoItems = array_map(fn($i) => [
                'sku' => $i['SKU'], 'solicitada' => (float) $i['CantidadSolicitada'],
                'despachada' => $i['CantidadDespachada'] !== null ? (float) $i['CantidadDespachada'] : null,
                'recibida' => $i['CantidadRecibida'] !== null ? (float) $i['CantidadRecibida'] : null,
                'estado' => $i['EstadoItem'],
            ], $this->model->items($id));
            foreach ($fotoItems as &$f) {
                foreach ($d['items'] as $it) {
                    if ($it['sku'] === $f['sku']) {
                        $f[$it['campo'] === 'cantidadDespachada' ? 'despachada' : 'recibida'] = $it['cantidad'];
                        if ($it['campo'] === 'cantidadRecibida') {
                            $f['estado'] = $it['estadoItem'];
                        }
                    }
                }
            }
            unset($f);

            $idEvento = $this->model->insertarEvento([
                'idOrdenCompra' => $id, 'estadoAnterior' => $p['EstadoActual'], 'estadoNuevo' => $d['estadoNuevo'],
                'rolActor' => $t['Rol'], 'idUsuarioActor' => $usuario, 'canal' => $canal,
                'eta' => $d['eta'] ?? self::iso($p['FechaEstimadaEntrega']),
                'observaciones' => $d['observaciones'],
                'evidenciaJson' => $d['evidencia'] ? json_encode($d['evidencia'], JSON_UNESCAPED_UNICODE) : null,
                'itemsJson' => json_encode($fotoItems, JSON_UNESCAPED_UNICODE),
            ], $ctx['externo'] ?? (string) $usuario);

            return [
                'pedido' => $p, 'estadoAnterior' => $p['EstadoActual'], 'estadoNuevo' => $d['estadoNuevo'],
                'idEvento' => $idEvento, 'rol' => $t['Rol'], 'hayDiferencias' => $d['hayDiferencias'] ?? false,
                'eta' => $d['eta'],
            ];
        });

        $p = $r['pedido'];
        $siguientes = in_array($r['estadoNuevo'], self::ESTADOS_FINALES, true) ? [] : $this->siguientesActores($r['estadoNuevo']);

        Audit::log('PEDIDO_TRANSICION', 'OrdenCompra', (string) $id, [
            'numeroOC' => $p['NumeroOC'], 'de' => $r['estadoAnterior'], 'a' => $r['estadoNuevo'], 'rol' => $r['rol'], 'canal' => $canal,
            'actorExterno' => $ctx['externo'] ?? null,
        ], null, $ctx['idUsuario']);

        if (in_array($r['estadoNuevo'], self::ESTADOS_FINALES, true)) {
            try {
                $this->model->resolverAlertasDe($id);
            } catch (\Throwable $e) {
                Logger::exception($e, ['origen' => __METHOD__]);
            }
        }
        $this->notificarProveedor($p, $r['estadoNuevo'], $r['hayDiferencias']);
        if ($r['estadoAnterior'] === 'ENTREGADO_A_TRANSPORTISTA' && $r['estadoNuevo'] === 'EN_RUTA') {
            $this->avisarSalidaAlResponsable($p, $r['idEvento']);
        }
        if (in_array($r['estadoNuevo'], ['ENTREGADO_A_TRANSPORTISTA', 'EN_RUTA'], true)) {
            $this->avisarSeguimientoTelegram($id, $r['estadoNuevo']);
        }
        if (($p['Tipo'] ?? 'COMPRA') === 'RETIRO' && $r['estadoNuevo'] === 'INGRESADO_A_BODEGA' && !empty($p['IdOrdenCompraPadre'])) {
            $this->cerrarSiCompleta((int) $p['IdOrdenCompraPadre']);
        }

        return [
            'id'                  => $id,
            'numeroOC'            => $p['NumeroOC'],
            'estadoAnterior'      => $r['estadoAnterior'],
            'estadoActual'        => $r['estadoNuevo'],
            'idEvento'            => $r['idEvento'],
            'fechaEvento'         => date('c'),
            'siguienteActor'      => $siguientes,
        ];
    }

    // ========================================================
    // ÓRDENES DE RETIRO (una orden de compra con varias entregas)
    // ========================================================

    /**
     * Saldo por producto de una orden de compra: lo pactado, lo ya programado en retiros, lo recibido
     * y lo que todavía se puede programar. Un retiro ya ingresado cuenta solo por lo que llegó.
     * @return array<string, array{sku:string, descripcion:string, pactada:float, programada:float, recibida:float, saldo:float}>
     */
    public function saldoDe(int $idPadre): array
    {
        $saldo = [];
        foreach ($this->model->items($idPadre) as $i) {
            $saldo[$i['SKU']] = ['sku' => $i['SKU'], 'descripcion' => $i['Descripcion'], 'pactada' => (float) $i['CantidadSolicitada'],
                'programada' => 0.0, 'recibida' => 0.0, 'saldo' => 0.0];
        }
        foreach ($this->model->itemsDeRetiros($idPadre) as $r) {
            if (!isset($saldo[$r['SKU']])) {
                continue;
            }
            $solicitada = (float) $r['CantidadSolicitada'];
            if ($r['EstadoActual'] === 'INGRESADO_A_BODEGA') {
                $recibida = (float) ($r['CantidadRecibida'] ?? 0);
                $saldo[$r['SKU']]['programada'] += $recibida;
                $saldo[$r['SKU']]['recibida'] += $recibida;
            } else {
                $saldo[$r['SKU']]['programada'] += $solicitada;
            }
        }
        foreach ($saldo as &$s) {
            $s['programada'] = round($s['programada'], 2);
            $s['recibida'] = round($s['recibida'], 2);
            $s['saldo'] = max(0.0, round($s['pactada'] - $s['programada'], 2));
        }
        unset($s);
        return $saldo;
    }

    /**
     * Programa una orden de retiro (una entrega) de una orden de compra ya validada.
     * Entrada: ventanaDesde, ventanaHasta, items [{sku, cantidad}], y opcionales responsableRecepcion y observaciones.
     * @return array{id:int, numeroOC:string, idPadre:int, numeroPadre:string, saldo:array}
     * @throws PedidosException 403 sin permiso, 404, 409 estado o saldo, 422 datos inválidos
     */
    public function crearRetiro(array $ctx, int $idPadre, array $in, string $canal = 'WEB'): array
    {
        if (!$this->tieneActor($ctx, 'EMISOR')) {
            throw new PedidosException('No tiene permiso para programar retiros.', 403);
        }
        $canal = in_array($canal, ['WEB', 'ENLACE', 'CORREO', 'AGENTE_IA', 'VOZ'], true) ? $canal : 'WEB';

        $padre = $this->model->pedido($idPadre);
        if (!$padre || !$this->visible($ctx, $padre)) {
            throw new PedidosException('Orden de compra no encontrada.', 404);
        }
        $this->exigirPadreAbierto($padre);

        // Las líneas del retiro salen de las de la orden: solo se indica el producto y la cantidad
        $porSku = [];
        foreach ($this->model->items($idPadre) as $i) {
            $porSku[mb_strtolower($i['SKU'])] = $i;
        }
        $lineas = [];
        $err = [];
        foreach ((is_array($in['items'] ?? null) ? $in['items'] : []) as $n => $it) {
            $sku = is_array($it) ? mb_strtolower((string) self::textoLimpio($it['sku'] ?? null, 50)) : '';
            if ($sku === '' || !isset($porSku[$sku])) {
                $err['items.' . ($n + 1)] = 'Línea ' . ($n + 1) . ': el producto no pertenece a la orden de compra.';
                continue;
            }
            $lineas[] = ['sku' => $porSku[$sku]['SKU'], 'descripcion' => $porSku[$sku]['Descripcion'], 'cantidad' => $it['cantidad'] ?? null];
        }
        if ($err) {
            throw new PedidosException('Hay productos que no están en la orden de compra.', 422, $err);
        }

        $d = $this->validarDatosOc([
            'idObra' => $padre['IdObra'], 'idProveedor' => $padre['IdProveedor'],
            'ventanaDesde' => $in['ventanaDesde'] ?? null, 'ventanaHasta' => $in['ventanaHasta'] ?? null,
            'plazoPagoDias' => $padre['PlazoPagoDias'],
            'responsableRecepcion' => $in['responsableRecepcion'] ?? $padre['ResponsableRecepcion'],
            'observaciones' => $in['observaciones'] ?? null, 'items' => $lineas,
        ]);
        $d['idEmisor'] = $ctx['idUsuario'];

        $r = $this->model->db()->transaction(function () use ($ctx, $idPadre, $d, $canal) {
            $padre = $this->model->pedido($idPadre, true);
            $this->exigirPadreAbierto($padre);

            $saldo = $this->saldoDe($idPadre);
            $err = [];
            foreach ($d['items'] as $it) {
                $libre = $saldo[$it['sku']]['saldo'] ?? 0.0;
                if ($it['cantidad'] > $libre + 0.0001) {
                    $err['items.' . $it['sku']] = "{$it['sku']}: pide {$it['cantidad']} y solo quedan {$libre} por programar (pactadas " . ($saldo[$it['sku']]['pactada'] ?? 0) . ').';
                }
            }
            if ($err) {
                throw new PedidosException('El retiro supera lo pactado en la orden de compra. ' . implode(' ', $err), 409, $err);
            }

            (new ObrasService())->exigirLibre($d['idObra'], $d['ventanaDesde'], $d['ventanaHasta']);
            $etiqueta = $ctx['idUsuario'];
            $n = $this->model->siguienteNumeroRetiro($idPadre);
            $numero = $padre['NumeroOC'] . '-R' . $n;
            while ($this->model->numeroEnUso($numero)) {
                $numero = $padre['NumeroOC'] . '-R' . (++$n);
            }

            $id = $this->model->crear($d + [
                'numeroOC' => $numero, 'estado' => 'APROBADA', 'tipo' => 'RETIRO', 'idPadre' => $idPadre,
                'idAprobador' => $padre['IdAprobador'],
            ], $etiqueta);
            $this->model->reemplazarItems($id, $d['items'], $etiqueta);
            $this->model->insertarEvento([
                'idOrdenCompra' => $id, 'estadoAnterior' => null, 'estadoNuevo' => 'APROBADA',
                'rolActor' => 'EMISOR', 'idUsuarioActor' => $ctx['idUsuario'], 'canal' => $canal, 'eta' => null,
                'observaciones' => "Retiro programado de la orden {$padre['NumeroOC']}.", 'evidenciaJson' => null,
                'itemsJson' => json_encode($d['items'], JSON_UNESCAPED_UNICODE),
            ], $etiqueta);

            if ($padre['EstadoActual'] === 'APROBADA') {
                $this->model->aplicarEstado($idPadre, 'EN_EJECUCION');
                $this->model->insertarEvento([
                    'idOrdenCompra' => $idPadre, 'estadoAnterior' => 'APROBADA', 'estadoNuevo' => 'EN_EJECUCION',
                    'rolActor' => 'EMISOR', 'idUsuarioActor' => $ctx['idUsuario'], 'canal' => $canal, 'eta' => null,
                    'observaciones' => "Se programó el primer retiro ({$numero}).", 'evidenciaJson' => null, 'itemsJson' => null,
                ], $etiqueta);
            }
            return ['id' => $id, 'numeroOC' => $numero, 'padre' => $padre];
        });

        Audit::log('RETIRO_CREADO', 'OrdenCompra', (string) $r['id'], [
            'numeroOC' => $r['numeroOC'], 'ordenCompra' => $r['padre']['NumeroOC'], 'lineas' => count($d['items']),
        ], null, $ctx['idUsuario']);

        try {
            $retiro = $this->model->pedido($r['id']);
            if ($retiro) {
                $this->avisarRetiroAlProveedor($retiro, $r['padre'], $d['items']);
            }
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
        }

        return ['id' => $r['id'], 'numeroOC' => $r['numeroOC'], 'idPadre' => $idPadre, 'numeroPadre' => $r['padre']['NumeroOC'],
            'saldo' => array_values($this->saldoDe($idPadre))];
    }

    /** Una orden de compra solo admite retiros mientras está aprobada o en ejecución. */
    private function exigirPadreAbierto(?array $padre): void
    {
        if (!$padre) {
            throw new PedidosException('Orden de compra no encontrada.', 404);
        }
        if (($padre['Tipo'] ?? 'COMPRA') !== 'COMPRA') {
            throw new PedidosException('Un retiro no admite otros retiros: programe el retiro sobre la orden de compra.', 409);
        }
        if (!in_array($padre['EstadoActual'], ['APROBADA', 'EN_EJECUCION'], true)) {
            throw new PedidosException(
                'La orden ' . $padre['NumeroOC'] . ' está en «' . self::etiquetaEstado($padre['EstadoActual'])
                . '»: solo se pueden programar retiros cuando está aprobada o en ejecución.', 409
            );
        }
    }

    /**
     * Cierra la orden de compra a mano, aunque quede saldo sin recibir (queda el motivo y el saldo en la línea de tiempo).
     * @throws PedidosException
     */
    public function cerrarOrden(array $ctx, int $idPadre, string $motivo, string $canal = 'WEB'): array
    {
        if (!$this->tieneActor($ctx, 'EMISOR')) {
            throw new PedidosException('No tiene permiso para cerrar órdenes de compra.', 403);
        }
        $canal = in_array($canal, ['WEB', 'ENLACE', 'CORREO', 'AGENTE_IA', 'VOZ'], true) ? $canal : 'WEB';
        $motivo = self::textoLimpio($motivo, 500) ?? '';
        if (mb_strlen($motivo) < 5) {
            throw new PedidosException('Indique el motivo del cierre (mínimo 5 caracteres).', 422, ['motivo' => 'Obligatorio.']);
        }
        $pendiente = [];
        $numero = '';
        $this->model->db()->transaction(function () use ($ctx, $idPadre, $motivo, $canal, &$pendiente, &$numero) {
            $padre = $this->model->pedido($idPadre, true);
            if (!$padre || !$this->visible($ctx, $padre)) {
                throw new PedidosException('Orden de compra no encontrada.', 404);
            }
            if (($padre['Tipo'] ?? 'COMPRA') !== 'COMPRA' || $padre['EstadoActual'] !== 'EN_EJECUCION') {
                throw new PedidosException('Solo se puede cerrar una orden de compra que está en ejecución.', 409);
            }
            foreach ($this->model->retiros($idPadre) as $ret) {
                if ($ret['EstadoActual'] !== 'INGRESADO_A_BODEGA') {
                    throw new PedidosException('Hay retiros en curso (' . $ret['NumeroOC'] . ' está en «' . self::etiquetaEstado($ret['EstadoActual'])
                        . '»). Termínelos antes de cerrar la orden.', 409);
                }
            }
            $numero = $padre['NumeroOC'];
            foreach ($this->saldoDe($idPadre) as $s) {
                $falta = round($s['pactada'] - $s['recibida'], 2);
                if ($falta > 0) {
                    $pendiente[] = ['sku' => $s['sku'], 'faltan' => $falta];
                }
            }
            $this->model->aplicarEstado($idPadre, 'CERRADA', ['MotivoCierre' => $motivo]);
            $this->model->insertarEvento([
                'idOrdenCompra' => $idPadre, 'estadoAnterior' => 'EN_EJECUCION', 'estadoNuevo' => 'CERRADA',
                'rolActor' => 'EMISOR', 'idUsuarioActor' => $ctx['idUsuario'], 'canal' => $canal, 'eta' => null,
                'observaciones' => 'Cierre manual: ' . $motivo . ($pendiente ? ' Saldo sin recibir: ' . implode(', ', array_map(fn($x) => "{$x['sku']} ({$x['faltan']})", $pendiente)) . '.' : ''),
                'evidenciaJson' => null, 'itemsJson' => json_encode($pendiente, JSON_UNESCAPED_UNICODE),
            ], (string) $ctx['idUsuario']);
        });
        Audit::log('ORDEN_CERRADA', 'OrdenCompra', (string) $idPadre, ['numeroOC' => $numero, 'motivo' => $motivo, 'saldoPendiente' => $pendiente], null, $ctx['idUsuario']);
        return ['id' => $idPadre, 'numeroOC' => $numero, 'estadoActual' => 'CERRADA', 'saldoPendiente' => $pendiente];
    }

    /** Cuando el último retiro ingresa a bodega y todo lo pactado llegó, la orden de compra se cierra sola. */
    private function cerrarSiCompleta(int $idPadre): void
    {
        try {
            $this->model->db()->transaction(function () use ($idPadre) {
                $padre = $this->model->pedido($idPadre, true);
                if (!$padre || $padre['EstadoActual'] !== 'EN_EJECUCION') {
                    return;
                }
                foreach ($this->model->retiros($idPadre) as $ret) {
                    if ($ret['EstadoActual'] !== 'INGRESADO_A_BODEGA') {
                        return;
                    }
                }
                foreach ($this->saldoDe($idPadre) as $s) {
                    if ($s['recibida'] + 0.0001 < $s['pactada']) {
                        return;
                    }
                }
                $this->model->aplicarEstado($idPadre, 'CERRADA', ['FechaIngresoBodega' => date('c')]);
                $this->model->insertarEvento([
                    'idOrdenCompra' => $idPadre, 'estadoAnterior' => 'EN_EJECUCION', 'estadoNuevo' => 'CERRADA',
                    'rolActor' => 'SISTEMA', 'idUsuarioActor' => null, 'canal' => 'SISTEMA', 'eta' => null,
                    'observaciones' => 'Se recibió todo lo pactado en la orden de compra.', 'evidenciaJson' => null, 'itemsJson' => null,
                ], 'sistema');
                Audit::log('ORDEN_CERRADA', 'OrdenCompra', (string) $idPadre, ['numeroOC' => $padre['NumeroOC'], 'motivo' => 'todo recibido'], 'sistema');
            });
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
        }
    }

    /** Aviso al proveedor de un retiro nuevo: chat (si tiene cuenta) y correo con la ventana, las cantidades y su enlace. */
    private function avisarRetiroAlProveedor(array $retiro, array $padre, array $items): void
    {
        $desde = self::dt($retiro['VentanaDesde'] ?? null);
        $hasta = self::dt($retiro['VentanaHasta'] ?? null);
        $ventana = $desde && $hasta ? 'entre el ' . self::fechaCorta($desde) . ' y el ' . self::fechaCorta($hasta) : null;
        $lineas = implode("\n", array_map(fn($i) => '- ' . rtrim(rtrim(number_format((float) $i['cantidad'], 2, '.', ''), '0'), '.') . ' × ' . $i['descripcion'] . ' (' . $i['sku'] . ')', $items));
        $url = null;
        try {
            if (!empty($retiro['ProveedorIdUsuario'])) {
                $url = (new EnlacesService($this))->emitirParaSistema($retiro, (string) $retiro['ProveedorIdUsuario']);
            }
        } catch (\Throwable $e) {
            Logger::warning('No se pudo emitir el enlace del retiro', ['retiro' => $retiro['NumeroOC'], 'error' => $e->getMessage()]);
        }
        $cuerpo = "Se programó el retiro {$retiro['NumeroOC']} de la orden de compra {$padre['NumeroOC']}.\n"
            . 'Obra: ' . $retiro['ObraNombre'] . "\n" . ($ventana ? "Ventana de entrega: {$ventana}\n" : '')
            . "Productos de este retiro:\n{$lineas}\n";
        $ms = new MensajeriaService();
        try {
            if (!empty($retiro['ProveedorIdUsuario'])) {
                $ms->enviar((int) $retiro['IdProveedor'], 'WEB', $cuerpo . ($url !== null ? "Responder desde el celular, sin contraseña: {$url}" : ''), null, null, 'AGENTE', null, 'SISTEMA');
            }
        } catch (\Throwable $e) {
            Logger::warning('No se pudo avisar el retiro por el chat', ['retiro' => $retiro['NumeroOC'], 'error' => $e->getMessage()]);
        }
        try {
            $ms->avisarGestion($retiro, "Retiro {$retiro['NumeroOC']} programado: actualice su estado", $cuerpo);
        } catch (\Throwable $e) {
            Logger::warning('No se pudo enviar el correo del retiro', ['retiro' => $retiro['NumeroOC'], 'error' => $e->getMessage()]);
        }
    }

    // ========================================================
    // NOTIFICACIONES (mejor esfuerzo: nunca rompen la transición)
    // ========================================================

    private function avisarSalidaAlResponsable(array $pedido, int $evento): void
    {
        try {
            $mensaje = $this->model->db()->transaction(function () use ($pedido, $evento) {
                $enlace = (new EnlacesService($this))->emitirRecepcion($pedido, $evento);
                return (new MensajeriaService())->avisarRecepcion($enlace, $pedido);
            });
            Audit::log('RECEPCION_EN_COLA', 'PedidoEvento', (string) $evento, ['mensaje' => $mensaje], 'sistema');
        } catch (\Throwable $e) {
            $motivo = $e instanceof PedidosException || $e instanceof MensajeriaException
                ? $e->getMessage() : 'No se pudo encolar el aviso de recepción.';
            Logger::warning($motivo, ['evento' => $evento]);
            Audit::log('RECEPCION_SIN_AVISO', 'PedidoEvento', (string) $evento, ['motivo' => $motivo], 'sistema');
        }
    }

    /** Telegram conserva sus destinatarios, independientemente del correo de recepción. */
    private function avisarSeguimientoTelegram(int $id, string $estadoNuevo): void
    {
        try {
            $ms = new MensajeriaService();
            $enlaces = new EnlacesService($this);
            $p = $this->model->pedido($id);
            if (!$p) {
                return;
            }
            $horas = (int) $this->cfg['enlace_horas'];
            $doc = $p['NumeroOC'];
            $obra = (string) ($p['ObraNombre'] ?? '');

            if ($estadoNuevo === 'ENTREGADO_A_TRANSPORTISTA' && !empty($p['IdRepartidor'])) {
                $idRep = (string) $p['IdRepartidor'];
                $url = $enlaces->emitirParaSistema($p, $idRep);
                $ms->enviarTelegramUsuario($idRep,
                    "Salió del recinto del proveedor el pedido {$doc} hacia {$obra}."
                    . ($url !== null ? "\nActualice la ruta y registre la entrega desde este enlace (vale {$horas} h):\n{$url}" : ''));
            }

            if ($estadoNuevo === 'EN_RUTA') {
                foreach ($this->model->usuariosConRol('Recepcionista') as $u) {
                    $idRec = (string) $u['IdUsuario'];
                    $url = $enlaces->emitirParaSistema($p, $idRec);
                    if ($url === null) {
                        continue;
                    }
                    $ms->enviarTelegramUsuario($idRec,
                        "El pedido {$doc} va en ruta hacia {$obra}."
                        . "\nCuando llegue, apruebe la recepción desde este enlace (vale {$horas} h):\n{$url}");
                }
            }
        } catch (\Throwable $e) {
            Logger::warning('No se pudo emitir el aviso de seguimiento por Telegram', ['pedido' => $id, 'error' => $e->getMessage()]);
        }
    }

    private function notificarProveedor(array $p, string $estado, bool $hayDiferencias): void
    {
        $textos = [
            'APROBADA'                => 'La orden %s fue validada: quedó bien ingresada en el sistema. Por favor revise el stock y confirme la preparación en Pedidos.',
            'RECHAZADA'               => 'La orden %s fue rechazada por el aprobador. No requiere acción de su parte.',
            'RECEPCION_PARCIAL'       => 'En la recepción de la orden %s hubo faltantes o daños. Revise el detalle en Pedidos.',
            'RECEPCION_RECHAZADA'     => 'La recepción de la orden %s fue rechazada en obra. Revise el detalle en Pedidos.',
            'EN_DISPUTA_O_REPOSICION' => 'La orden %s quedó en disputa o reposición. Se espera su respuesta en Pedidos (objetivo: una semana).',
            'INGRESADO_A_BODEGA'      => 'La orden %s fue recibida e ingresada a la bodega de la obra. Gracias.',
        ];
        if (!isset($textos[$estado])) {
            return;
        }
        // Tras la validación, el proveedor también recibe un correo para actualizar el estado, tenga o no cuenta del portal
        $correo = $estado === 'APROBADA';
        if (empty($p['ProveedorIdUsuario']) && !$correo) {
            return;
        }
        $texto = sprintf($textos[$estado], $p['NumeroOC']);
        $url = null;
        try {
            // Si al proveedor le toca actuar, el aviso lleva un enlace de un toque (check o chat de voz)
            if (!empty($p['ProveedorIdUsuario']) && in_array($estado, ['APROBADA', 'EN_DISPUTA_O_REPOSICION'], true)) {
                $url = (new EnlacesService($this))->emitirParaSistema($p, (string) $p['ProveedorIdUsuario']);
                if ($url !== null) {
                    $texto .= "\nResponder desde el celular, sin contraseña (vale " . (int) $this->cfg['enlace_horas'] . " h): " . $url;
                }
            }
            if (!empty($p['ProveedorIdUsuario'])) {
                (new MensajeriaService())->enviar(
                    (int) $p['IdProveedor'], 'WEB', $texto,
                    null, null, 'AGENTE', null, 'SISTEMA'
                );
            }
        } catch (\Throwable $e) {
            Logger::warning('No se pudo avisar al proveedor por el chat', ['pedido' => $p['IdOrdenCompra'], 'error' => $e->getMessage()]);
        }
        if ($correo) {
            $this->correoAlProveedorTrasValidacion($p);
        }
    }

    /** Correo al proveedor cuando la orden fue validada: qué debe hacer y cómo actualizar el estado. Mejor esfuerzo. */
    private function correoAlProveedorTrasValidacion(array $p): void
    {
        try {
            $obra = (string) ($p['ObraNombre'] ?? '');
            $desde = self::dt($p['VentanaDesde'] ?? null);
            $hasta = self::dt($p['VentanaHasta'] ?? null);
            $ventana = $desde && $hasta ? 'entre el ' . self::fechaCorta($desde) . ' y el ' . self::fechaCorta($hasta) : null;
            $txt = "Hola,\n\nLa orden de compra {$p['NumeroOC']} quedó validada: los datos están correctamente ingresados en ObraSync y ya puede prepararla.\n\n"
                . ($obra !== '' ? "Obra: {$obra}\n" : '')
                . ($ventana ? "Ventana de entrega: {$ventana}\n" : '')
                . "\nQué debe hacer:\n1. Revisar el stock y confirmar la preparación.\n2. Ir actualizando el estado de la orden (en revisión, en preparación, empacado, listo para retiro).\n\n";
            (new MensajeriaService())->avisarGestion($p, "Orden de compra {$p['NumeroOC']} validada: actualice su estado", $txt);
        } catch (\Throwable $e) {
            Logger::warning('No se pudo enviar el correo al proveedor tras la validación', ['pedido' => $p['IdOrdenCompra'], 'error' => $e->getMessage()]);
        }
    }

    // ========================================================
    // ALERTAS (las ejecuta el proceso en segundo plano)
    // ========================================================

    /** Abre alertas nuevas, avisa por el chat al proveedor y cierra las que ya no aplican. @return int alertas nuevas */
    public function procesarAlertas(): int
    {
        $ahora = self::ahora();
        $nuevas = 0;
        foreach ($this->model->pedidosAbiertos() as $p) {
            $id = (int) $p['IdOrdenCompra'];
            $riesgo = self::evaluarRiesgo($p, $ahora, $this->cfg);
            $abiertas = $this->model->alertasAbiertas($id);
            $vigentes = [];

            foreach ($riesgo['alertas'] as $a) {
                $vigentes[$a['tipo']] = true;
                if (isset($abiertas[$a['tipo']])) {
                    continue;
                }
                $idAlerta = $this->model->crearAlerta($id, $a['tipo'], $a['mensaje']);
                $nuevas++;
                Audit::log('PEDIDO_ALERTA', 'OrdenCompra', (string) $id, ['tipo' => $a['tipo']], 'sistema');
                if ($this->avisarAlertaAlProveedor($p, $a)) {
                    $this->model->marcarAlertaNotificada($idAlerta);
                }
            }
            foreach ($abiertas as $tipo => $fila) {
                if (!isset($vigentes[$tipo])) {
                    $this->model->resolverAlerta((int) $fila['IdPedidoAlerta']);
                }
            }
        }
        return $nuevas;
    }

    private function avisarAlertaAlProveedor(array $p, array $alerta): bool
    {
        if (empty($p['ProveedorIdUsuario'])) {
            return false;
        }
        // La inactividad solo le compete al proveedor cuando es él quien debe actuar
        if ($alerta['tipo'] === 'INACTIVIDAD' && !in_array('BODEGA_ORIGEN', $this->siguientesActores($p['EstadoActual']), true)) {
            return false;
        }
        try {
            $texto = 'Aviso de la orden ' . $p['NumeroOC'] . ': ' . $alerta['mensaje'];
            $url = (new EnlacesService($this))->emitirParaSistema($p, (string) $p['ProveedorIdUsuario']);
            if ($url !== null) {
                $texto .= "\nInformar o consultar desde el celular, sin contraseña (vale " . (int) $this->cfg['enlace_horas'] . " h): " . $url;
            }
            (new MensajeriaService())->enviar(
                (int) $p['IdProveedor'], 'WEB', $texto,
                null, null, 'AGENTE', null, 'SISTEMA'
            );
            return true;
        } catch (\Throwable $e) {
            Logger::warning('No se pudo enviar la alerta al proveedor', ['pedido' => $p['IdOrdenCompra'], 'error' => $e->getMessage()]);
            return false;
        }
    }

    // ========================================================
    // INDICADORES (circuito de aprendizaje, informe cap. 19)
    // ========================================================

    public function indicadores(array $ctx): array
    {
        $filas = $this->model->baseIndicadores($ctx['alcance']);

        $nuevo = fn() => ['pedidos' => 0, 'entregados' => 0, 'aTiempo' => 0, 'conDiferencias' => 0,
                          'reprogramaciones' => 0, 'incidencias' => 0, 'disputas' => 0, 'disputaDiasTotal' => 0.0, 'disputasCerradas' => 0];
        $porProv = [];
        $porObra = [];
        $total = $nuevo();

        foreach ($filas as $f) {
            $entrega = self::dt($f['FechaEntrega']);
            $hasta = self::dt($f['VentanaHasta']);
            $aTiempo = $entrega && $hasta && $entrega <= $hasta;
            $ini = self::dt($f['InicioDisputa']);
            $fin = self::dt($f['FinDisputa']);

            $kp = (int) $f['IdProveedor'];
            $ko = (int) $f['IdObra'];
            $porProv[$kp] ??= ['id' => $kp, 'nombre' => $f['ProveedorNombre'], 'organizacion' => $f['ProveedorOrganizacion']] + $nuevo();
            $porObra[$ko] ??= ['id' => $ko, 'nombre' => $f['ObraNombre']] + $nuevo();

            $acumular = function (array &$acc) use ($f, $entrega, $aTiempo, $ini, $fin): void {
                $acc['pedidos']++;
                if ($entrega) {
                    $acc['entregados']++;
                    if ($aTiempo) {
                        $acc['aTiempo']++;
                    }
                }
                if ((int) $f['ConDiferencias'] === 1) {
                    $acc['conDiferencias']++;
                }
                $acc['reprogramaciones'] += (int) $f['Reprogramaciones'];
                $acc['incidencias'] += (int) $f['Incidencias'];
                if ($ini) {
                    $acc['disputas']++;
                    if ($fin && $fin > $ini) {
                        $acc['disputasCerradas']++;
                        $acc['disputaDiasTotal'] += ($fin->getTimestamp() - $ini->getTimestamp()) / 86400;
                    }
                }
            };
            $acumular($porProv[$kp]);
            $acumular($porObra[$ko]);
            $acumular($total);
        }

        $cerrar = function (array $a): array {
            $a['pctATiempo'] = $a['entregados'] > 0 ? round(100 * $a['aTiempo'] / $a['entregados'], 1) : null;
            $a['pctConDiferencias'] = $a['entregados'] > 0 ? round(100 * $a['conDiferencias'] / $a['entregados'], 1) : null;
            $a['diasMediosDisputa'] = $a['disputasCerradas'] > 0 ? round($a['disputaDiasTotal'] / $a['disputasCerradas'], 1) : null;
            unset($a['disputaDiasTotal']);
            return $a;
        };

        $proveedores = array_map($cerrar, array_values($porProv));
        usort($proveedores, fn($a, $b) => ($a['pctATiempo'] ?? 101) <=> ($b['pctATiempo'] ?? 101));

        return [
            'general'     => $cerrar($total),
            'proveedores' => $proveedores,
            'obras'       => array_map($cerrar, array_values($porObra)),
        ];
    }

    // ========================================================
    // CONTEXTO PARA EL AGENTE DEL CHAT (solo lectura, datos del propio proveedor)
    // ========================================================

    /** Resumen textual de los pedidos activos de un proveedor (para el agente del chat web). */
    public function resumenParaAgente(int $idContacto): string
    {
        $filas = $this->model->listar(['todos' => false, 'idContacto' => $idContacto], null, null, null, null, 40);
        $ahora = self::ahora();
        $lineas = [];
        foreach ($filas as $p) {
            if (in_array($p['EstadoActual'], self::ESTADOS_FINALES, true) || in_array($p['EstadoActual'], ['BORRADOR', 'EN_EJECUCION'], true)) {
                continue;   // la orden de compra en ejecución se informa por sus retiros
            }
            $r = self::evaluarRiesgo($p, $ahora, $this->cfg);
            $hasta = self::dt($p['VentanaHasta']);
            $eta = self::dt($p['FechaEstimadaEntrega']);
            $limpio = fn(string $s) => mb_substr(preg_replace('/[^\p{L}\p{N} ._\-\/]/u', '', $s) ?? '', 0, 60);
            $lineas[] = sprintf(
                '- %s | obra: %s | estado: %s | validada (aprobada): %s | ventana hasta: %s | ETA: %s | situación: %s',
                $limpio($p['NumeroOC']), $limpio((string) $p['ObraNombre']), self::etiquetaEstado($p['EstadoActual']),
                // Dato explícito: los modelos pequeños confunden "empacado" o "listo para retiro" con "pendiente de aprobación"
                in_array($p['EstadoActual'], ['PENDIENTE_APROBACION', 'RECHAZADA', 'DEVUELTA_EMISOR'], true) ? 'no' : 'sí',
                $hasta ? self::fechaCorta($hasta) : 's/d', $eta ? self::fechaCorta($eta) : 'sin informar',
                ['OK' => 'sin alertas', 'EN_RIESGO' => 'en riesgo', 'ATRASADO' => 'atrasado'][$r['nivel']]
            );
            if (count($lineas) >= 10) {
                break;
            }
        }
        return $lineas ? implode("\n", $lineas) : '';
    }
}
