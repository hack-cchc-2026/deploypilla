-- ============================================================
-- 027_ordenes_compra_permisos_post.sql — Corrige el alcance del
-- permiso POST de `ordenes-compra`: solo roles emisores de OC
-- (admin y Comprador). Las concesiones hechas por fuera de la
-- migración 026 (p. ej. desde la matriz de Roles) se revocan.
-- En este módulo POST solo significa "emitir OC"; el servicio
-- exige además el actor EMISOR, así que otros roles no obtienen
-- ninguna capacidad con el permiso.
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

DELETE rp
FROM sis.RolesPermisos rp
JOIN sis.PermisosAcciones pa ON pa.IdPermisoAccion = rp.IdPermisoAccion
JOIN sis.Roles r ON r.IdRol = rp.IdRol
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0007'  -- /ordenes-compra
  AND pa.MetodoHttp = 'POST'
  AND r.Nombre NOT IN ('admin', 'Comprador');
GO
