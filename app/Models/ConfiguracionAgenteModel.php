<?php
namespace App\Models;

use App\Core\Audit;
use App\Core\Database;

class ConfiguracionAgenteModel
{
    public function obtener(): array
    {
        $r = Database::getInstance()->fetchOne(
            'SELECT Habilitado, IntervaloMinutos, MaximoReenvios, PrimeraActivacion
             FROM sis.ConfiguracionesAgente WHERE Activo=1'
        );
        if (!$r) {
            throw new \RuntimeException('No hay configuración del agente.');
        }
        return [
            'habilitado' => (bool) $r['Habilitado'],
            'intervalo' => (int) $r['IntervaloMinutos'],
            'maximo' => (int) $r['MaximoReenvios'],
            'desde' => $r['PrimeraActivacion'],
        ];
    }

    public function guardar(array $d, string $usuario): array
    {
        if (!is_bool($d['habilitado'] ?? null) || !is_int($d['intervalo'] ?? null)
            || !is_int($d['maximo'] ?? null) || $d['intervalo'] < 5 || $d['intervalo'] > 10080
            || $d['maximo'] < 1 || $d['maximo'] > 10) {
            throw new \InvalidArgumentException('Indique de 5 a 10080 minutos y de 1 a 10 recordatorios por etapa.');
        }
        $db = Database::getInstance();
        return $db->transaction(function () use ($db, $d, $usuario) {
            $db->query('UPDATE sis.ConfiguracionesAgente SET Habilitado=:h, IntervaloMinutos=:i, MaximoReenvios=:m,
                PrimeraActivacion=CASE WHEN PrimeraActivacion IS NULL AND :activar=1 THEN SYSDATETIMEOFFSET() ELSE PrimeraActivacion END,
                FechaActualizacion=SYSDATETIMEOFFSET() WHERE Activo=1',
                [':h'=>(int) $d['habilitado'], ':activar'=>(int) $d['habilitado'], ':i'=>$d['intervalo'], ':m'=>$d['maximo']]);
            $actual = $this->obtener();
            Audit::log('AGENTE_CONFIGURADO', 'ConfiguracionAgente', 'global', $actual, null, $usuario);
            return $actual;
        });
    }
}
