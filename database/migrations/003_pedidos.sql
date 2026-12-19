-- ============================================================
-- 003_pedidos.sql — Módulo `pedidos` (trazabilidad de órdenes de compra)
-- Cambio OpenSpec: agregar-modulo-pedidos
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- ------------------------------------------------------------
-- 1. TABLAS (schema prc, PK INT IDENTITY)
-- ------------------------------------------------------------
IF OBJECT_ID('prc.Obras', 'U') IS NULL
BEGIN
    CREATE TABLE prc.Obras (
        IdObra              INT IDENTITY(1,1) PRIMARY KEY,
        Nombre              NVARCHAR(150) NOT NULL,
        Direccion           NVARCHAR(250) NULL,
        FechaCreacion       DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion  DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion     NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo              BIT NOT NULL DEFAULT 1
    );
    CREATE UNIQUE INDEX UX_Obras_Nombre ON prc.Obras(Nombre) WHERE Activo = 1;
END
GO

IF OBJECT_ID('prc.OrdenesCompra', 'U') IS NULL
BEGIN
    CREATE TABLE prc.OrdenesCompra (
        IdOrdenCompra         INT IDENTITY(1,1) PRIMARY KEY,
        NumeroOC              NVARCHAR(50) NOT NULL,
        IdObra                INT NOT NULL,
        IdProveedor           INT NOT NULL,                 -- prc.Contactos (el proveedor es un contacto)
        IdEmisor              UNIQUEIDENTIFIER NOT NULL,
        IdAprobador           UNIQUEIDENTIFIER NULL,
        IdRepartidor          UNIQUEIDENTIFIER NULL,
        EstadoActual          VARCHAR(30) NOT NULL DEFAULT 'BORRADOR',
        -- Estándar mínimo de OC (informe CChC-Gemines 2026, cap. 19): ventana, responsable y plazo de pago
        VentanaDesde          DATETIMEOFFSET NOT NULL,
        VentanaHasta          DATETIMEOFFSET NOT NULL,
        ResponsableRecepcion  NVARCHAR(150) NOT NULL,
        PlazoPagoDias         INT NOT NULL,
        FechaEstimadaEntrega  DATETIMEOFFSET NULL,          -- ETA informada por el transportista
        FechaIngresoBodega    DATETIMEOFFSET NULL,
        FechaUltimoEvento     DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        Observaciones         NVARCHAR(1000) NULL,
        FechaCreacion         DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion    DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion       NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo                BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_OrdenesCompra_Estado CHECK (EstadoActual IN (
            'BORRADOR','PENDIENTE_APROBACION','RECHAZADA','DEVUELTA_EMISOR','APROBADA',
            'EN_REVISION_ORIGEN','REVISION_CON_DIFERENCIAS','EN_PREPARACION','EMPACADO',
            'LISTO_PARA_RETIRO','ENTREGADO_A_TRANSPORTISTA','EN_RUTA','REPROGRAMADO',
            'INCIDENCIA_RUTA','ENTREGADO_EN_DESTINO','EN_INSPECCION_RECEPCION',
            'RECEPCION_CONFORME','RECEPCION_PARCIAL','RECEPCION_RECHAZADA',
            'EN_DISPUTA_O_REPOSICION','INGRESADO_A_BODEGA')),
        CONSTRAINT CK_OrdenesCompra_Ventana CHECK (VentanaHasta > VentanaDesde),
        CONSTRAINT CK_OrdenesCompra_PlazoPago CHECK (PlazoPagoDias BETWEEN 0 AND 365),
        CONSTRAINT FK_OrdenesCompra_Obras FOREIGN KEY (IdObra) REFERENCES prc.Obras(IdObra),
        CONSTRAINT FK_OrdenesCompra_Proveedor FOREIGN KEY (IdProveedor) REFERENCES prc.Contactos(IdContacto),
        CONSTRAINT FK_OrdenesCompra_Emisor FOREIGN KEY (IdEmisor) REFERENCES sis.Usuarios(IdUsuario),
        CONSTRAINT FK_OrdenesCompra_Aprobador FOREIGN KEY (IdAprobador) REFERENCES sis.Usuarios(IdUsuario),
        CONSTRAINT FK_OrdenesCompra_Repartidor FOREIGN KEY (IdRepartidor) REFERENCES sis.Usuarios(IdUsuario)
    );
    CREATE UNIQUE INDEX UX_OrdenesCompra_Numero ON prc.OrdenesCompra(NumeroOC) WHERE Activo = 1;
    CREATE INDEX IX_OrdenesCompra_Estado    ON prc.OrdenesCompra(EstadoActual, Activo);
    CREATE INDEX IX_OrdenesCompra_Proveedor ON prc.OrdenesCompra(IdProveedor, Activo);
    CREATE INDEX IX_OrdenesCompra_Obra      ON prc.OrdenesCompra(IdObra, Activo);
    CREATE INDEX IX_OrdenesCompra_Repartidor ON prc.OrdenesCompra(IdRepartidor) WHERE IdRepartidor IS NOT NULL;
END
GO

-- Líneas de la OC: composición estricta con la cabecera (se borran con ella)
IF OBJECT_ID('prc.OrdenesCompraDetalle', 'U') IS NULL
BEGIN
    CREATE TABLE prc.OrdenesCompraDetalle (
        IdOrdenCompraDetalle INT IDENTITY(1,1) PRIMARY KEY,
        IdOrdenCompra        INT NOT NULL,
        SKU                  NVARCHAR(50) NOT NULL,
        Descripcion          NVARCHAR(200) NOT NULL,
        CantidadSolicitada   DECIMAL(12,2) NOT NULL,
        CantidadDespachada   DECIMAL(12,2) NULL,
        CantidadRecibida     DECIMAL(12,2) NULL,
        EstadoItem           VARCHAR(10) NOT NULL DEFAULT 'PENDIENTE',
        FechaCreacion        DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion   DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion      NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo               BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_OCDetalle_Solicitada CHECK (CantidadSolicitada > 0),
        CONSTRAINT CK_OCDetalle_Despachada CHECK (CantidadDespachada IS NULL OR CantidadDespachada >= 0),
        CONSTRAINT CK_OCDetalle_Recibida   CHECK (CantidadRecibida IS NULL OR CantidadRecibida >= 0),
        CONSTRAINT CK_OCDetalle_EstadoItem CHECK (EstadoItem IN ('PENDIENTE','OK','FALTANTE','DANADO')),
        CONSTRAINT FK_OCDetalle_OrdenesCompra FOREIGN KEY (IdOrdenCompra)
            REFERENCES prc.OrdenesCompra(IdOrdenCompra) ON DELETE CASCADE,
        CONSTRAINT UQ_OCDetalle_Sku UNIQUE (IdOrdenCompra, SKU)
    );
END
GO

-- Registro de eventos: SOLO INSERCIÓN (BR-01). Un trigger impide UPDATE y DELETE.
IF OBJECT_ID('prc.PedidosEventos', 'U') IS NULL
BEGIN
    CREATE TABLE prc.PedidosEventos (
        IdPedidoEvento       INT IDENTITY(1,1) PRIMARY KEY,
        IdOrdenCompra        INT NOT NULL,
        EstadoAnterior       VARCHAR(30) NULL,
        EstadoNuevo          VARCHAR(30) NOT NULL,
        RolActor             VARCHAR(20) NOT NULL,
        IdUsuarioActor       UNIQUEIDENTIFIER NULL,        -- NULL: evento generado por el sistema
        CanalOrigen          VARCHAR(12) NOT NULL,
        FechaEvento          DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaEstimadaEntrega DATETIMEOFFSET NULL,          -- ETA vigente tras el evento
        Observaciones        NVARCHAR(1000) NULL,
        EvidenciaJson        NVARCHAR(MAX) NULL,
        ItemsJson            NVARCHAR(MAX) NULL,           -- foto de las cantidades al momento del evento
        FechaCreacion        DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion   DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion      NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo               BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_PedidosEventos_Rol CHECK (RolActor IN
            ('EMISOR','APROBADOR','BODEGA_ORIGEN','REPARTIDOR','RECEPCIONISTA','SISTEMA')),
        CONSTRAINT CK_PedidosEventos_Canal CHECK (CanalOrigen IN
            ('WEB','API','CORREO','TELEGRAM','AGENTE_IA','SISTEMA')),
        CONSTRAINT CK_PedidosEventos_Evidencia CHECK (EvidenciaJson IS NULL OR ISJSON(EvidenciaJson) = 1),
        CONSTRAINT CK_PedidosEventos_Items CHECK (ItemsJson IS NULL OR ISJSON(ItemsJson) = 1),
        CONSTRAINT FK_PedidosEventos_OrdenesCompra FOREIGN KEY (IdOrdenCompra)
            REFERENCES prc.OrdenesCompra(IdOrdenCompra),
        CONSTRAINT FK_PedidosEventos_Usuarios FOREIGN KEY (IdUsuarioActor)
            REFERENCES sis.Usuarios(IdUsuario)
    );
    CREATE INDEX IX_PedidosEventos_Orden ON prc.PedidosEventos(IdOrdenCompra, IdPedidoEvento);
END
GO

-- Transiciones permitidas por rol (la máquina de estados vive en datos, no en el cliente)
IF OBJECT_ID('prc.PedidosTransiciones', 'U') IS NULL
BEGIN
    CREATE TABLE prc.PedidosTransiciones (
        IdPedidoTransicion   INT IDENTITY(1,1) PRIMARY KEY,
        EstadoOrigen         VARCHAR(30) NOT NULL,
        EstadoDestino        VARCHAR(30) NOT NULL,
        Rol                  VARCHAR(20) NOT NULL,
        Etiqueta             NVARCHAR(100) NOT NULL,
        RequiereEta          BIT NOT NULL DEFAULT 0,
        RequiereObservacion  BIT NOT NULL DEFAULT 0,
        RequiereEvidencia    BIT NOT NULL DEFAULT 0,
        ItemsRequeridos      VARCHAR(10) NOT NULL DEFAULT 'NINGUNO',
        FechaCreacion        DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion   DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion      NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo               BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_PedidosTransiciones_Rol CHECK (Rol IN
            ('EMISOR','APROBADOR','BODEGA_ORIGEN','REPARTIDOR','RECEPCIONISTA')),
        CONSTRAINT CK_PedidosTransiciones_Items CHECK (ItemsRequeridos IN ('NINGUNO','DESPACHO','RECEPCION')),
        CONSTRAINT UQ_PedidosTransiciones UNIQUE (EstadoOrigen, EstadoDestino, Rol)
    );
END
GO

-- Alertas deterministas (atraso, ETA, inactividad). Una abierta por pedido y tipo.
IF OBJECT_ID('prc.PedidosAlertas', 'U') IS NULL
BEGIN
    CREATE TABLE prc.PedidosAlertas (
        IdPedidoAlerta       INT IDENTITY(1,1) PRIMARY KEY,
        IdOrdenCompra        INT NOT NULL,
        Tipo                 VARCHAR(20) NOT NULL,
        Mensaje              NVARCHAR(300) NOT NULL,
        Estado               VARCHAR(10) NOT NULL DEFAULT 'ABIERTA',
        NotificadoEn         DATETIMEOFFSET NULL,
        ResueltaEn           DATETIMEOFFSET NULL,
        FechaCreacion        DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion   DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion      NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo               BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_PedidosAlertas_Tipo CHECK (Tipo IN
            ('ATRASADO','ETA_VENCIDA','ETA_FUERA','SIN_DESPACHO','INACTIVIDAD','DISPUTA_LARGA')),
        CONSTRAINT CK_PedidosAlertas_Estado CHECK (Estado IN ('ABIERTA','RESUELTA')),
        CONSTRAINT FK_PedidosAlertas_OrdenesCompra FOREIGN KEY (IdOrdenCompra)
            REFERENCES prc.OrdenesCompra(IdOrdenCompra)
    );
    CREATE UNIQUE INDEX UX_PedidosAlertas_Abierta
        ON prc.PedidosAlertas(IdOrdenCompra, Tipo) WHERE Estado = 'ABIERTA' AND Activo = 1;
END
GO

-- ------------------------------------------------------------
-- 2. TRIGGERS
--    FechaActualizacion automática (solo AFTER UPDATE: Database::insert usa OUTPUT)
--    y bloqueo de UPDATE/DELETE sobre el registro de eventos.
-- ------------------------------------------------------------
CREATE OR ALTER TRIGGER prc.trg_Obras_Updated ON prc.Obras AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.Obras t INNER JOIN inserted i ON t.IdObra = i.IdObra;
END;
GO
CREATE OR ALTER TRIGGER prc.trg_OrdenesCompra_Updated ON prc.OrdenesCompra AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.OrdenesCompra t INNER JOIN inserted i ON t.IdOrdenCompra = i.IdOrdenCompra;
END;
GO
CREATE OR ALTER TRIGGER prc.trg_OrdenesCompraDetalle_Updated ON prc.OrdenesCompraDetalle AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.OrdenesCompraDetalle t INNER JOIN inserted i ON t.IdOrdenCompraDetalle = i.IdOrdenCompraDetalle;
END;
GO
CREATE OR ALTER TRIGGER prc.trg_PedidosTransiciones_Updated ON prc.PedidosTransiciones AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.PedidosTransiciones t INNER JOIN inserted i ON t.IdPedidoTransicion = i.IdPedidoTransicion;
END;
GO
CREATE OR ALTER TRIGGER prc.trg_PedidosAlertas_Updated ON prc.PedidosAlertas AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.PedidosAlertas t INNER JOIN inserted i ON t.IdPedidoAlerta = i.IdPedidoAlerta;
END;
GO
CREATE OR ALTER TRIGGER prc.trg_PedidosEventos_Inmutable ON prc.PedidosEventos INSTEAD OF UPDATE, DELETE AS
BEGIN
    SET NOCOUNT ON;
    THROW 51000, 'prc.PedidosEventos es un registro de solo inserción: no admite UPDATE ni DELETE.', 1;
END;
GO

-- ------------------------------------------------------------
-- 3. MÁQUINA DE ESTADOS (semilla de prc.PedidosTransiciones)
--    Columnas: origen, destino, rol, etiqueta, ETA, observación, evidencia, ítems
-- ------------------------------------------------------------
INSERT INTO prc.PedidosTransiciones
    (EstadoOrigen, EstadoDestino, Rol, Etiqueta, RequiereEta, RequiereObservacion, RequiereEvidencia, ItemsRequeridos)
SELECT v.o, v.d, v.r, v.e, v.eta, v.obs, v.evi, v.itm
FROM (VALUES
    ('BORRADOR',                  'PENDIENTE_APROBACION',      'EMISOR',        N'Enviar a aprobación',               0, 0, 0, 'NINGUNO'),
    ('DEVUELTA_EMISOR',           'PENDIENTE_APROBACION',      'EMISOR',        N'Reenviar a aprobación',             0, 1, 0, 'NINGUNO'),
    ('PENDIENTE_APROBACION',      'APROBADA',                  'APROBADOR',     N'Aprobar',                           0, 0, 0, 'NINGUNO'),
    ('PENDIENTE_APROBACION',      'RECHAZADA',                 'APROBADOR',     N'Rechazar',                          0, 1, 0, 'NINGUNO'),
    ('PENDIENTE_APROBACION',      'DEVUELTA_EMISOR',           'APROBADOR',     N'Devolver al emisor',                0, 1, 0, 'NINGUNO'),
    ('APROBADA',                  'EN_REVISION_ORIGEN',        'BODEGA_ORIGEN', N'Iniciar revisión de stock',         0, 0, 0, 'NINGUNO'),
    ('EN_REVISION_ORIGEN',        'EN_PREPARACION',            'BODEGA_ORIGEN', N'Confirmar stock y preparar',        0, 0, 0, 'DESPACHO'),
    ('EN_REVISION_ORIGEN',        'REVISION_CON_DIFERENCIAS',  'BODEGA_ORIGEN', N'Informar diferencias de stock',     0, 1, 0, 'DESPACHO'),
    ('REVISION_CON_DIFERENCIAS',  'EN_PREPARACION',            'BODEGA_ORIGEN', N'Preparar con lo disponible',        0, 1, 0, 'NINGUNO'),
    ('EN_PREPARACION',            'EMPACADO',                  'BODEGA_ORIGEN', N'Marcar empacado',                   0, 0, 0, 'NINGUNO'),
    ('EMPACADO',                  'LISTO_PARA_RETIRO',         'BODEGA_ORIGEN', N'Listo para retiro',                 0, 0, 0, 'NINGUNO'),
    ('LISTO_PARA_RETIRO',         'ENTREGADO_A_TRANSPORTISTA', 'BODEGA_ORIGEN', N'Entregar al transportista',         0, 0, 0, 'NINGUNO'),
    ('ENTREGADO_A_TRANSPORTISTA', 'EN_RUTA',                   'REPARTIDOR',    N'Salir en ruta (informar ETA)',      1, 0, 0, 'NINGUNO'),
    ('EN_RUTA',                   'REPROGRAMADO',              'REPARTIDOR',    N'Reprogramar entrega',               1, 1, 0, 'NINGUNO'),
    ('EN_RUTA',                   'INCIDENCIA_RUTA',           'REPARTIDOR',    N'Informar incidencia en ruta',       0, 1, 0, 'NINGUNO'),
    ('EN_RUTA',                   'ENTREGADO_EN_DESTINO',      'REPARTIDOR',    N'Entregado en destino',              0, 0, 0, 'NINGUNO'),
    ('REPROGRAMADO',              'EN_RUTA',                   'REPARTIDOR',    N'Retomar ruta (informar ETA)',       1, 0, 0, 'NINGUNO'),
    ('INCIDENCIA_RUTA',           'EN_RUTA',                   'REPARTIDOR',    N'Retomar ruta (informar ETA)',       1, 0, 0, 'NINGUNO'),
    ('ENTREGADO_EN_DESTINO',      'EN_INSPECCION_RECEPCION',   'RECEPCIONISTA', N'Iniciar inspección',                0, 0, 0, 'NINGUNO'),
    ('EN_INSPECCION_RECEPCION',   'RECEPCION_CONFORME',        'RECEPCIONISTA', N'Recepción conforme',                0, 0, 0, 'RECEPCION'),
    ('EN_INSPECCION_RECEPCION',   'RECEPCION_PARCIAL',         'RECEPCIONISTA', N'Recepción con faltantes o daños',   0, 1, 1, 'RECEPCION'),
    ('EN_INSPECCION_RECEPCION',   'RECEPCION_RECHAZADA',       'RECEPCIONISTA', N'Rechazar la recepción',             0, 1, 1, 'RECEPCION'),
    ('RECEPCION_CONFORME',        'INGRESADO_A_BODEGA',        'RECEPCIONISTA', N'Ingresar a bodega',                 0, 0, 0, 'NINGUNO'),
    ('RECEPCION_PARCIAL',         'EN_DISPUTA_O_REPOSICION',   'RECEPCIONISTA', N'Abrir disputa o reposición',        0, 1, 0, 'NINGUNO'),
    ('RECEPCION_PARCIAL',         'EN_DISPUTA_O_REPOSICION',   'EMISOR',        N'Abrir disputa o reposición',        0, 1, 0, 'NINGUNO'),
    ('RECEPCION_PARCIAL',         'INGRESADO_A_BODEGA',        'EMISOR',        N'Aceptar lo recibido e ingresar',    0, 1, 0, 'NINGUNO'),
    ('RECEPCION_RECHAZADA',       'EN_DISPUTA_O_REPOSICION',   'RECEPCIONISTA', N'Abrir disputa o reposición',        0, 1, 0, 'NINGUNO'),
    ('RECEPCION_RECHAZADA',       'EN_DISPUTA_O_REPOSICION',   'EMISOR',        N'Abrir disputa o reposición',        0, 1, 0, 'NINGUNO'),
    ('EN_DISPUTA_O_REPOSICION',   'EN_PREPARACION',            'BODEGA_ORIGEN', N'Preparar reposición',               0, 1, 0, 'NINGUNO'),
    ('EN_DISPUTA_O_REPOSICION',   'INGRESADO_A_BODEGA',        'EMISOR',        N'Cerrar disputa e ingresar',         0, 1, 0, 'NINGUNO')
) AS v(o, d, r, e, eta, obs, evi, itm)
WHERE NOT EXISTS (SELECT 1 FROM prc.PedidosTransiciones t
                  WHERE t.EstadoOrigen = v.o AND t.EstadoDestino = v.d AND t.Rol = v.r);
GO

-- ------------------------------------------------------------
-- 4. ROLES NUEVOS (Proveedor ya existe desde la migración 002)
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sis.Roles WHERE IdRol = 'E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55')
    INSERT INTO sis.Roles (IdRol, Nombre, Descripcion)
    VALUES ('E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55', N'Comprador', N'Emite órdenes de compra y gestiona sus diferencias');
IF NOT EXISTS (SELECT 1 FROM sis.Roles WHERE IdRol = 'E2EEBC99-9C0B-4EF8-BB6D-6BB9BD380A56')
    INSERT INTO sis.Roles (IdRol, Nombre, Descripcion)
    VALUES ('E2EEBC99-9C0B-4EF8-BB6D-6BB9BD380A56', N'Aprobador', N'Aprueba, devuelve o rechaza órdenes de compra');
IF NOT EXISTS (SELECT 1 FROM sis.Roles WHERE IdRol = 'E3EEBC99-9C0B-4EF8-BB6D-6BB9BD380A57')
    INSERT INTO sis.Roles (IdRol, Nombre, Descripcion)
    VALUES ('E3EEBC99-9C0B-4EF8-BB6D-6BB9BD380A57', N'Repartidor', N'Transportista: retira el pedido e informa ETA e hitos de entrega');
IF NOT EXISTS (SELECT 1 FROM sis.Roles WHERE IdRol = 'E4EEBC99-9C0B-4EF8-BB6D-6BB9BD380A58')
    INSERT INTO sis.Roles (IdRol, Nombre, Descripcion)
    VALUES ('E4EEBC99-9C0B-4EF8-BB6D-6BB9BD380A58', N'Recepcionista', N'Inspecciona y recibe el pedido en la obra');
GO

-- ------------------------------------------------------------
-- 5. MÓDULO /pedidos + permisos + roles
--    (sin al menos un permiso GET asignado a un rol, el módulo no aparece en el menú)
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0003')
    INSERT INTO sis.ModulosRutas (IdModuloRuta, Nombre, Ruta, Endpoint, Icono, Orden, IdPadre, Habilitado)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0003', N'Pedidos', '/pedidos', '/api/pedidos', 'truck', 3, NULL, 1);
GO

IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0031')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0031', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0003', 'GET', N'Ver pedidos, línea de tiempo e indicadores');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0032')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0032', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0003', 'POST', N'Registrar pedidos y cambios de estado');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0033')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0033', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0003', 'PUT', N'Editar pedidos en borrador o devueltos');
GO

-- admin: todos
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT 'A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11', pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0003'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp
                  WHERE rp.IdRol = 'A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11' AND rp.IdPermisoAccion = pa.IdPermisoAccion);
-- operador y auditor: solo lectura
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT r.IdRol, pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
CROSS JOIN (VALUES ('B0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A22'), ('C0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A33')) r(IdRol)
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0003' AND pa.MetodoHttp = 'GET'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp WHERE rp.IdRol = r.IdRol AND rp.IdPermisoAccion = pa.IdPermisoAccion);
-- Comprador: GET, POST, PUT
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT 'E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55', pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0003'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp
                  WHERE rp.IdRol = 'E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55' AND rp.IdPermisoAccion = pa.IdPermisoAccion);
-- Aprobador, Proveedor, Repartidor, Recepcionista: GET y POST (qué transición puede hacer cada uno lo decide el servicio)
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT r.IdRol, pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
CROSS JOIN (VALUES ('E2EEBC99-9C0B-4EF8-BB6D-6BB9BD380A56'), ('D0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A44'),
                   ('E3EEBC99-9C0B-4EF8-BB6D-6BB9BD380A57'), ('E4EEBC99-9C0B-4EF8-BB6D-6BB9BD380A58')) r(IdRol)
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0003' AND pa.MetodoHttp IN ('GET', 'POST')
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp WHERE rp.IdRol = r.IdRol AND rp.IdPermisoAccion = pa.IdPermisoAccion);
GO
