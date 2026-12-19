<?php
namespace App\Models;

final class PedidosModel
{
    public function piloto(): array
    {
        $json = file_get_contents(__DIR__ . '/../../config/pedidos.demo.json');
        return ['empresa' => 'PILLA', 'demo' => true,
            'pedidos' => json_decode($json, true, 512, JSON_THROW_ON_ERROR)];
    }
}
