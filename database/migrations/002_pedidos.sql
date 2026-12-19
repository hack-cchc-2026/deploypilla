SET XACT_ABORT ON;
BEGIN TRANSACTION;
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE Ruta = '/pedidos')
    INSERT INTO sis.ModulosRutas (IdModuloRuta,Nombre,Ruta,Endpoint,Icono,Orden,IdPadre,Habilitado)
    VALUES (NEWID(),N'Mis pedidos','/pedidos','/api/pedidos','file-text',5,NULL,1);
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE Ruta = '/proveedores')
    INSERT INTO sis.ModulosRutas (IdModuloRuta,Nombre,Ruta,Endpoint,Icono,Orden,IdPadre,Habilitado)
    VALUES (NEWID(),N'Proveedores','/proveedores','/api/proveedores','users',6,NULL,1);
INSERT INTO sis.PermisosAcciones (IdPermisoAccion,IdModuloRuta,MetodoHttp,Descripcion)
SELECT NEWID(),m.IdModuloRuta,'GET',N'Consultar pedidos por proveedor'
FROM sis.ModulosRutas m WHERE m.Ruta IN ('/pedidos','/proveedores')
AND NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones p WHERE p.IdModuloRuta=m.IdModuloRuta AND p.MetodoHttp='GET');

INSERT INTO sis.RolesPermisos (IdRol,IdPermisoAccion)
SELECT r.IdRol,p.IdPermisoAccion FROM sis.Roles r
CROSS JOIN sis.PermisosAcciones p JOIN sis.ModulosRutas m ON m.IdModuloRuta=p.IdModuloRuta
WHERE m.Ruta IN ('/pedidos','/proveedores') AND p.MetodoHttp='GET'
AND r.IdRol IN ('A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11','B0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A22')
AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp WHERE rp.IdRol=r.IdRol AND rp.IdPermisoAccion=p.IdPermisoAccion);
COMMIT;
GO
