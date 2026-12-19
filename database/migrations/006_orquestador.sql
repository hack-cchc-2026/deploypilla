-- ============================================================
-- 006_orquestador.sql — Módulo `orquestador` (órdenes de compra por conversación desde un enlace)
-- Cambio OpenSpec: agregar-modulo-orquestador
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- ------------------------------------------------------------
-- 1. ENLACES DEL ORQUESTADOR (credencial temporal por persona + su conversación)
--    Solo se guarda el HASH del token. EstadoJson guarda el borrador de la conversación
--    (qué se está armando y qué falta), para que la charla continúe entre mensajes.
-- ------------------------------------------------------------
IF OBJECT_ID('prc.OrquestadorEnlaces', 'U') IS NULL
BEGIN
    CREATE TABLE prc.OrquestadorEnlaces (
        IdOrquestadorEnlace  INT IDENTITY(1,1) PRIMARY KEY,
        IdUsuario            UNIQUEIDENTIFIER NOT NULL,     -- persona que actúa con el enlace (Comprador o administrador)
        Etiqueta             NVARCHAR(100) NULL,
        TokenHash            CHAR(64) NOT NULL,             -- SHA-256 del token (nunca el token)
        ExpiraEn             DATETIMEOFFSET NOT NULL,
        RevocadoEn           DATETIMEOFFSET NULL,
        UltimoUsoEn          DATETIMEOFFSET NULL,
        Usos                 INT NOT NULL DEFAULT 0,
        ChatVentanaInicio    DATETIMEOFFSET NULL,           -- límite de uso por minuto
        ChatEnVentana        INT NOT NULL DEFAULT 0,
        EstadoJson           NVARCHAR(MAX) NULL,            -- borrador y contexto de la conversación
        IdUsuarioEmisor      UNIQUEIDENTIFIER NULL,
        FechaCreacion        DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion   DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion      NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo               BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_OrquestadorEnlaces_Estado CHECK (EstadoJson IS NULL OR ISJSON(EstadoJson) = 1),
        CONSTRAINT FK_OrquestadorEnlaces_Usuario FOREIGN KEY (IdUsuario) REFERENCES sis.Usuarios(IdUsuario),
        CONSTRAINT FK_OrquestadorEnlaces_Emisor FOREIGN KEY (IdUsuarioEmisor) REFERENCES sis.Usuarios(IdUsuario)
    );
    CREATE UNIQUE INDEX UX_OrquestadorEnlaces_Token ON prc.OrquestadorEnlaces(TokenHash);
    CREATE INDEX IX_OrquestadorEnlaces_Usuario ON prc.OrquestadorEnlaces(IdUsuario, Activo);
END
GO

CREATE OR ALTER TRIGGER prc.trg_OrquestadorEnlaces_Updated ON prc.OrquestadorEnlaces AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.OrquestadorEnlaces t INNER JOIN inserted i ON t.IdOrquestadorEnlace = i.IdOrquestadorEnlace;
END;
GO

-- ------------------------------------------------------------
-- 2. MÓDULO /orquestador + permisos + roles
--    (sin al menos un permiso GET asignado a un rol, el módulo no aparece en el menú)
--    Solo administrador y Comprador: el enlace otorga poderes de Comprador sin contraseña.
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0004')
    INSERT INTO sis.ModulosRutas (IdModuloRuta, Nombre, Ruta, Endpoint, Icono, Orden, IdPadre, Habilitado)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0004', N'Orquestador', '/orquestador', '/api/orquestador', 'bot', 2, NULL, 1);
GO

IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0041')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0041', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0004', 'GET', N'Ver los enlaces del orquestador');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0042')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0042', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0004', 'POST', N'Generar enlaces del orquestador');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0043')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0043', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0004', 'DELETE', N'Revocar enlaces del orquestador');
GO

INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT r.IdRol, pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
CROSS JOIN (VALUES ('A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11'), ('E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55')) r(IdRol)
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0004'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp WHERE rp.IdRol = r.IdRol AND rp.IdPermisoAccion = pa.IdPermisoAccion);
GO
