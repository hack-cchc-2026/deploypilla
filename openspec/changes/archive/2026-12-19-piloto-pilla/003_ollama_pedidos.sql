SET XACT_ABORT ON;
BEGIN TRANSACTION;
INSERT INTO sis.PermisosAcciones (IdPermisoAccion,IdModuloRuta,MetodoHttp,Descripcion)
SELECT NEWID(),m.IdModuloRuta,'POST',N'Consultar pedidos con Ollama'
FROM sis.ModulosRutas m WHERE m.Ruta='/pedidos'
AND NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones p WHERE p.IdModuloRuta=m.IdModuloRuta AND p.MetodoHttp='POST');

INSERT INTO sis.RolesPermisos (IdRol,IdPermisoAccion)
SELECT r.IdRol,p.IdPermisoAccion FROM sis.Roles r
CROSS JOIN sis.PermisosAcciones p JOIN sis.ModulosRutas m ON m.IdModuloRuta=p.IdModuloRuta
WHERE m.Ruta='/pedidos' AND p.MetodoHttp='POST'
AND r.IdRol IN ('A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11','B0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A22')
AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp WHERE rp.IdRol=r.IdRol AND rp.IdPermisoAccion=p.IdPermisoAccion);
COMMIT;
GO
