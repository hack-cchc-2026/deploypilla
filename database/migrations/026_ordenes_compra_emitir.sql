-- ============================================================
-- 026_ordenes_compra_emitir.sql — Emisión de OC desde el módulo
-- `ordenes-compra` (permiso POST; el servicio exige además el actor EMISOR)
-- Cambio OpenSpec: agregar-emision-oc
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0072')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0072', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0007', 'POST', N'Emitir una orden de compra (nace en borrador)');
GO

-- Solo los roles que pueden emitir OC (actor EMISOR en PedidosService): admin y Comprador.
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT r.IdRol, pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
CROSS JOIN (VALUES
    ('A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11'), -- admin
    ('E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55')  -- Comprador
) r(IdRol)
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0007' AND pa.MetodoHttp = 'POST'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp
                  WHERE rp.IdRol = r.IdRol AND rp.IdPermisoAccion = pa.IdPermisoAccion);
GO
