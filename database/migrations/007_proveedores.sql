-- ============================================================
-- 007_proveedores.sql — Módulo `proveedores` (administración de proveedores y su ficha)
-- Cambio OpenSpec: agregar-modulo-proveedores
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- ------------------------------------------------------------
-- 1. FICHA DEL PROVEEDOR (columnas nuevas en prc.Contactos: el proveedor sigue siendo un contacto)
-- ------------------------------------------------------------
IF COL_LENGTH('prc.Contactos', 'Rut') IS NULL                ALTER TABLE prc.Contactos ADD Rut NVARCHAR(12) NULL;
IF COL_LENGTH('prc.Contactos', 'Telefono') IS NULL           ALTER TABLE prc.Contactos ADD Telefono NVARCHAR(30) NULL;
IF COL_LENGTH('prc.Contactos', 'Direccion') IS NULL          ALTER TABLE prc.Contactos ADD Direccion NVARCHAR(250) NULL;
IF COL_LENGTH('prc.Contactos', 'Rubro') IS NULL              ALTER TABLE prc.Contactos ADD Rubro NVARCHAR(150) NULL;
IF COL_LENGTH('prc.Contactos', 'CondicionPagoDias') IS NULL  ALTER TABLE prc.Contactos ADD CondicionPagoDias INT NULL;
IF COL_LENGTH('prc.Contactos', 'PlazoEntregaDias') IS NULL   ALTER TABLE prc.Contactos ADD PlazoEntregaDias INT NULL;
IF COL_LENGTH('prc.Contactos', 'Notas') IS NULL              ALTER TABLE prc.Contactos ADD Notas NVARCHAR(1000) NULL;
GO

IF NOT EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_Contactos_Dias')
    ALTER TABLE prc.Contactos ADD CONSTRAINT CK_Contactos_Dias CHECK (
        (CondicionPagoDias IS NULL OR CondicionPagoDias BETWEEN 0 AND 365) AND
        (PlazoEntregaDias IS NULL OR PlazoEntregaDias BETWEEN 0 AND 365));
GO

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_Contactos_Rut' AND object_id = OBJECT_ID('prc.Contactos'))
    CREATE UNIQUE INDEX UX_Contactos_Rut ON prc.Contactos(Rut) WHERE Activo = 1 AND Rut IS NOT NULL;
GO

-- ------------------------------------------------------------
-- 2. MÓDULO /proveedores + permisos + roles
--    (sin al menos un permiso GET asignado a un rol, el módulo no aparece en el menú)
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0005')
    INSERT INTO sis.ModulosRutas (IdModuloRuta, Nombre, Ruta, Endpoint, Icono, Orden, IdPadre, Habilitado)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0005', N'Proveedores', '/proveedores', '/api/proveedores', 'truck', 3, NULL, 1);
GO

IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0051')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0051', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0005', 'GET', N'Ver proveedores');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0052')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0052', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0005', 'POST', N'Crear proveedores');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0053')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0053', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0005', 'PUT', N'Editar proveedores');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0054')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0054', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0005', 'DELETE', N'Dar de baja proveedores');
GO

INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT r.IdRol, pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
CROSS JOIN (VALUES ('A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11'), ('E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55')) r(IdRol)
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0005'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp WHERE rp.IdRol = r.IdRol AND rp.IdPermisoAccion = pa.IdPermisoAccion);
GO
