-- ============================================================
-- 008_obras.sql — Módulo `obras` (administración de obras y sus ventanas de entrega)
-- Cambio OpenSpec: agregar-modulo-obras
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

IF COL_LENGTH('prc.Obras', 'ResponsableRecepcion') IS NULL
    ALTER TABLE prc.Obras ADD ResponsableRecepcion NVARCHAR(150) NULL;
GO

-- ------------------------------------------------------------
-- Ventanas de entrega (horarios semanales de recepción de la obra).
-- Composición estricta de la obra: ON DELETE CASCADE; al editar se reemplazan completas.
-- ------------------------------------------------------------
IF OBJECT_ID('prc.ObrasVentanas', 'U') IS NULL
BEGIN
    CREATE TABLE prc.ObrasVentanas (
        IdObraVentana       INT IDENTITY(1,1) PRIMARY KEY,
        IdObra              INT NOT NULL,
        DiaSemana           TINYINT NOT NULL,           -- 1 = lunes … 7 = domingo
        HoraDesde           TIME(0) NOT NULL,
        HoraHasta           TIME(0) NOT NULL,
        FechaCreacion       DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion  DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion     NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo              BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_ObrasVentanas_Dia CHECK (DiaSemana BETWEEN 1 AND 7),
        CONSTRAINT CK_ObrasVentanas_Horas CHECK (HoraDesde < HoraHasta),
        CONSTRAINT FK_ObrasVentanas_Obras FOREIGN KEY (IdObra) REFERENCES prc.Obras(IdObra) ON DELETE CASCADE
    );
    CREATE UNIQUE INDEX UX_ObrasVentanas ON prc.ObrasVentanas(IdObra, DiaSemana, HoraDesde);
END
GO

CREATE OR ALTER TRIGGER prc.trg_ObrasVentanas_Updated ON prc.ObrasVentanas AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.ObrasVentanas t INNER JOIN inserted i ON t.IdObraVentana = i.IdObraVentana;
END;
GO

-- ------------------------------------------------------------
-- Módulo /obras + permisos + roles (administrador y Comprador)
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0006')
    INSERT INTO sis.ModulosRutas (IdModuloRuta, Nombre, Ruta, Endpoint, Icono, Orden, IdPadre, Habilitado)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0006', N'Obras', '/obras', '/api/obras', 'building-2', 4, NULL, 1);
GO

IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0061')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0061', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0006', 'GET', N'Ver obras y sus ventanas de entrega');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0062')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0062', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0006', 'POST', N'Crear obras');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0063')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0063', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0006', 'PUT', N'Editar obras y ventanas de entrega');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0064')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0064', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0006', 'DELETE', N'Dar de baja obras');
GO

INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT r.IdRol, pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
CROSS JOIN (VALUES ('A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11'), ('E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55')) r(IdRol)
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0006'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp WHERE rp.IdRol = r.IdRol AND rp.IdPermisoAccion = pa.IdPermisoAccion);
GO
