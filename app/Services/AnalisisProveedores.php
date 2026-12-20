<?php
namespace App\Services;

final class AnalisisProveedores
{
    public static function operativos(array $filas): array
    {
        $padres = array_flip(array_filter(array_column($filas, 'IdOrdenCompraPadre')));
        return array_values(array_filter($filas, static fn($p) => !isset($padres[$p['IdOrdenCompra']])
            && !in_array($p['EstadoActual'], ['BORRADOR','PENDIENTE_APROBACION','DEVUELTA_EMISOR','RECHAZADA'], true)));
    }

    public static function fecha(?string $valor, string $formato = 'd/m/Y H:i'): string
    {
        return $valor ? (new \DateTimeImmutable($valor))->setTimezone(new \DateTimeZone('America/Santiago'))->format($formato)
            : 'sin informar';
    }

    public static function llegada(array $p): ?string
    {
        if (!$p['Llegada'] || !$p['VentanaDesde'] || !$p['VentanaHasta']) {
            return null;
        }
        $fecha = new \DateTimeImmutable($p['Llegada']);
        if ($fecha < new \DateTimeImmutable($p['VentanaDesde'])) {
            return 'anticipada';
        }
        return $fecha > new \DateTimeImmutable($p['VentanaHasta']) ? 'tardia' : 'enVentana';
    }

    public static function detalle(array $p, array $items): string
    {
        $texto = [
            $p['NumeroOC'] . ' · ' . PedidosService::etiquetaEstado($p['EstadoActual']),
            $p['Proveedor'] . ' · ' . $p['Obra'],
            'Ventana: ' . self::fecha($p['VentanaDesde']) . ' a ' . self::fecha($p['VentanaHasta']) . ' (Chile)',
            'ETA: ' . self::fecha($p['FechaEstimadaEntrega']) . ' · Llegada real: ' . self::fecha($p['Llegada']),
        ];
        $cantidad = static fn($v) => $v === null ? 'sin informar' : (string) (float) $v;
        foreach ($items as $i) {
            $texto[] = "\n{$i['SKU']} · {$i['Descripcion']}\nPedido: " . $cantidad($i['CantidadSolicitada'])
                . ' · Despachado: ' . $cantidad($i['CantidadDespachada']) . ' · Recibido: ' . $cantidad($i['CantidadRecibida']);
            if ($i['CantidadDespachada'] !== null && $i['CantidadRecibida'] !== null) {
                $faltan = round((float) $i['CantidadDespachada'] - (float) $i['CantidadRecibida'], 3);
                if ($faltan > 0) {
                    $texto[] = "Faltante respecto del despacho: {$faltan}";
                }
            }
        }
        return implode("\n", $texto);
    }

    private static function proporcion(int $casos, int $total): string
    {
        return $total ? "{$casos} de {$total} (" . round(100 * $casos / $total, 1) . '%)' : 'sin datos suficientes';
    }

    public static function comparar(array $filas, string $metrica): string
    {
        $grupos = [];
        foreach ($filas as $p) {
            $grupos[$p['IdProveedor']][] = $p;
        }
        $bloques = [];
        $escasos = false;
        $destacados = [];
        $totalDatos = 0;
        foreach ($grupos as $grupo) {
            $tiempos = [];
            $llegadas = ['anticipada'=>0, 'tardia'=>0, 'enVentana'=>0];
            $referencias = [];
            foreach ($grupo as $p) {
                if ($p['Inicio'] && $p['Listo'] && strtotime($p['Listo']) >= strtotime($p['Inicio'])) {
                    $tiempos[] = strtotime($p['Listo']) - strtotime($p['Inicio']);
                }
                $llegada = self::llegada($p);
                if ($llegada) {
                    $llegadas[$llegada]++;
                }
                $referencias[] = $p['NumeroOC'];
                if ($metrica === 'stock' || $metrica === 'recepcion') {
                    $stock = $metrica === 'stock';
                    $totalDatos += (int) $p[$stock ? 'Revisado' : 'Inspeccion'];
                    if ($p[$stock ? 'StockParcial' : 'Diferencia']) {
                        $destacados[] = $p['Proveedor'] . ' (' . $p['NumeroOC'] . ')';
                    }
                }
            }
            $n = count($grupo);
            $escasos = $escasos || $n < 2;
            $lineas = [$grupo[0]['Proveedor'] . ' · ' . $n . ($n === 1 ? ' pedido' : ' pedidos')];
            if (in_array($metrica, ['general','preparacion'], true)) {
                $media = $tiempos ? array_sum($tiempos) / count($tiempos) / 60 : null;
                $lineas[] = 'Preparación media: ' . ($tiempos
                    ? ($media < 1 ? 'menos de 1 min' : round($media, 1) . ' min') . ' (' . count($tiempos) . ' con inicio y fin)'
                    : 'sin tiempos completos');
            }
            if (in_array($metrica, ['general','stock'], true)) {
                $lineas[] = 'Stock parcial: ' . self::proporcion(array_sum(array_column($grupo,'StockParcial')), array_sum(array_column($grupo,'Revisado')));
            }
            if (in_array($metrica, ['general','puntualidad'], true)) {
                $total = array_sum($llegadas);
                $lineas[] = 'Dentro de ventana: ' . self::proporcion($llegadas['enVentana'], $total)
                    . ($total ? " · Anticipadas: {$llegadas['anticipada']} · Tardías: {$llegadas['tardia']}" : '');
            }
            if (in_array($metrica, ['general','recepcion'], true)) {
                $lineas[] = 'Recepciones con diferencias: ' . self::proporcion(array_sum(array_column($grupo,'Diferencia')), array_sum(array_column($grupo,'Inspeccion')));
            }
            $lineas[] = 'Referencia: ' . implode(', ', array_slice($referencias, 0, 5)) . ($n > 5 ? ' y ' . ($n-5) . ' más' : '');
            $bloques[] = implode("\n", $lineas);
        }
        $intro = count($grupos) . (count($grupos) === 1 ? ' proveedor' : ' proveedores') . ' · ' . count($filas)
            . (count($filas) === 1 ? ' caso evaluado.' : ' casos evaluados.');
        if (in_array($metrica, ['stock', 'recepcion'], true)) {
            $titulo = $metrica === 'stock' ? 'Stock parcial' : 'Recepciones con diferencias';
            $intro = $titulo . ': ' . self::proporcion(count($destacados), $totalDatos)
                . ($destacados ? "\n" . implode(', ', $destacados) : '') . "\n\n" . $intro;
        }
        if ($escasos) {
            $intro .= ' Un solo pedido no permite establecer una tendencia.';
        }
        return $intro . "\nLa llegada y la recepción no determinan por sí solas la responsabilidad del proveedor.\n\n" . implode("\n\n", $bloques);
    }
}
