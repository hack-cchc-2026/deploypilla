<?php
/**
 * ObraSync - Proceso en segundo plano del módulo Mensajería
 *
 * En cada ciclo:
 *   1. Envía los mensajes en cola (correo por SMTP, Telegram por su API).
 *   2. Cada N segundos lee correos nuevos por IMAP.
 *   3. Consulta Telegram (long polling) y guarda lo recibido.
 *   4. Responde el chat web con el agente de IA (Ollama u OpenRouter).
 *   5. Cada minuto evalúa las alertas de pedidos (atraso, ETA, inactividad) y avisa a los proveedores.
 *      Las alertas son reglas deterministas: funcionan aunque el agente de IA esté apagado.
 *
 * Uso:
 *   php scripts/mensajeria_worker.php          # bucle continuo (servicio `mensajeria_worker`)
 *   php scripts/mensajeria_worker.php --once   # un solo ciclo, sin esperar (pruebas)
 *
 * Solo debe correr UNA instancia (Telegram rechaza dos consultas simultáneas).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use App\Core\Logger;
use App\Services\MensajeriaService;
use App\Services\PedidosService;
use App\Services\RecordatoriosService;

$_SESSION = []; // Audit::log lee la sesión; en CLI no hay usuario autenticado

set_error_handler(function (int $severity, string $message, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    Logger::error($message, ['type' => 'php_error', 'file' => $file, 'line' => $line]);
    return false;
});

$unaVez = in_array('--once', $argv ?? [], true);

function salida(string $texto): void
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $texto . PHP_EOL);
}

$svc      = new MensajeriaService();
$cfg      = $svc->config();
$canales  = $svc->canalesHabilitados();
$intervaloImap = max(10, (int) $cfg['cola']['imap_intervalo_seg']);
$ultimoImap    = 0;
$fallosDb      = 0;
$pedidos       = new PedidosService();
$intervaloAlertas = max(30, (int) $pedidos->config()['alertas_intervalo_seg']);
$ultimoAlertas = 0;

salida('Worker de mensajería iniciado. Correo: ' . ($canales['EMAIL'] ? 'habilitado' : 'DESHABILITADO')
    . ' · Telegram: ' . ($canales['TELEGRAM'] ? 'habilitado' : 'DESHABILITADO')
    . ' · Agente: ' . ($canales['AGENTE'] ? 'habilitado' : 'DESHABILITADO'));
if (!$canales['EMAIL'] && !$canales['TELEGRAM'] && !$canales['AGENTE']) {
    salida('Canales sin configurar (MAIL_*, TELEGRAM_BOT_TOKEN, LLM_* o GEMINI_API_KEY / ANTHROPIC_API_KEY). Solo se evalúan las alertas de pedidos.');
}

do {
    try {
        $r = $svc->procesarCola();
        if ($r['enviados'] || $r['fallidos']) {
            salida("Cola: {$r['enviados']} enviados, {$r['fallidos']} fallidos");
        }
        $fallosDb = 0;
    } catch (\PDOException $e) {
        $fallosDb++;
        Logger::exception($e, ['origen' => 'worker.cola']);
        salida('Error de base de datos al procesar la cola.');
    } catch (\Throwable $e) {
        Logger::exception($e, ['origen' => 'worker.cola']);
        salida('Error al procesar la cola: ' . $e->getMessage());
    }

    if ($canales['AGENTE']) {
        try {
            $n = $svc->procesarAgente();
            if ($n > 0) {
                salida("Agente: {$n} respuesta(s) en el chat web");
            }
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => 'worker.agente']);
            salida('Error en el agente: ' . ($e instanceof \RuntimeException ? $e->getMessage() : 'error interno'));
        }
    }

    if (time() - $ultimoAlertas >= $intervaloAlertas || $unaVez) {
        try {
            $n = $pedidos->procesarAlertas();
            if ($n > 0) {
                salida("Pedidos: {$n} alerta(s) nueva(s)");
            }
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => 'worker.pedidos']);
            salida('Error al evaluar alertas de pedidos: ' . ($e instanceof \RuntimeException ? $e->getMessage() : 'error interno'));
        }
        $ultimoAlertas = time();
    }

    if ($canales['EMAIL'] && (time() - $ultimoImap >= $intervaloImap || $unaVez)) {
        try {
            $n = $svc->sincronizarCorreo();
            if ($n > 0) {
                salida("Correo: {$n} mensaje(s) recibido(s)");
            }
            // No insistir si no se pudo revisar el buzón de respuestas.
            try {
                $recordatorios = (new RecordatoriosService($pedidos))->programar();
                if ($recordatorios) {
                    salida("Recordatorios en cola: {$recordatorios}");
                }
                $svc->procesarCola(soloRecordatorios: true);
            } catch (\Throwable $e) {
                Logger::exception($e, ['origen' => 'worker.recordatorios']);
                salida('Error al procesar recordatorios.');
            }
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => 'worker.imap']);
            salida('Error en correo: ' . ($e instanceof \RuntimeException ? $e->getMessage() : 'error interno'));
        }
        $ultimoImap = time();
    }

    if ($canales['TELEGRAM']) {
        try {
            $n = $svc->sincronizarTelegram($unaVez ? 0 : null);
            if ($n > 0) {
                salida("Telegram: {$n} mensaje(s) recibido(s)");
            }
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => 'worker.telegram']);
            salida('Error en Telegram: ' . ($e instanceof \RuntimeException ? $e->getMessage() : 'error interno'));
            if (!$unaVez) {
                sleep(5);
            }
        }
    } elseif (!$unaVez) {
        sleep(3);
    }

    // Con la conexión a la BD caída varias veces seguidas, salir: Docker reinicia el servicio.
    if ($fallosDb >= 5) {
        salida('Demasiados errores de base de datos seguidos. Reiniciando el proceso.');
        exit(1);
    }
} while (!$unaVez);
