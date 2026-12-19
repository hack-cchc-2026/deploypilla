<?php
/**
 * ObraSync - Error de negocio del módulo Pedidos.
 * El mensaje es seguro para mostrarse al usuario (nunca incluye datos internos ni secretos).
 */

namespace App\Services;

class PedidosException extends \RuntimeException
{
    private int $http;
    /** @var array<string, string> detalle por campo */
    private array $errores;

    public function __construct(string $mensaje, int $http = 422, array $errores = [])
    {
        parent::__construct($mensaje);
        $this->http    = $http;
        $this->errores = $errores;
    }

    public function codigoHttp(): int
    {
        return $this->http;
    }

    public function errores(): array
    {
        return $this->errores;
    }
}
