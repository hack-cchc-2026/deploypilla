<?php
/**
 * ObraSync - Error de negocio del módulo de mensajería.
 * Su mensaje es seguro para mostrar al usuario (sin datos sensibles).
 */

namespace App\Services;

class MensajeriaException extends \RuntimeException
{
    public function __construct(string $mensaje, private int $codigoHttp = 422, private bool $permanente = false)
    {
        parent::__construct($mensaje);
    }

    public function codigoHttp(): int
    {
        return $this->codigoHttp;
    }

    /** Un error permanente no se reintenta (p. ej. contacto sin dirección). */
    public function esPermanente(): bool
    {
        return $this->permanente;
    }
}
