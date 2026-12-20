<?php
/**
 * ObraSync - Modelo del módulo Pedidos (schema prc)
 *
 * Órdenes de compra, líneas, registro de eventos (solo inserción), transiciones permitidas
 * y alertas. Todo con prepared statements; nunca se concatenan datos de usuario en el SQL.
 *
 * Nota sobre parámetros: el driver sqlsrv no permite repetir un mismo parámetro con nombre
 * en una consulta, por eso cada marcador es único dentro de su sentencia.
 */

namespace App\Models;

use App\Core\Database;

class PedidosModel
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function db(): Database
    {
        return $this->db;
    }

    // ========================================================
    // CATÁLOGOS
    // ========================================================

    public function obras(): array
    {
        return $this->db->fetchAll(
            'SELECT IdObra, Nombre, Direccion, ResponsableRecepcion FROM prc.Obras WHERE Activo = 1 ORDER BY Nombre'
        );
    }

    public function obra(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdObra, Nombre, Direccion FROM prc.Obras WHERE IdObra = :id AND Activo = 1',
            [':id' => $id]
        );
    }

    public function obraPorNombre(string $nombre): bool
    {
        return $this->db->exists('prc.Obras', 'Nombre = :n AND Activo = 1', [':n' => $nombre]);
    }

    public function crearObra(string $nombre, ?string $direccion, string $usuario): int
    {
        return (int) $this->db->insert('prc.Obras', [
            'Nombre'          => $nombre,
            'Direccion'       => $direccion,
            'UsuarioCreacion' => $usuario,
        ]);
    }

    /** Proveedores = contactos activos. Con cuenta del portal (IdUsuario) reciben chat y enlaces; sin cuenta, los atiende el personal. */
    public function proveedores(): array
    {
        return $this->db->fetchAll(
            'SELECT IdContacto, Nombre, Organizacion, IdUsuario, Rubro, CondicionPagoDias, PlazoEntregaDias FROM prc.Contactos
             WHERE Activo = 1 ORDER BY Organizacion, Nombre'
        );
    }

    public function proveedor(int $idContacto): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdContacto, Nombre, Organizacion, Email, IdUsuario FROM prc.Contactos
             WHERE IdContacto = :id AND Activo = 1',
            [':id' => $idContacto]
        );
    }

    public function contactoDeUsuario(string $idUsuario): ?array
    {
        return $this->db->fetchOne(
            'SELECT IdContacto, Nombre, Organizacion FROM prc.Contactos WHERE IdUsuario = :u AND Activo = 1',
            [':u' => $idUsuario]
        );
    }

    /** @return array<int, array{IdUsuario:string, Email:string, Nombre:string}> */
    public function repartidores(): array
    {
        return $this->db->fetchAll(
            "SELECT u.IdUsuario, u.Email, LTRIM(RTRIM(CONCAT(up.Nombres, N' ', up.Apellidos))) AS Nombre
             FROM sis.Usuarios u
             JOIN sis.UsuariosRoles ur ON ur.IdUsuario = u.IdUsuario AND ur.Activo = 1
             JOIN sis.Roles r ON r.IdRol = ur.IdRol AND r.Nombre = N'Repartidor' AND r.Activo = 1
             LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = u.IdUsuario
             WHERE u.Activo = 1
             ORDER BY u.Email"
        );
    }

    public function usuarioEsRepartidor(string $idUsuario): bool
    {
        return (bool) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM sis.UsuariosRoles ur
             JOIN sis.Roles r ON r.IdRol = ur.IdRol
             JOIN sis.Usuarios u ON u.IdUsuario = ur.IdUsuario
             WHERE ur.IdUsuario = :u AND r.Nombre = N'Repartidor' AND ur.Activo = 1 AND r.Activo = 1 AND u.Activo = 1",
            [':u' => $idUsuario]
        );
    }

    /** Nombres de los roles activos del usuario. @return string[] */
    public function rolesDeUsuario(string $idUsuario): array
    {
        $filas = $this->db->fetchAll(
            'SELECT r.Nombre FROM sis.UsuariosRoles ur
             JOIN sis.Roles r ON r.IdRol = ur.IdRol
             WHERE ur.IdUsuario = :u AND ur.Activo = 1 AND r.Activo = 1',
            [':u' => $idUsuario]
        );
        return array_column($filas, 'Nombre');
    }

    public function nombreUsuario(string $idUsuario): ?string
    {
        $f = $this->db->fetchOne(
            "SELECT COALESCE(NULLIF(LTRIM(RTRIM(CONCAT(up.Nombres, N' ', up.Apellidos))), N''), u.Email) AS Nombre
             FROM sis.Usuarios u LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = u.IdUsuario
             WHERE u.IdUsuario = :u",
            [':u' => $idUsuario]
        );
        return $f['Nombre'] ?? null;
    }

    // ========================================================
    // TRANSICIONES (máquina de estados en datos)
    // ========================================================

    public function transiciones(): array
    {
        return $this->db->fetchAll(
            'SELECT EstadoOrigen, EstadoDestino, Rol, Etiqueta, RequiereEta, RequiereObservacion,
                    RequiereEvidencia, ItemsRequeridos
             FROM prc.PedidosTransiciones WHERE Activo = 1 ORDER BY IdPedidoTransicion'
        );
    }

    // ========================================================
    // ÓRDENES DE COMPRA
    // ========================================================

    /**
     * Cláusula de visibilidad por fila. $alcance = ['todos'=>bool, 'idContacto'=>?int, 'idUsuario'=>?string].
     * Agrega los parámetros necesarios a $params (nombres únicos: :sc_c y :sc_u).
     */
    private function clausulaAlcance(array $alcance, array &$params, string $alias = 'oc'): string
    {
        if (!empty($alcance['todos'])) {
            return '1 = 1';
        }
        $partes = [];
        if (!empty($alcance['idContacto'])) {
            $partes[] = "{$alias}.IdProveedor = :sc_c";
            $params[':sc_c'] = (int) $alcance['idContacto'];
        }
        if (!empty($alcance['idUsuario'])) {
            $partes[] = "{$alias}.IdRepartidor = :sc_u";
            $params[':sc_u'] = (string) $alcance['idUsuario'];
        }
        return $partes ? '(' . implode(' OR ', $partes) . ')' : '1 = 0';
    }

    private const COLUMNAS_LISTA =
        "oc.IdOrdenCompra, oc.NumeroOC, oc.IdObra, o.Nombre AS ObraNombre, oc.IdProveedor,
         ct.Nombre AS ProveedorNombre, ct.Organizacion AS ProveedorOrganizacion,
         oc.IdEmisor, oc.IdAprobador, oc.IdRepartidor, oc.EstadoActual,
         oc.VentanaDesde, oc.VentanaHasta, oc.ResponsableRecepcion, oc.PlazoPagoDias,
         oc.FechaEstimadaEntrega, oc.FechaIngresoBodega, oc.FechaUltimoEvento, oc.FechaCreacion,
         oc.Observaciones, oc.Transportista, oc.Tipo, oc.IdOrdenCompraPadre, oc.MotivoCierre,
         (SELECT pa.NumeroOC FROM prc.OrdenesCompra pa WHERE pa.IdOrdenCompra = oc.IdOrdenCompraPadre) AS NumeroPadre";

    public function listar(array $alcance, ?string $estado, ?int $idObra, ?int $idProveedor, ?string $texto, int $limite = 300): array
    {
        $limite = max(1, min(500, $limite));
        $params = [];
        $where = $this->clausulaAlcance($alcance, $params);
        if ($estado !== null) {
            $where .= ' AND oc.EstadoActual = :f_estado';
            $params[':f_estado'] = $estado;
        }
        if ($idObra !== null) {
            $where .= ' AND oc.IdObra = :f_obra';
            $params[':f_obra'] = $idObra;
        }
        if ($idProveedor !== null) {
            $where .= ' AND oc.IdProveedor = :f_prov';
            $params[':f_prov'] = $idProveedor;
        }
        if ($texto !== null && $texto !== '') {
            $where .= " AND (oc.NumeroOC LIKE :f_texto ESCAPE '!' OR ct.Nombre LIKE :f_texto2 ESCAPE '!' OR o.Nombre LIKE :f_texto3 ESCAPE '!')";
            $like = '%' . strtr($texto, ['!' => '!!', '%' => '!%', '_' => '!_', '[' => '![']) . '%';
            $params[':f_texto']  = $like;
            $params[':f_texto2'] = $like;
            $params[':f_texto3'] = $like;
        }

        return $this->db->fetchAll(
            'SELECT TOP (' . $limite . ') ' . self::COLUMNAS_LISTA . ",
                    (SELECT COUNT(*) FROM prc.OrdenesCompraDetalle d
                      WHERE d.IdOrdenCompra = oc.IdOrdenCompra AND d.Activo = 1) AS TotalItems
             FROM prc.OrdenesCompra oc
             JOIN prc.Obras o ON o.IdObra = oc.IdObra
             JOIN prc.Contactos ct ON ct.IdContacto = oc.IdProveedor
             WHERE oc.Activo = 1 AND {$where}
             ORDER BY oc.FechaUltimoEvento DESC, oc.IdOrdenCompra DESC",
            $params
        );
    }

    /** @param bool $bloquear toma bloqueo de actualización (usar dentro de una transacción) */
    public function pedido(int $id, bool $bloquear = false): ?array
    {
        $hint = $bloquear ? 'WITH (UPDLOCK, ROWLOCK)' : '';
        return $this->db->fetchOne(
            'SELECT ' . self::COLUMNAS_LISTA . ",
                    ct.IdUsuario AS ProveedorIdUsuario
             FROM prc.OrdenesCompra oc {$hint}
             JOIN prc.Obras o ON o.IdObra = oc.IdObra
             JOIN prc.Contactos ct ON ct.IdContacto = oc.IdProveedor
             WHERE oc.IdOrdenCompra = :id AND oc.Activo = 1",
            [':id' => $id]
        );
    }

    public function numeroEnUso(string $numero, ?int $exceptoId = null): bool
    {
        return $this->db->exists(
            'prc.OrdenesCompra',
            'NumeroOC = :n AND Activo = 1 AND IdOrdenCompra <> :x',
            [':n' => $numero, ':x' => $exceptoId ?? 0]
        );
    }

    /** Siguiente número de orden (secuencia de la BD: sirve también para RESERVAR un número). Salta los que ya se usaron a mano. */
    public function siguienteNumero(): string
    {
        for ($i = 0; $i < 25; $i++) {
            $n = (int) $this->db->fetchColumn('SELECT NEXT VALUE FOR prc.SeqNumeroOC');
            $numero = sprintf('OC-%s-%05d', date('Y'), $n);
            if (!$this->numeroEnUso($numero)) {
                return $numero;
            }
        }
        throw new \RuntimeException('No se pudo asignar un número de orden.');
    }

    public function crear(array $d, string $usuario): int
    {
        return (int) $this->db->insert('prc.OrdenesCompra', [
            'NumeroOC'             => $d['numeroOC'],
            'IdObra'               => $d['idObra'],
            'IdProveedor'          => $d['idProveedor'],
            'IdEmisor'             => $d['idEmisor'],
            'EstadoActual'         => $d['estado'] ?? 'BORRADOR',
            'Tipo'                 => $d['tipo'] ?? 'COMPRA',
            'IdOrdenCompraPadre'   => $d['idPadre'] ?? null,
            'IdAprobador'          => $d['idAprobador'] ?? null,
            'VentanaDesde'         => $d['ventanaDesde'],
            'VentanaHasta'         => $d['ventanaHasta'],
            'ResponsableRecepcion' => $d['responsableRecepcion'],
            'PlazoPagoDias'        => $d['plazoPagoDias'],
            'Observaciones'        => $d['observaciones'],
            'UsuarioCreacion'      => $usuario,
        ]);
    }

    public function actualizarDatos(int $id, array $d): void
    {
        $this->db->update('prc.OrdenesCompra', [
            'IdObra'               => $d['idObra'],
            'IdProveedor'          => $d['idProveedor'],
            'VentanaDesde'         => $d['ventanaDesde'],
            'VentanaHasta'         => $d['ventanaHasta'],
            'ResponsableRecepcion' => $d['responsableRecepcion'],
            'PlazoPagoDias'        => $d['plazoPagoDias'],
            'Observaciones'        => $d['observaciones'],
        ], 'IdOrdenCompra = :id AND Activo = 1', [':id' => $id]);
    }

    /** Aplica el cambio de estado y los campos derivados (ETA, aprobador, repartidor, ingreso). */
    public function aplicarEstado(int $id, string $estado, array $extra = []): void
    {
        $campos = array_merge(['EstadoActual' => $estado, 'FechaUltimoEvento' => date('c')], $extra);
        $this->db->update('prc.OrdenesCompra', $campos, 'IdOrdenCompra = :id AND Activo = 1', [':id' => $id]);
    }

    // ========================================================
    // LÍNEAS
    // ========================================================

    public function items(int $idOrdenCompra): array
    {
        return $this->db->fetchAll(
            'SELECT IdOrdenCompraDetalle, SKU, Descripcion, CantidadSolicitada, CantidadDespachada,
                    CantidadRecibida, EstadoItem
             FROM prc.OrdenesCompraDetalle WHERE IdOrdenCompra = :id AND Activo = 1 ORDER BY IdOrdenCompraDetalle',
            [':id' => $idOrdenCompra]
        );
    }

    /** Reemplaza todas las líneas (solo en borrador o devuelta): composición estricta con la OC. */
    public function reemplazarItems(int $idOrdenCompra, array $items, string $usuario): void
    {
        $this->db->delete('prc.OrdenesCompraDetalle', 'IdOrdenCompra = :id', [':id' => $idOrdenCompra]);
        foreach ($items as $it) {
            $this->db->insert('prc.OrdenesCompraDetalle', [
                'IdOrdenCompra'      => $idOrdenCompra,
                'SKU'                => $it['sku'],
                'Descripcion'        => $it['descripcion'],
                'CantidadSolicitada' => $it['cantidad'],
                'UsuarioCreacion'    => $usuario,
            ]);
        }
    }

    public function actualizarItem(int $idDetalle, array $campos): void
    {
        $this->db->update('prc.OrdenesCompraDetalle', $campos, 'IdOrdenCompraDetalle = :id', [':id' => $idDetalle]);
    }

    // ========================================================
    // EVENTOS (solo inserción)
    // ========================================================

    public function insertarEvento(array $e, string $usuario): int
    {
        return (int) $this->db->insert('prc.PedidosEventos', [
            'IdOrdenCompra'        => $e['idOrdenCompra'],
            'EstadoAnterior'       => $e['estadoAnterior'],
            'EstadoNuevo'          => $e['estadoNuevo'],
            'RolActor'             => $e['rolActor'],
            'IdUsuarioActor'       => $e['idUsuarioActor'],
            'CanalOrigen'          => $e['canal'],
            'FechaEstimadaEntrega' => $e['eta'],
            'Observaciones'        => $e['observaciones'],
            'EvidenciaJson'        => $e['evidenciaJson'],
            'ItemsJson'            => $e['itemsJson'],
            'UsuarioCreacion'      => $usuario,
        ]);
    }

    public function eventos(int $idOrdenCompra): array
    {
        return $this->db->fetchAll(
            "SELECT e.IdPedidoEvento, e.EstadoAnterior, e.EstadoNuevo, e.RolActor, e.CanalOrigen, e.FechaEvento,
                    e.FechaEstimadaEntrega, e.Observaciones, e.EvidenciaJson, e.ItemsJson,
                    COALESCE(NULLIF(LTRIM(RTRIM(CONCAT(up.Nombres, N' ', up.Apellidos))), N''), u.Email, N'Sistema') AS Actor
             FROM prc.PedidosEventos e
             LEFT JOIN sis.Usuarios u ON u.IdUsuario = e.IdUsuarioActor
             LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = e.IdUsuarioActor
             WHERE e.IdOrdenCompra = :id
             ORDER BY e.IdPedidoEvento",
            [':id' => $idOrdenCompra]
        );
    }

    // ========================================================
    // ALERTAS
    // ========================================================

    /** Pedidos no finalizados, para que el proceso en segundo plano evalúe su riesgo. */
    public function pedidosAbiertos(): array
    {
        return $this->db->fetchAll(
            'SELECT ' . self::COLUMNAS_LISTA . ",
                    ct.IdUsuario AS ProveedorIdUsuario
             FROM prc.OrdenesCompra oc
             JOIN prc.Obras o ON o.IdObra = oc.IdObra
             JOIN prc.Contactos ct ON ct.IdContacto = oc.IdProveedor
             WHERE oc.Activo = 1 AND oc.EstadoActual NOT IN ('RECHAZADA', 'INGRESADO_A_BODEGA', 'BORRADOR', 'EN_EJECUCION', 'CERRADA')"
        );
    }

    // ========================================================
    // ÓRDENES DE RETIRO (una orden de compra con varias entregas)
    // ========================================================

    /** Retiros de una orden de compra, en orden de creación. */
    public function retiros(int $idPadre): array
    {
        return $this->db->fetchAll(
            'SELECT ' . self::COLUMNAS_LISTA . ",
                    ct.IdUsuario AS ProveedorIdUsuario,
                    (SELECT COUNT(*) FROM prc.OrdenesCompraDetalle d WHERE d.IdOrdenCompra = oc.IdOrdenCompra AND d.Activo = 1) AS TotalItems
             FROM prc.OrdenesCompra oc
             JOIN prc.Obras o ON o.IdObra = oc.IdObra
             JOIN prc.Contactos ct ON ct.IdContacto = oc.IdProveedor
             WHERE oc.IdOrdenCompraPadre = :p AND oc.Activo = 1
             ORDER BY oc.IdOrdenCompra",
            [':p' => $idPadre]
        );
    }

    /** Líneas de todos los retiros de una orden (para calcular el saldo). */
    public function itemsDeRetiros(int $idPadre): array
    {
        return $this->db->fetchAll(
            'SELECT oc.IdOrdenCompra, oc.EstadoActual, d.SKU, d.CantidadSolicitada, d.CantidadRecibida
             FROM prc.OrdenesCompra oc
             JOIN prc.OrdenesCompraDetalle d ON d.IdOrdenCompra = oc.IdOrdenCompra AND d.Activo = 1
             WHERE oc.IdOrdenCompraPadre = :p AND oc.Activo = 1',
            [':p' => $idPadre]
        );
    }

    /** Siguiente sufijo de retiro (R1, R2…) de una orden. */
    public function siguienteNumeroRetiro(int $idPadre): int
    {
        return 1 + (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM prc.OrdenesCompra WHERE IdOrdenCompraPadre = :p',
            [':p' => $idPadre]
        );
    }

    /** @return array<string, array> alertas abiertas de un pedido, por tipo */
    public function alertasAbiertas(int $idOrdenCompra): array
    {
        $filas = $this->db->fetchAll(
            "SELECT IdPedidoAlerta, Tipo, Mensaje, NotificadoEn, FechaCreacion
             FROM prc.PedidosAlertas WHERE IdOrdenCompra = :id AND Estado = 'ABIERTA' AND Activo = 1",
            [':id' => $idOrdenCompra]
        );
        $mapa = [];
        foreach ($filas as $f) {
            $mapa[$f['Tipo']] = $f;
        }
        return $mapa;
    }

    public function crearAlerta(int $idOrdenCompra, string $tipo, string $mensaje): int
    {
        return (int) $this->db->insert('prc.PedidosAlertas', [
            'IdOrdenCompra'   => $idOrdenCompra,
            'Tipo'            => $tipo,
            'Mensaje'         => mb_substr($mensaje, 0, 300),
            'UsuarioCreacion' => 'sistema',
        ]);
    }

    public function marcarAlertaNotificada(int $idAlerta): void
    {
        $this->db->query(
            'UPDATE prc.PedidosAlertas SET NotificadoEn = SYSDATETIMEOFFSET() WHERE IdPedidoAlerta = :id',
            [':id' => $idAlerta]
        );
    }

    public function resolverAlerta(int $idAlerta): void
    {
        $this->db->query(
            "UPDATE prc.PedidosAlertas SET Estado = 'RESUELTA', ResueltaEn = SYSDATETIMEOFFSET() WHERE IdPedidoAlerta = :id",
            [':id' => $idAlerta]
        );
    }

    /** Resuelve todas las alertas abiertas de un pedido (p. ej. al cerrarse). */
    public function resolverAlertasDe(int $idOrdenCompra): void
    {
        $this->db->query(
            "UPDATE prc.PedidosAlertas SET Estado = 'RESUELTA', ResueltaEn = SYSDATETIMEOFFSET()
             WHERE IdOrdenCompra = :id AND Estado = 'ABIERTA'",
            [':id' => $idOrdenCompra]
        );
    }

    // ========================================================
    // INDICADORES (circuito de aprendizaje, informe cap. 19)
    // ========================================================

    /**
     * Una fila por pedido ya despachado, con hitos sacados del registro de eventos.
     * El resumen por proveedor se calcula en el servicio.
     */
    public function baseIndicadores(array $alcance): array
    {
        $params = [];
        $where = $this->clausulaAlcance($alcance, $params);
        return $this->db->fetchAll(
            "SELECT oc.IdOrdenCompra, oc.NumeroOC, oc.IdProveedor, ct.Nombre AS ProveedorNombre,
                    ct.Organizacion AS ProveedorOrganizacion, oc.IdObra, o.Nombre AS ObraNombre,
                    oc.EstadoActual, oc.VentanaDesde, oc.VentanaHasta,
                    MAX(CASE WHEN e.EstadoNuevo = 'ENTREGADO_EN_DESTINO' THEN e.FechaEvento END) AS FechaEntrega,
                    SUM(CASE WHEN e.EstadoNuevo = 'REPROGRAMADO' THEN 1 ELSE 0 END) AS Reprogramaciones,
                    SUM(CASE WHEN e.EstadoNuevo = 'INCIDENCIA_RUTA' THEN 1 ELSE 0 END) AS Incidencias,
                    MAX(CASE WHEN e.EstadoNuevo IN ('RECEPCION_PARCIAL', 'RECEPCION_RECHAZADA') THEN 1 ELSE 0 END) AS ConDiferencias,
                    MIN(CASE WHEN e.EstadoNuevo = 'EN_DISPUTA_O_REPOSICION' THEN e.FechaEvento END) AS InicioDisputa,
                    MAX(CASE WHEN e.EstadoAnterior = 'EN_DISPUTA_O_REPOSICION' THEN e.FechaEvento END) AS FinDisputa
             FROM prc.OrdenesCompra oc
             JOIN prc.Obras o ON o.IdObra = oc.IdObra
             JOIN prc.Contactos ct ON ct.IdContacto = oc.IdProveedor
             LEFT JOIN prc.PedidosEventos e ON e.IdOrdenCompra = oc.IdOrdenCompra
             WHERE oc.Activo = 1 AND {$where}
               AND oc.EstadoActual NOT IN ('BORRADOR', 'PENDIENTE_APROBACION', 'DEVUELTA_EMISOR', 'RECHAZADA')
             GROUP BY oc.IdOrdenCompra, oc.NumeroOC, oc.IdProveedor, ct.Nombre, ct.Organizacion, oc.IdObra, o.Nombre,
                      oc.EstadoActual, oc.VentanaDesde, oc.VentanaHasta",
            $params
        );
    }

    // ========================================================
    // ENLACES DE ACCIÓN (orquestador por check / chat / voz)
    // ========================================================

    /** Una fila por pedido, sin multiplicar eventos por líneas de productos. */
    public function datosChat(array $alcance): array
    {
        $params = [];
        $where = $this->clausulaAlcance($alcance, $params);
        return $this->db->fetchAll(
            "SELECT oc.IdOrdenCompra, oc.NumeroOC, oc.IdOrdenCompraPadre, oc.EstadoActual, oc.FechaCreacion,
                    oc.VentanaDesde, oc.VentanaHasta, oc.FechaEstimadaEntrega, oc.IdProveedor, oc.IdObra,
                    o.Nombre AS Obra, COALESCE(NULLIF(c.Organizacion,''),c.Nombre) AS Proveedor,
                    e.Inicio, e.Listo, e.Llegada, e.StockParcial, e.Revisado, e.Inspeccion, e.Diferencia
             FROM prc.OrdenesCompra oc
             JOIN prc.Obras o ON o.IdObra=oc.IdObra
             JOIN prc.Contactos c ON c.IdContacto=oc.IdProveedor
             OUTER APPLY (
                SELECT MIN(CASE WHEN EstadoNuevo='EN_PREPARACION' THEN FechaEvento END) Inicio,
                       MIN(CASE WHEN EstadoNuevo='LISTO_PARA_RETIRO' THEN FechaEvento END) Listo,
                       MIN(CASE WHEN EstadoNuevo='ENTREGADO_EN_DESTINO' THEN FechaEvento END) Llegada,
                       MAX(CASE WHEN EstadoNuevo='REVISION_CON_DIFERENCIAS' THEN 1 ELSE 0 END) StockParcial,
                       MAX(CASE WHEN EstadoNuevo IN ('REVISION_CON_DIFERENCIAS','EN_PREPARACION') THEN 1 ELSE 0 END) Revisado,
                       MAX(CASE WHEN EstadoNuevo IN ('RECEPCION_CONFORME','RECEPCION_PARCIAL','RECEPCION_RECHAZADA') THEN 1 ELSE 0 END) Inspeccion,
                       MAX(CASE WHEN EstadoNuevo IN ('RECEPCION_PARCIAL','RECEPCION_RECHAZADA') THEN 1 ELSE 0 END) Diferencia
                FROM prc.PedidosEventos WHERE IdOrdenCompra=oc.IdOrdenCompra AND Activo=1
                    AND (EstadoAnterior IS NULL OR EstadoAnterior<>EstadoNuevo)
             ) e
             WHERE oc.Activo=1 AND {$where} ORDER BY oc.FechaCreacion DESC, oc.IdOrdenCompra DESC", $params
        );
    }

    public function etapasAgente(?int $evento = null): array
    {
        // Una nota sin transición no reinicia el plazo ni el contador.
        $filtro = $evento === null ? '' : ' AND ev.IdPedidoEvento = :evento';
        return $this->db->fetchAll(
            "SELECT oc.IdOrdenCompra,ev.IdPedidoEvento,ev.EstadoNuevo,ev.FechaEvento,
                    CASE WHEN oc.EstadoActual='EN_RUTA' AND oc.FechaEstimadaEntrega > ev.FechaEvento
                        THEN oc.FechaEstimadaEntrega ELSE ev.FechaEvento END AS InicioPlazo
             FROM prc.OrdenesCompra oc
             JOIN prc.OrdenesCompra raiz ON raiz.IdOrdenCompra=COALESCE(oc.IdOrdenCompraPadre,oc.IdOrdenCompra)
             JOIN sis.ConfiguracionesAgente cfg ON cfg.Activo=1 AND cfg.Habilitado=1 AND raiz.FechaCreacion>=cfg.PrimeraActivacion
             CROSS APPLY (SELECT TOP 1 IdPedidoEvento,EstadoNuevo,FechaEvento FROM prc.PedidosEventos
                WHERE IdOrdenCompra=oc.IdOrdenCompra AND Activo=1 AND (EstadoAnterior IS NULL OR EstadoAnterior<>EstadoNuevo)
                ORDER BY IdPedidoEvento DESC) ev
             WHERE oc.Activo=1 AND raiz.Activo=1 AND ev.EstadoNuevo=oc.EstadoActual
               AND oc.EstadoActual IN ('APROBADA','EN_REVISION_ORIGEN','REVISION_CON_DIFERENCIAS','EN_PREPARACION',
                    'EMPACADO','LISTO_PARA_RETIRO','ENTREGADO_A_TRANSPORTISTA','EN_RUTA','ENTREGADO_EN_DESTINO',
                    'EN_INSPECCION_RECEPCION','RECEPCION_CONFORME') {$filtro}",
            $evento === null ? [] : [':evento'=>$evento]
        );
    }

    public function correoRepartidor(string $id): ?string
    {
        if (!$this->usuarioEsRepartidor($id)) {
            return null;
        }
        return $this->db->fetchColumn('SELECT Email FROM sis.Usuarios WHERE IdUsuario=:u AND Activo=1', [':u'=>$id]) ?: null;
    }

    public function receptorDeObra(int $idObra): ?array
    {
        return $this->db->fetchOne(
            'SELECT CONVERT(varchar(36), u.IdUsuario) AS IdUsuario, u.Email
             FROM prc.Obras o JOIN sis.Usuarios u ON u.IdUsuario = o.IdResponsableRecepcion
             WHERE o.IdObra = :obra AND o.Activo = 1 AND u.Activo = 1',
            [':obra' => $idObra]
        );
    }

    public function crearEnlace(int $idOrdenCompra, ?string $idUsuario, string $tokenHash, string $expiraEn, ?string $idEmisor, string $proposito = 'GENERAL', ?array $contacto = null, ?int $entrega = null, ?int $salida = null): int
    {
        return (int) $this->db->insert('prc.PedidosEnlaces', [
            'IdOrdenCompra'   => $idOrdenCompra,
            'IdUsuario'       => $idUsuario,
            'TokenHash'       => $tokenHash,
            'Proposito'       => $proposito,
            'IdContacto'      => $contacto['IdContacto'] ?? null,
            'CorreoDestino'   => $contacto['Email'] ?? null,
            'IdEventoEntrega' => $entrega,
            'IdEventoSalida'  => $salida,
            'ExpiraEn'        => $expiraEn,
            'IdUsuarioEmisor' => $idEmisor,
            'UsuarioCreacion' => $idEmisor ?? 'sistema',
        ]);
    }

    /** Solo determina el destino público del QR. No autoriza operaciones ni exige vigencia. */
    public function qrDespachoRecibido(string $tokenHash): bool
    {
        return (bool) $this->db->fetchColumn(
            "SELECT TOP 1 1 FROM prc.PedidosEnlaces e
             JOIN prc.PedidosEventos ev ON ev.IdOrdenCompra = e.IdOrdenCompra
             WHERE e.TokenHash = :hash AND e.Proposito = N'INICIO_DESPACHO'
               AND ev.EstadoNuevo = N'ENTREGADO_EN_DESTINO'",
            [':hash' => $tokenHash]
        );
    }

    public function ultimaEntregaTransportista(int $id): ?int
    {
        $evento = $this->db->fetchColumn(
            "SELECT MAX(IdPedidoEvento) FROM prc.PedidosEventos WHERE IdOrdenCompra = :id
             AND EstadoNuevo = N'ENTREGADO_A_TRANSPORTISTA' AND EstadoAnterior <> EstadoNuevo", [':id' => $id]
        );
        return $evento ? (int) $evento : null;
    }

    /** Las credenciales sin cuenta se limitan al contacto o la entrega que las originó. */
    public function enlacePorHash(string $tokenHash, string $proposito = 'GENERAL', bool $bloquear = false): ?array
    {
        $hint = $bloquear ? ' WITH (UPDLOCK, ROWLOCK)' : '';
        return $this->db->fetchOne(
            'SELECT e.IdPedidoEnlace, e.IdOrdenCompra, CONVERT(varchar(36), e.IdUsuario) AS IdUsuario, e.ExpiraEn,
                    e.IdContacto, e.CorreoDestino, e.IdEventoEntrega, e.IdEventoSalida
             FROM prc.PedidosEnlaces e' . $hint . '
             LEFT JOIN sis.Usuarios u ON u.IdUsuario = e.IdUsuario AND u.Activo = 1
             WHERE e.TokenHash = :h AND e.Proposito = :proposito
               AND (e.IdUsuario IS NULL OR u.IdUsuario IS NOT NULL)
               AND e.Activo = 1 AND e.RevocadoEn IS NULL AND e.ExpiraEn > SYSDATETIMEOFFSET()',
            [':h' => $tokenHash, ':proposito' => $proposito]
        );
    }

    public function registrarUsoEnlace(int $idEnlace): void
    {
        $this->db->query(
            'UPDATE prc.PedidosEnlaces SET Usos = Usos + 1, UltimoUsoEn = SYSDATETIMEOFFSET() WHERE IdPedidoEnlace = :id',
            [':id' => $idEnlace]
        );
    }

    /** Cuenta un uso del chat en la ventana de 60 s y devuelve cuántos van (límite de tasa por enlace). */
    public function contarChatEnlace(int $idEnlace): int
    {
        $this->db->query(
            "UPDATE prc.PedidosEnlaces SET
                ChatEnVentana = CASE WHEN ChatVentanaInicio IS NULL OR ChatVentanaInicio < DATEADD(SECOND, -60, SYSDATETIMEOFFSET())
                                     THEN 1 ELSE ChatEnVentana + 1 END,
                ChatVentanaInicio = CASE WHEN ChatVentanaInicio IS NULL OR ChatVentanaInicio < DATEADD(SECOND, -60, SYSDATETIMEOFFSET())
                                         THEN SYSDATETIMEOFFSET() ELSE ChatVentanaInicio END
             WHERE IdPedidoEnlace = :id",
            [':id' => $idEnlace]
        );
        return (int) $this->db->fetchColumn('SELECT ChatEnVentana FROM prc.PedidosEnlaces WHERE IdPedidoEnlace = :id', [':id' => $idEnlace]);
    }

    /** Revoca los enlaces vigentes de un pedido (opcionalmente solo los de una persona). */
    public function revocarEnlaces(int $idOrdenCompra, ?string $idUsuario = null): int
    {
        $params = [':o' => $idOrdenCompra];
        $filtro = '';
        if ($idUsuario !== null) {
            $filtro = ' AND IdUsuario = :u';
            $params[':u'] = $idUsuario;
        }
        return $this->db->query(
            "UPDATE prc.PedidosEnlaces SET RevocadoEn = SYSDATETIMEOFFSET()
             WHERE IdOrdenCompra = :o AND RevocadoEn IS NULL{$filtro}",
            $params
        )->rowCount();
    }

    /** Usuarios activos con un rol dado. @return array<int, array{IdUsuario:string, Email:string, Nombre:string}> */
    public function usuariosConRol(string $rol): array
    {
        return $this->db->fetchAll(
            "SELECT CONVERT(varchar(36), u.IdUsuario) AS IdUsuario, u.Email,
                    LTRIM(RTRIM(CONCAT(up.Nombres, N' ', up.Apellidos))) AS Nombre
             FROM sis.Usuarios u
             JOIN sis.UsuariosRoles ur ON ur.IdUsuario = u.IdUsuario AND ur.Activo = 1
             JOIN sis.Roles r ON r.IdRol = ur.IdRol AND r.Nombre = :rol AND r.Activo = 1
             LEFT JOIN sis.UsuariosPerfiles up ON up.IdUsuario = u.IdUsuario
             WHERE u.Activo = 1 ORDER BY u.Email",
            [':rol' => $rol]
        );
    }

    public function usuarioActivo(string $idUsuario): bool
    {
        return $this->db->exists('sis.Usuarios', 'IdUsuario = :u AND Activo = 1', [':u' => $idUsuario]);
    }
}
