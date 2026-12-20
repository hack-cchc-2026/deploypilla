-- ============================================================
-- 028_guias_despacho.sql — Módulo `guias-despacho` (revisión de las
-- guías de despacho recibidas del proveedor, en formato estándar
-- imprimible con huella de integridad del PDF original)
-- Cambio OpenSpec: agregar-modulo-guias-despacho
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- Sin tablas nuevas: el módulo es de solo lectura sobre
-- prc.DocumentosCorreo (Tipo='GUIA') + prc.CorreosAI + prc.OrdenesCompra.
-- ============================================================

-- ------------------------------------------------------------
-- Módulo /guias-despacho + permiso GET
-- (sin al menos un permiso GET asignado a un rol, el módulo no aparece en el menú)
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0008')
    INSERT INTO sis.ModulosRutas (IdModuloRuta, Nombre, Ruta, Endpoint, Icono, Orden, IdPadre, Habilitado)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0008', N'Guías de despacho', '/guias-despacho', '/api/guias-despacho', 'truck', 7, NULL, 1);
GO

IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0081')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0081', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0008', 'GET', N'Revisar las guías de despacho recibidas y su documento');
GO

-- Mismos roles que tienen GET en /pedidos:
-- admin, operador, auditor, Comprador, Aprobador, Proveedor, Repartidor, Recepcionista.
-- Qué guía puede ver cada uno lo decide la visibilidad por fila de la OC asociada.
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT r.IdRol, pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
CROSS JOIN (VALUES
    ('A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11'), -- admin
    ('B0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A22'), -- operador
    ('C0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A33'), -- auditor
    ('E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55'), -- Comprador
    ('E2EEBC99-9C0B-4EF8-BB6D-6BB9BD380A56'), -- Aprobador
    ('D0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A44'), -- Proveedor
    ('E3EEBC99-9C0B-4EF8-BB6D-6BB9BD380A57'), -- Repartidor
    ('E4EEBC99-9C0B-4EF8-BB6D-6BB9BD380A58')  -- Recepcionista
) r(IdRol)
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0008'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp
                  WHERE rp.IdRol = r.IdRol AND rp.IdPermisoAccion = pa.IdPermisoAccion);
GO
