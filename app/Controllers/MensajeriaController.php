<?php
/**
 * ObraSync - Controlador del módulo Mensajería (correo y Telegram)
 *
 * Endpoints (todos protegidos por Auth → Module → RBAC sobre `/mensajeria`):
 * - GET    /api/mensajeria/estado                    → Canales habilitados y último ciclo
 * - GET    /api/mensajeria/contactos                 → Listar contactos
 * - POST   /api/mensajeria/contactos                 → Crear contacto
 * - PUT    /api/mensajeria/contactos                 → Editar contacto
 * - DELETE /api/mensajeria/contactos                 → Baja lógica de contacto
 * - POST   /api/mensajeria/contactos/vinculo-telegram → Generar código de vínculo
 * - GET    /api/mensajeria/conversaciones            → Bandeja (filtros canal/estado)
 * - GET    /api/mensajeria/mensajes?conversacion=ID  → Hilo de una conversación
 * - POST   /api/mensajeria/mensajes                  → Encolar un mensaje saliente
 */

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Logger;
use App\Models\MensajeriaModel;
use App\Services\MensajeriaException;
use App\Services\MensajeriaService;

class MensajeriaController extends BaseController
{
    private MensajeriaModel $model;
    private MensajeriaService $service;

    public function __construct(\App\Core\Request $request, \App\Core\Response $response)
    {
        parent::__construct($request, $response);
        $this->model   = new MensajeriaModel();
        $this->service = new MensajeriaService($this->model);
    }

    // ========================================================
    // ESTADO
    // ========================================================

    public function estado(): void
    {
        $canales = $this->service->canalesHabilitados();
        $sync = [];
        foreach (['EMAIL', 'TELEGRAM', 'AGENTE'] as $canal) {
            $e = $this->model->estadoSync($canal);
            $sync[$canal] = [
                'ultimoCiclo' => $e['UltimoCicloEn'] ?? null,
                'error'       => $e['UltimoError'] ?? null,
            ];
        }
        $this->response->success(['canales' => $canales, 'sincronizacion' => $sync]);
    }

    // ========================================================
    // CONTACTOS
    // ========================================================

    public function contactos(): void
    {
        $filas = array_map(fn(array $c) => [
            'id'             => (int) $c['IdContacto'],
            'nombre'         => $c['Nombre'],
            'organizacion'   => $c['Organizacion'],
            'email'          => $c['Email'],
            'telegram'       => $c['TelegramChatId'] !== null,
            'codigoVigente'  => (bool) $c['CodigoVigente'],
            'idUsuario'      => $c['IdUsuario'],
            'usuarioEmail'   => $c['UsuarioEmail'],
        ], $this->model->listarContactos());

        $this->response->success(['contactos' => $filas]);
    }

    public function crearContacto(): void
    {
        $d = $this->validarContacto();
        if ($d === null) return;

        if ($d['email'] !== null && $this->model->emailEnUso($d['email'])) {
            $this->response->error('Ya existe un contacto con ese correo.', 409);
            return;
        }
        if (!$this->validarUsuarioPortal($d, null)) return;

        try {
            $id = $this->model->crearContacto($d, $this->etiquetaUsuario());
            Audit::log('CONTACTO_CREADO', 'Contacto', (string) $id, ['nombre' => $d['nombre']]);
            $this->response->success(['id' => $id], 'Contacto creado correctamente.', 201);
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al crear el contacto.');
        }
    }

    public function actualizarContacto(): void
    {
        $id = $this->idEntero($this->request->getBody('id'));
        if ($id === null) {
            $this->response->error('ID de contacto inválido.', 422);
            return;
        }
        if (!$this->model->contacto($id)) {
            $this->response->notFound('Contacto no encontrado.');
            return;
        }

        $d = $this->validarContacto();
        if ($d === null) return;

        if ($d['email'] !== null && $this->model->emailEnUso($d['email'], $id)) {
            $this->response->error('Ya existe otro contacto con ese correo.', 409);
            return;
        }
        if (!$this->validarUsuarioPortal($d, $id)) return;

        try {
            $this->model->actualizarContacto($id, $d);
            Audit::log('CONTACTO_EDITADO', 'Contacto', (string) $id, ['nombre' => $d['nombre']]);
            $this->response->success(['id' => $id], 'Contacto actualizado correctamente.');
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al actualizar el contacto.');
        }
    }

    public function bajaContacto(): void
    {
        $id = $this->idEntero($this->request->getBody('id'));
        if ($id === null) {
            $this->response->error('ID de contacto inválido.', 422);
            return;
        }
        if (!$this->model->contacto($id)) {
            $this->response->notFound('Contacto no encontrado.');
            return;
        }

        try {
            $this->model->bajaContacto($id);
            Audit::log('CONTACTO_BAJA', 'Contacto', (string) $id);
            $this->response->success(null, 'Contacto dado de baja.');
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al dar de baja el contacto.');
        }
    }

    public function vinculoTelegram(): void
    {
        if (empty($this->service->canalesHabilitados()['TELEGRAM'])) {
            $this->response->error('El canal Telegram no está configurado en el servidor.', 409);
            return;
        }
        $id = $this->idEntero($this->request->getBody('id'));
        if ($id === null || !$this->model->contacto($id)) {
            $this->response->notFound('Contacto no encontrado.');
            return;
        }

        try {
            $codigo = $this->service->generarCodigoVinculo($id);
            Audit::log('TELEGRAM_CODIGO_GENERADO', 'Contacto', (string) $id);

            $enlace = null;
            try {
                $bot = $this->service->telegram()->obtenerBot();
                if (!empty($bot['username'])) {
                    $enlace = 'https://t.me/' . $bot['username'] . '?start=' . $codigo;
                }
            } catch (\Throwable $e) {
                // Sin enlace: igual se puede vincular escribiendo el comando al bot
                Logger::warning('No se pudo obtener el usuario del bot', ['error' => $e->getMessage()]);
            }

            $this->response->success([
                'codigo'  => $codigo,
                'comando' => '/start ' . $codigo,
                'enlace'  => $enlace,
                'horas'   => (int) $this->service->config()['limites']['codigo_vinculo_horas'],
            ], 'Código generado.');
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al generar el código de vínculo.');
        }
    }

    // ========================================================
    // CONVERSACIONES Y MENSAJES
    // ========================================================

    public function conversaciones(): void
    {
        $canal = strtoupper((string) $this->request->getQuery('canal', ''));
        $canal = in_array($canal, ['EMAIL', 'TELEGRAM', 'WEB'], true) ? $canal : null;
        $estado = strtoupper((string) $this->request->getQuery('estado', ''));
        $estado = in_array($estado, ['ABIERTA', 'CERRADA'], true) ? $estado : null;

        $filas = array_map(fn(array $c) => [
            'id'                  => (int) $c['IdConversacion'],
            'idContacto'          => (int) $c['IdContacto'],
            'canal'               => $c['Canal'],
            'asunto'              => $c['Asunto'],
            'estado'              => $c['Estado'],
            'atencion'            => $c['Atencion'],
            'ultimoMensajeEn'     => $c['UltimoMensajeEn'],
            'contacto'            => $c['ContactoNombre'],
            'organizacion'        => $c['ContactoOrganizacion'],
            'vista'               => $c['Vista'],
            'totalMensajes'       => (int) $c['TotalMensajes'],
        ], $this->model->listarConversaciones($canal, $estado));

        $this->response->success(['conversaciones' => $filas]);
    }

    public function mensajes(): void
    {
        $id = $this->idEntero($this->request->getQuery('conversacion'));
        if ($id === null) {
            $this->response->error("Falta el parámetro 'conversacion'.", 422);
            return;
        }

        $hilo = $this->service->leerHilo($id);
        if ($hilo === null) {
            $this->response->notFound('Conversación no encontrada.');
            return;
        }

        $c = $hilo['conversacion'];
        $adjuntos = (new \App\Models\AdjuntosCorreoModel())->porMensajes(array_column($hilo['mensajes'], 'IdMensaje'));
        $this->response->success([
            'conversacion' => [
                'id'         => (int) $c['IdConversacion'],
                'idContacto' => (int) $c['IdContacto'],
                'canal'      => $c['Canal'],
                'asunto'     => $c['Asunto'],
                'estado'     => $c['Estado'],
                'atencion'   => $c['Atencion'],
                'contacto'   => $c['ContactoNombre'],
            ],
            'mensajes' => array_map(fn(array $m) => [
                'id'        => (int) $m['IdMensaje'],
                'direccion' => $m['Direccion'],
                'remitente' => $m['RemitenteTipo'],
                'usuario'   => $m['UsuarioNombre'],
                'cuerpo'    => $m['Cuerpo'],
                'estado'    => $m['Estado'],
                'error'     => $m['UltimoError'],
                'intentos'  => (int) $m['Intentos'],
                'fecha'     => $m['EnviadoRecibidoEn'] ?? $m['FechaCreacion'],
                'adjuntos'  => array_map(fn(array $a) => [
                    'id'     => (int) $a['IdAdjuntoCorreo'],
                    'nombre' => $a['NombreArchivo'],
                    'tipo'   => $a['ContentType'],
                ], $adjuntos[(int) $m['IdMensaje']] ?? []),
            ], $hilo['mensajes']),
        ]);
    }

    public function enviar(): void
    {
        $data = $this->validateRequired(['idContacto', 'canal', 'cuerpo']);
        if ($data === null) return;

        $idContacto = $this->idEntero($data['idContacto']);
        if ($idContacto === null) {
            $this->response->error('Contacto inválido.', 422);
            return;
        }
        $idConv = isset($data['idConversacion']) && $data['idConversacion'] !== ''
            ? $this->idEntero($data['idConversacion']) : null;
        if (isset($data['idConversacion']) && $data['idConversacion'] !== '' && $idConv === null) {
            $this->response->error('Conversación inválida.', 422);
            return;
        }

        try {
            $r = $this->service->enviar(
                $idContacto,
                (string) $data['canal'],
                (string) $data['cuerpo'],
                isset($data['asunto']) ? (string) $data['asunto'] : null,
                $idConv,
                'USUARIO',
                $this->getUserId(),
                $this->etiquetaUsuario()
            );
            $this->response->success($r, 'Mensaje en cola de envío.', 202);
        } catch (MensajeriaException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp());
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al encolar el mensaje.');
        }
    }

    // ========================================================
    // CONSULTAS DE SEGUIMIENTO
    // ========================================================

    /** GET /api/mensajeria/consultas?contacto=ID → catálogo de preguntas y consultas del contacto */
    public function consultas(): void
    {
        $catalogo = $this->service->catalogoPreguntas();
        $lista = [];
        $idContacto = $this->idEntero($this->request->getQuery('contacto'));
        if ($idContacto !== null) {
            foreach ($this->model->consultasDeContacto($idContacto) as $c) {
                $estado = $c['Estado'] === 'PENDIENTE' && (int) $c['Vencida'] === 1 ? 'VENCIDA' : $c['Estado'];
                $lista[] = [
                    'id'         => (int) $c['IdConsulta'],
                    'referencia' => $c['Referencia'],
                    'estado'     => $estado,
                    'preguntas'  => array_values(array_filter((array) json_decode((string) $c['Preguntas'], true), fn($x) => isset($catalogo[$x]))),
                    'respuestas' => json_decode((string) ($c['Respuestas'] ?? 'null'), true),
                    'comentario' => $c['Comentario'],
                    'fecha'      => $c['FechaCreacion'],
                    'respondidaEn' => $c['RespondidaEn'],
                ];
            }
        }
        $this->response->success(['catalogo' => $catalogo, 'consultas' => $lista]);
    }

    /** POST /api/mensajeria/consultas {idContacto, referencia, preguntas[], nota?} */
    public function crearConsulta(): void
    {
        $data = $this->validateRequired(['idContacto', 'referencia', 'preguntas']);
        if ($data === null) return;
        $idContacto = $this->idEntero($data['idContacto']);
        if ($idContacto === null || !is_array($data['preguntas'])) {
            $this->response->error('Datos inválidos.', 422);
            return;
        }
        try {
            $r = $this->service->crearConsultaSeguimiento(
                $idContacto,
                (string) $data['referencia'],
                $data['preguntas'],
                isset($data['nota']) ? (string) $data['nota'] : null,
                $this->getUserId(),
                $this->etiquetaUsuario()
            );
            $this->response->success($r, 'Consulta en cola de envío.', 202);
        } catch (MensajeriaException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp());
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al crear la consulta.');
        }
    }

    // ========================================================
    // CHAT WEB: TRASPASO Y USUARIOS DEL PORTAL
    // ========================================================

    /** PUT /api/mensajeria/conversaciones  {id, atencion: AGENTE|PERSONA} */
    public function cambiarAtencion(): void
    {
        $id = $this->idEntero($this->request->getBody('id'));
        $atencion = strtoupper((string) $this->request->getBody('atencion', ''));
        if ($id === null || !in_array($atencion, ['AGENTE', 'PERSONA'], true)) {
            $this->response->error('Datos inválidos.', 422);
            return;
        }
        try {
            $this->service->cambiarAtencion($id, $atencion, $this->getUserId());
            $this->response->success(['id' => $id, 'atencion' => $atencion], 'Atención actualizada.');
        } catch (MensajeriaException $e) {
            $this->response->error($e->getMessage(), $e->codigoHttp());
        } catch (\Throwable $e) {
            Logger::exception($e, ['origen' => __METHOD__]);
            $this->response->internalError('Error al cambiar la atención.');
        }
    }

    /** GET /api/mensajeria/usuarios-portal?contacto=ID  Usuarios Proveedor aún sin contacto. */
    public function usuariosPortal(): void
    {
        $contacto = $this->idEntero($this->request->getQuery('contacto'));
        $filas = array_map(fn(array $u) => [
            'id'     => $u['IdUsuario'],
            'email'  => $u['Email'],
            'nombre' => trim((string) $u['Nombre']),
        ], $this->model->usuariosPortalDisponibles($contacto));
        $this->response->success(['usuarios' => $filas]);
    }

    // ========================================================
    // UTILIDADES
    // ========================================================

    /** El usuario indicado debe existir con rol Proveedor y no estar ya vinculado a otro contacto. */
    private function validarUsuarioPortal(array $d, ?int $idContacto): bool
    {
        if (empty($d['idUsuario'])) {
            return true;
        }
        if (!$this->isValidUuid($d['idUsuario']) || !$this->model->usuarioEsProveedor($d['idUsuario'])) {
            $this->response->error('El usuario indicado no existe o no tiene el rol Proveedor.', 422);
            return false;
        }
        if ($this->model->usuarioYaVinculado($d['idUsuario'], $idContacto)) {
            $this->response->error('Ese usuario ya está vinculado a otro contacto.', 409);
            return false;
        }
        return true;
    }

    /** Valida y normaliza los datos de un contacto del body. */
    private function validarContacto(): ?array
    {
        $body = $this->validateRequired(['nombre']);
        if ($body === null) return null;

        $nombre = trim((string) $body['nombre']);
        $org    = trim((string) ($body['organizacion'] ?? ''));
        $email  = strtolower(trim((string) ($body['email'] ?? '')));

        if (mb_strlen($nombre) > 150 || mb_strlen($org) > 150) {
            $this->response->error('Nombre u organización demasiado largos (máx. 150).', 422);
            return null;
        }
        if ($email !== '' && (mb_strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $this->response->error('Formato de correo inválido.', 422);
            return null;
        }

        $datos = [
            'nombre'       => $nombre,
            'organizacion' => $org !== '' ? $org : null,
            'email'        => $email !== '' ? $email : null,
        ];
        // Solo si viene la clave: así editar nombre o correo no desvincula la cuenta del portal
        if (array_key_exists('idUsuario', $body)) {
            $u = is_string($body['idUsuario']) ? trim($body['idUsuario']) : '';
            $datos['idUsuario'] = $u !== '' ? $u : null;
        }
        return $datos;
    }

    private function idEntero(mixed $v): ?int
    {
        if (is_int($v)) {
            return $v > 0 ? $v : null;
        }
        if (is_string($v) && ctype_digit($v) && (int) $v > 0) {
            return (int) $v;
        }
        return null;
    }

    private function etiquetaUsuario(): string
    {
        return (string) ($this->getUserId() ?? 'SYSTEM');
    }
}
