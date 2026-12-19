<?php
namespace App\Services;

final class AgentePedidos
{
    public function consultar(string $pregunta, array $pedidos): array
    {
        $ia = new OllamaPedidos();
        $accion = $ia->elegir($pregunta, ['atrasos','faltantes','proveedores','consulta']);
        $meta = ['modelo'=>getenv('OLLAMA_MODEL') ?: 'qwen3:1.7b', 'herramienta'=>$accion];

        // El modelo no puede ampliar la selección autorizada por el controlador.
        if (preg_match_all('/\bOC[- ]?(\d+)\b/i', $pregunta, $matches)) {
            $ids = array_map(fn($id) => 'OC-' . $id, $matches[1]);
            if (array_diff($ids, array_column($pedidos, 'orden'))) {
                return $meta + ['respuesta'=>'Alguna orden solicitada no está en la selección visible.'];
            }
            $pedidos = array_filter($pedidos, fn($p) => in_array($p['orden'], $ids, true));
        }
        $texto = mb_strtolower($pregunta);
        $socios = array_filter(array_unique(array_column($pedidos, 'proveedor')),
            fn($nombre) => str_contains($texto, mb_strtolower($nombre)));
        if ($socios) {
            $pedidos = array_filter($pedidos, fn($p) => in_array($p['proveedor'], $socios, true));
        }

        if ($accion === 'consulta') return $meta + $ia->consultar($pregunta, $pedidos);
        $lineas = [];
        $grupos = [];
        foreach ($pedidos as $p) {
            $titulo = $p['orden'] . ' · ' . $p['proveedor'];
            $pendiente = round($p['cantidad'] - $p['despachado'], 3);
            if ($accion === 'atrasos' && $p['estado'] === 'Atrasado') {
                $lineas[] = "$titulo · {$p['material']} · Obra {$p['obra']} · Atrasado";
            } elseif ($accion === 'faltantes' && ($pendiente > 0 || isset($ids))) {
                $lineas[] = "$titulo · {$p['material']} · $pendiente {$p['unidad']} por despachar";
            } elseif ($accion === 'proveedores') {
                $grupos[$p['proveedor']][] = $p['orden'] . ' (' . $p['estado'] . ')';
            }
        }
        foreach ($grupos as $nombre => $ordenes) {
            $lineas[] = $nombre . ' · ' . implode(', ', $ordenes);
        }
        $vacio = $accion === 'atrasos' ? 'No hay atrasos registrados.' : 'No quedan cantidades por despachar.';
        return $meta + ['respuesta'=>$lineas ? implode("\n", $lineas) : $vacio];
    }
}
