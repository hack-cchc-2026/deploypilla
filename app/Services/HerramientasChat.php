<?php
namespace App\Services;

use App\Models\PedidosModel;

final class HerramientasChat
{
    private const CONSULTAS = [
        'pedidos' => 'Órdenes y retiros visibles, obras, proveedores, estado, plazos, llegada, stock e inspección.',
        'materiales' => 'Líneas por folio con cantidades solicitadas, despachadas y recibidas. Nulo significa no informado.',
        'historial' => 'Transiciones por folio con fecha, rol y canal de origen.',
        'alertas' => 'Alertas abiertas por pedido, tipo y fecha.',
        'indicadores' => 'Resumen de todos los pedidos operativos seleccionados, sin duplicar padres con retiros.',
    ];

    public function __construct(private PedidosModel $model, private array $alcance) {}

    public static function definiciones(): array
    {
        $tools = [];
        foreach (self::CONSULTAS as $nombre=>$descripcion) {
            $tools[] = ['type'=>'function','function'=>[
                'name'=>$nombre, 'description'=>$descripcion,
                'parameters'=>['type'=>'object','additionalProperties'=>false,'properties'=>[
                    'folios'=>['type'=>'array','items'=>['type'=>'string'],'maxItems'=>20,'description'=>'Folios exactos, si se conocen.'],
                    'obra'=>['type'=>'string','description'=>'Parte del nombre de la obra'],
                    'proveedor'=>['type'=>'string','description'=>'Parte del nombre del proveedor'],
                    'estado'=>['type'=>'string','description'=>'Código exacto del estado actual'],
                    'desde'=>['type'=>'string','description'=>'Fecha de registro en Chile YYYY-MM-DD, inclusiva'],
                    'hasta'=>['type'=>'string','description'=>'Fecha de registro en Chile YYYY-MM-DD, inclusiva'],
                    'pagina'=>['type'=>'integer','minimum'=>1,'description'=>'Página de pedidos, desde 1'],
                ]],
            ]];
        }
        return $tools;
    }

    public static function limpiar(string $texto): string
    {
        return preg_replace('~https?://\S+|[\w.+-]+@[\w.-]+|[a-f0-9]{48,}|sk-[\w-]{12,}~iu', '[omitido]', $texto);
    }

    public function consultar(string $nombre, array $args): array
    {
        if (!isset(self::CONSULTAS[$nombre]) || array_diff(array_keys($args), ['folios','obra','proveedor','estado','desde','hasta','pagina'])) {
            return ['error'=>'Herramienta o filtro no permitido.'];
        }
        $pagina = $args['pagina'] ?? 1;
        $folios = $args['folios'] ?? [];
        if (!is_int($pagina) || $pagina < 1 || $pagina > 10000 || !is_array($folios) || !array_is_list($folios) || count($folios)>20) {
            return ['error'=>'Página o selección de folios no válida.'];
        }
        foreach (array_merge($folios, array_values(array_diff_key($args, ['folios'=>1,'pagina'=>1]))) as $valor) {
            if (!is_string($valor) || trim($valor)==='' || mb_strlen($valor)>200) return ['error'=>'Filtro no válido.'];
        }
        foreach (['desde','hasta'] as $campo) {
            if (isset($args[$campo])) {
                $dia = \DateTimeImmutable::createFromFormat('!Y-m-d', $args[$campo]);
                if (!$dia || $dia->format('Y-m-d') !== $args[$campo]) return ['error'=>'Fecha no válida.'];
            }
        }
        $folios = array_map('mb_strtoupper', $folios);
        $visibles = $this->model->datosChat($this->alcance);
        $padres = array_column($visibles, 'NumeroOC', 'IdOrdenCompra');
        if ($nombre === 'indicadores') $visibles = AnalisisProveedores::operativos($visibles);
        $filas = array_filter($visibles, static function ($p) use ($folios, $args) {
            $fecha = AnalisisProveedores::fecha($p['FechaCreacion'], 'Y-m-d');
            return (!$folios || in_array(mb_strtoupper($p['NumeroOC']), $folios, true))
                && (!isset($args['obra']) || mb_stripos($p['Obra'], $args['obra']) !== false)
                && (!isset($args['proveedor']) || mb_stripos($p['Proveedor'], $args['proveedor']) !== false)
                && (!isset($args['estado']) || $p['EstadoActual'] === strtoupper($args['estado']))
                && (!isset($args['desde']) || $fecha >= $args['desde'])
                && (!isset($args['hasta']) || $fecha <= $args['hasta']);
        });
        $resultado = ['totalPedidos'=>count($filas)];
        if (!$filas) return $resultado;
        if ($nombre === 'indicadores') {
            $datos = (new DiagnosticoProveedores($this->model, []))->evaluar($filas, 'general');
            $tiempos = array_column($datos['duraciones'], 'seg');
            return $resultado + array_intersect_key($datos, array_flip(['conteo','stock','revisiones','diferencias','inspecciones']))
                + ['proveedores'=>count($datos['grupos']), 'preparacionesMedidas'=>count($tiempos),
                   'mediaPreparacionMin'=>$tiempos ? round(array_sum($tiempos)/count($tiempos)/60, 2) : null];
        }
        $limite = $nombre === 'pedidos' ? 30 : 10;
        $resultado['pagina'] = $pagina;
        $resultado['hayMas'] = count($filas) > $pagina*$limite;
        $resultado['datos'] = [];
        foreach (array_slice($filas, ($pagina-1)*$limite, $limite) as $p) {
            $id = (int) $p['IdOrdenCompra'];
            $fila = ['folio'=>$p['NumeroOC'], 'obra'=>$p['Obra'], 'proveedor'=>$p['Proveedor']];
            if ($nombre === 'pedidos') {
                $fila += array_intersect_key($p, array_flip(['EstadoActual','FechaCreacion','VentanaDesde','VentanaHasta',
                    'FechaEstimadaEntrega','Inicio','Listo','Llegada','StockParcial','Revisado','Inspeccion','Diferencia']));
                $fila['puntualidad'] = AnalisisProveedores::llegada($p);
                $fila['tipo'] = $p['IdOrdenCompraPadre'] ? 'retiro' : 'orden';
                $fila['ordenPadre'] = $padres[$p['IdOrdenCompraPadre']] ?? null;
            } else {
                [$datos,$campos] = match ($nombre) {
                    'materiales'=>[$this->model->items($id), ['SKU','Descripcion','CantidadSolicitada','CantidadDespachada','CantidadRecibida','EstadoItem']],
                    'historial'=>[$this->model->eventos($id), ['EstadoAnterior','EstadoNuevo','RolActor','CanalOrigen','FechaEvento']],
                    'alertas'=>[array_values($this->model->alertasAbiertas($id)), ['Tipo','FechaCreacion']],
                };
                $fila['total'] = count($datos);
                $fila[$nombre] = array_map(static fn($d) => array_intersect_key($d, array_flip($campos)), array_slice($datos, 0, 50));
                $fila['EstadoActual'] = $p['EstadoActual'];
                // Antes de entregar la carga, la columna de despacho recoge disponibilidad en origen.
                if ($nombre === 'materiales' && ProveedorEnlaceService::admiteEtapa($p['EstadoActual'])) {
                    foreach ($fila['materiales'] as &$item) {
                        $item['CantidadDisponibleEnOrigen'] = $item['CantidadDespachada'];
                        unset($item['CantidadDespachada']);
                    }
                    unset($item);
                }
            }
            if (strlen(json_encode($resultado)) + strlen(json_encode($fila)) > 48000) {
                $resultado['parcial'] = true;
                break;
            }
            $resultado['datos'][] = $fila;
        }
        array_walk_recursive($resultado, static function (&$v) {
            if (is_string($v)) $v = self::limpiar($v);
        });
        return $resultado;
    }
}
