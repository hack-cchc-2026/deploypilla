-- ============================================================
-- 025_ordenes_compra.sql — Módulo `ordenes-compra` (documento imprimible
-- de la OC conforme al estándar mínimo CChC-Gemines 2026 cap. 19)
-- Cambio OpenSpec: agregar-modulo-ordenes-compra
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- Sin tablas nuevas: el módulo es de solo lectura sobre prc.OrdenesCompra.
-- ============================================================

-- ------------------------------------------------------------
-- Módulo /ordenes-compra + permiso GET
-- (sin al menos un permiso GET asignado a un rol, el módulo no aparece en el menú)
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0007')
    INSERT INTO sis.ModulosRutas (IdModuloRuta, Nombre, Ruta, Endpoint, Icono, Orden, IdPadre, Habilitado)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0007', N'Órdenes de compra', '/ordenes-compra', '/api/ordenes-compra', 'file-text', 6, NULL, 1);
GO

IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0071')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0071', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0007', 'GET', N'Ver el listado y el documento imprimible de la OC');
GO

-- Mismos roles que tienen GET en /pedidos:
-- admin, operador, auditor, Comprador, Aprobador, Proveedor, Repartidor, Recepcionista.
-- Qué OC puede ver cada uno lo decide la visibilidad por fila en el backend.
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
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0007'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp
                  WHERE rp.IdRol = r.IdRol AND rp.IdPermisoAccion = pa.IdPermisoAccion);
GO
