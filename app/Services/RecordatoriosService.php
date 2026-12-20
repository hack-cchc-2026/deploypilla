<?php
namespace App\Services;

use App\Core\Audit;
use App\Core\Logger;
use App\Models\ConfiguracionAgenteModel;
use App\Models\RecordatoriosModel;

class RecordatoriosService
{
    private RecordatoriosModel $cola;
    private ConfiguracionAgenteModel $config;
    private EnlacesService $enlaces;

    public function __construct(private PedidosService $pedidos = new PedidosService())
    {
        $this->cola = new RecordatoriosModel();
        $this->config = new ConfiguracionAgenteModel();
        $this->enlaces = new EnlacesService($pedidos);
    }

    public function programar(): int
    {
        $cfg = $this->config->obtener();
        if (!$cfg['habilitado']) {
            return 0;
        }
        $model = $this->pedidos->model();
        $total = 0;
        foreach ($model->etapasAgente() as $etapa) {
            $evento = (int) $etapa['IdPedidoEvento'];
            if (strtotime($etapa['InicioPlazo']) + $cfg['intervalo'] * 60 > time()) {
                continue;
            }
            try {
                $total += $model->db()->transaction(function () use ($model, $etapa, $evento) {
                    // Serializar la decisión por OC, nunca mantener el bloqueo durante SMTP.
                    $p = $model->pedido((int) $etapa['IdOrdenCompra'], true);
                    $actual = $model->etapasAgente($evento)[0] ?? null;
                    if (!$actual || !$p) {
                        return 0;
                    }
                    $plan = $this->plan($actual, $p);
                    if (!$plan) {
                        return 0;
                    }
                    $id = $this->cola->encolar($evento, $plan['numero'], $plan['destino'], $this->texto($p));
                    Audit::log('AGENTE_RECORDATORIO', 'PedidoEvento', (string) $evento,
                        ['mensaje'=>$id, 'numero'=>$plan['numero'], 'rol'=>$plan['destino']['rol']], 'sistema');
                    return 1;
                });
            } catch (\Throwable $e) {
                Logger::warning('No se pudo programar el recordatorio', ['evento'=>$evento, 'tipo'=>get_class($e)]);
            }
        }
        return $total;
    }

    private function plan(array $etapa, array $p, ?array $actual = null): ?array
    {
        $cfg = $this->config->obtener();
        if (!$cfg['habilitado'] || $p['EstadoActual'] !== $etapa['EstadoNuevo']) {
            return null;
        }
        $evento = (int) $etapa['IdPedidoEvento'];
        $destino = $this->enlaces->responsableRecordatorio($p);
        if (!$destino) {
            if (!$this->cola->omisionRegistrada($evento)) {
                Audit::log('AGENTE_SIN_DESTINO', 'PedidoEvento', (string) $evento,
                    ['pedido'=>$p['IdOrdenCompra'], 'etapa'=>$p['EstadoActual']], 'sistema');
            }
            return null;
        }
        $numero = 1;
        $ultimo = strtotime($etapa['InicioPlazo']);
        $referencia = null;
        foreach ($this->cola->historial($evento) as $m) {
            if ((int) $m['IdMensaje'] === (int) ($actual['IdMensaje'] ?? 0)) {
                continue;
            }
            if ($m['Estado'] !== 'ENVIADO') {
                // Pendiente o fallido: el reintento técnico pertenece a la cola.
                return null;
            }
            $ultimo = max($ultimo, strtotime($m['EnviadoRecibidoEn']));
            if ($m['NumeroRecordatorio'] !== null) {
                $numero++;
            }
            if ($m['DestinatarioAgente'] === $destino['clave'] && strcasecmp($m['CorreoAgente'], $destino['correo']) === 0) {
                if ($m['RespondidoEn']) {
                    return null;
                }
                $referencia = $m['IdExterno'];
            }
        }
        if ($numero > $cfg['maximo'] || $ultimo + $cfg['intervalo'] * 60 > time()) {
            return null;
        }
        if ($actual && ((int) $actual['NumeroRecordatorio'] !== $numero
            || $actual['DestinatarioAgente'] !== $destino['clave']
            || strcasecmp($actual['CorreoAgente'], $destino['correo']) !== 0)) {
            return null;
        }
        return compact('destino', 'numero', 'referencia');
    }

    private function texto(array $p): string
    {
        $paso = match ($p['EstadoActual']) {
            'APROBADA' => 'Inicie la revisión de stock.',
            'EN_REVISION_ORIGEN' => 'Confirme las cantidades disponibles.',
            'REVISION_CON_DIFERENCIAS' => 'Confirme la preparación con el stock disponible.',
            'EN_PREPARACION' => 'Confirme el empacado cuando esté listo.',
            'EMPACADO' => 'Indique si el pedido está listo para retiro.',
            'LISTO_PARA_RETIRO' => 'Registre la entrega al transportista.',
            'ENTREGADO_A_TRANSPORTISTA' => 'Al salir, inicie el despacho e indique la hora estimada de llegada.',
            'EN_RUTA' => 'Confirme la llegada solo si el despacho ya está en obra.',
            'ENTREGADO_EN_DESTINO' => 'Inicie la inspección de los materiales.',
            'EN_INSPECCION_RECEPCION' => 'Registre el resultado de la inspección.',
            'RECEPCION_CONFORME' => 'Confirme el ingreso a bodega.',
        };
        return "Pedido: {$p['NumeroOC']}\nObra: {$p['ObraNombre']}\nEstado: "
            . PedidosService::etiquetaEstado($p['EstadoActual']) . "\n\n{$paso}\n"
            . 'Si hay un inconveniente, responda a este correo. No reenvíe el enlace personal.';
    }

    public function enviar(array $msg, SmtpClient $smtp): ?string
    {
        $model = $this->pedidos->model();
        $etapa = $model->etapasAgente((int) $msg['IdEventoAgente'])[0] ?? null;
        $p = $etapa ? $model->pedido((int) $etapa['IdOrdenCompra']) : null;
        $plan = $p ? $this->plan($etapa, $p, $msg) : null;
        if (!$plan) {
            $this->cola->cancelar((int) $msg['IdMensaje']);
            Audit::log('AGENTE_AVISO_CANCELADO', 'Mensaje', (string) $msg['IdMensaje'], [], 'sistema');
            return null;
        }
        $destino = $plan['destino'];
        $url = $this->enlaces->enlaceRecordatorio($p, $destino);
        $boton = match ($destino['rol']) {
            'despacho'=>'Iniciar despacho', 'recepcion'=>'Gestionar recepción', 'proveedor'=>'Gestionar pedido',
        };
        $asunto = "ObraSync | Recordatorio {$plan['numero']} · {$p['NumeroOC']}";
        $texto = $this->texto($p);
        $esc = static fn(string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<html lang="es"><body style="font:16px/1.5 sans-serif;color:#132f47"><h2>ObraSync</h2><p>'
            . nl2br($esc($texto)) . '</p><a style="display:inline-block;padding:12px 20px;background:#1456bc;'
            . 'color:white;border-radius:8px" href="' . $esc($url) . '">' . $boton . '</a></body></html>';
        return $smtp->enviar($destino['correo'], $asunto, $texto . "\n\n{$boton}: {$url}",
            $plan['referencia'], $plan['referencia'], $html);
    }
}
