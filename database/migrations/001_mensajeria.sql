-- ============================================================
-- 001_mensajeria.sql — Módulo `mensajeria` (correo y Telegram)
-- Cambio OpenSpec: agregar-modulo-mensajeria
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- ------------------------------------------------------------
-- 1. TABLAS (schema prc, PK INT IDENTITY)
-- ------------------------------------------------------------
IF OBJECT_ID('prc.Contactos', 'U') IS NULL
BEGIN
    CREATE TABLE prc.Contactos (
        IdContacto             INT IDENTITY(1,1) PRIMARY KEY,
        Nombre                 NVARCHAR(150) NOT NULL,
        Organizacion           NVARCHAR(150) NULL,
        Email                  NVARCHAR(254) NULL,
        TelegramChatId         BIGINT NULL,
        TelegramCodigoVinculo  NVARCHAR(32) NULL,
        TelegramCodigoExpira   DATETIMEOFFSET NULL,
        FechaCreacion          DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion     DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion        NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo                 BIT NOT NULL DEFAULT 1
    );
    CREATE UNIQUE INDEX UX_Contactos_Email
        ON prc.Contactos(Email) WHERE Activo = 1 AND Email IS NOT NULL;
    CREATE UNIQUE INDEX UX_Contactos_TelegramChatId
        ON prc.Contactos(TelegramChatId) WHERE Activo = 1 AND TelegramChatId IS NOT NULL;
    CREATE UNIQUE INDEX UX_Contactos_CodigoVinculo
        ON prc.Contactos(TelegramCodigoVinculo) WHERE TelegramCodigoVinculo IS NOT NULL;
END
GO

IF OBJECT_ID('prc.Conversaciones', 'U') IS NULL
BEGIN
    CREATE TABLE prc.Conversaciones (
        IdConversacion      INT IDENTITY(1,1) PRIMARY KEY,
        IdContacto          INT NOT NULL,
        Canal               VARCHAR(10) NOT NULL,
        Asunto              NVARCHAR(300) NULL,
        Estado              VARCHAR(10) NOT NULL DEFAULT 'ABIERTA',
        UltimoMensajeEn     DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaCreacion       DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion  DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion     NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo              BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_Conversaciones_Canal  CHECK (Canal IN ('EMAIL', 'TELEGRAM')),
        CONSTRAINT CK_Conversaciones_Estado CHECK (Estado IN ('ABIERTA', 'CERRADA')),
        CONSTRAINT FK_Conversaciones_Contactos FOREIGN KEY (IdContacto)
            REFERENCES prc.Contactos(IdContacto)
    );
    CREATE INDEX IX_Conversaciones_Contacto ON prc.Conversaciones(IdContacto, Canal, Activo);
    CREATE INDEX IX_Conversaciones_Ultimo   ON prc.Conversaciones(UltimoMensajeEn DESC);
END
GO

IF OBJECT_ID('prc.Mensajes', 'U') IS NULL
BEGIN
    CREATE TABLE prc.Mensajes (
        IdMensaje           INT IDENTITY(1,1) PRIMARY KEY,
        IdConversacion      INT NOT NULL,
        Direccion           VARCHAR(10) NOT NULL,
        RemitenteTipo       VARCHAR(10) NOT NULL,
        IdUsuarioRemitente  UNIQUEIDENTIFIER NULL,
        Cuerpo              NVARCHAR(MAX) NOT NULL,
        Estado              VARCHAR(10) NOT NULL,
        IdExterno           NVARCHAR(300) NULL,
        Intentos            INT NOT NULL DEFAULT 0,
        UltimoError         NVARCHAR(500) NULL,
        ProximoIntento      DATETIMEOFFSET NULL,
        EnviadoRecibidoEn   DATETIMEOFFSET NULL,
        FechaCreacion       DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion  DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion     NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo              BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_Mensajes_Direccion CHECK (Direccion IN ('ENTRANTE', 'SALIENTE')),
        CONSTRAINT CK_Mensajes_Remitente CHECK (RemitenteTipo IN ('USUARIO', 'AGENTE', 'CONTACTO')),
        CONSTRAINT CK_Mensajes_Estado    CHECK (Estado IN ('EN_COLA', 'ENVIANDO', 'ENVIADO', 'FALLIDO', 'RECIBIDO')),
        CONSTRAINT FK_Mensajes_Conversaciones FOREIGN KEY (IdConversacion)
            REFERENCES prc.Conversaciones(IdConversacion),
        CONSTRAINT FK_Mensajes_Usuarios FOREIGN KEY (IdUsuarioRemitente)
            REFERENCES sis.Usuarios(IdUsuario)
    );
    CREATE INDEX IX_Mensajes_Conversacion ON prc.Mensajes(IdConversacion, FechaCreacion);
    CREATE INDEX IX_Mensajes_Cola ON prc.Mensajes(Estado, ProximoIntento) WHERE Estado = 'EN_COLA';
    CREATE UNIQUE INDEX UX_Mensajes_IdExterno
        ON prc.Mensajes(IdConversacion, IdExterno) WHERE IdExterno IS NOT NULL;
END
GO

IF OBJECT_ID('prc.EstadoSincronizacion', 'U') IS NULL
BEGIN
    CREATE TABLE prc.EstadoSincronizacion (
        IdEstadoSincronizacion INT IDENTITY(1,1) PRIMARY KEY,
        Canal                  VARCHAR(10) NOT NULL,
        UltimoValor            NVARCHAR(100) NULL,
        UltimoCicloEn          DATETIMEOFFSET NULL,
        UltimoError            NVARCHAR(500) NULL,
        FechaCreacion          DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion     DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion        NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo                 BIT NOT NULL DEFAULT 1,
        CONSTRAINT UQ_EstadoSincronizacion_Canal UNIQUE (Canal),
        CONSTRAINT CK_EstadoSincronizacion_Canal CHECK (Canal IN ('EMAIL', 'TELEGRAM'))
    );
END
GO

-- ------------------------------------------------------------
-- 2. TRIGGERS: FechaActualizacion automática
-- ------------------------------------------------------------
CREATE OR ALTER TRIGGER prc.trg_Contactos_Updated ON prc.Contactos AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.Contactos t INNER JOIN inserted i ON t.IdContacto = i.IdContacto;
END;
GO
CREATE OR ALTER TRIGGER prc.trg_Conversaciones_Updated ON prc.Conversaciones AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.Conversaciones t INNER JOIN inserted i ON t.IdConversacion = i.IdConversacion;
END;
GO
CREATE OR ALTER TRIGGER prc.trg_Mensajes_Updated ON prc.Mensajes AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.Mensajes t INNER JOIN inserted i ON t.IdMensaje = i.IdMensaje;
END;
GO
CREATE OR ALTER TRIGGER prc.trg_EstadoSincronizacion_Updated ON prc.EstadoSincronizacion AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.EstadoSincronizacion t INNER JOIN inserted i ON t.IdEstadoSincronizacion = i.IdEstadoSincronizacion;
END;
GO

-- ------------------------------------------------------------
-- 3. MÓDULO en sis.ModulosRutas + permisos + roles
--    (sin al menos un permiso GET asignado a un rol, el módulo no aparece en el menú)
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0001')
    INSERT INTO sis.ModulosRutas (IdModuloRuta, Nombre, Ruta, Endpoint, Icono, Orden, IdPadre, Habilitado)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0001', N'Mensajería', '/mensajeria', '/api/mensajeria', 'mail', 4, NULL, 1);
GO

IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0011')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0011', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0001', 'GET', N'Ver conversaciones y contactos');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0012')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0012', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0001', 'POST', N'Enviar mensajes y crear contactos');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0013')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0013', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0001', 'PUT', N'Editar contactos');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0014')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0014', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0001', 'DELETE', N'Dar de baja contactos');
GO

-- admin: los cuatro permisos
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT 'A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11', pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0001'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp
                  WHERE rp.IdRol = 'A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11'
                    AND rp.IdPermisoAccion = pa.IdPermisoAccion);
-- operador: ver, enviar y editar contactos
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT 'B0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A22', pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0001'
  AND pa.MetodoHttp IN ('GET', 'POST', 'PUT')
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp
                  WHERE rp.IdRol = 'B0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A22'
                    AND rp.IdPermisoAccion = pa.IdPermisoAccion);
-- auditor: solo ver
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT 'C0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A33', pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0001'
  AND pa.MetodoHttp = 'GET'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp
                  WHERE rp.IdRol = 'C0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A33'
                    AND rp.IdPermisoAccion = pa.IdPermisoAccion);
GO
