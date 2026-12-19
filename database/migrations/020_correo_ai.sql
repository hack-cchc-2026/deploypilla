SET XACT_ABORT ON;
BEGIN TRANSACTION;
IF OBJECT_ID('prc.CorreosAI','U') IS NULL
BEGIN
 CREATE TABLE prc.CorreosAI (
 IdCorreoAI INT IDENTITY PRIMARY KEY, Mensaje CHAR(64) NOT NULL UNIQUE,
 Hilo CHAR(64) NOT NULL, Remitente NVARCHAR(320) NOT NULL, Asunto NVARCHAR(400) NOT NULL,
 Estado VARCHAR(16) NOT NULL, Motivo NVARCHAR(500) NULL, Datos NVARCHAR(MAX) NOT NULL,
 IdOrdenCompra INT NULL REFERENCES prc.OrdenesCompra(IdOrdenCompra),
 FechaCreacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
 FechaActualizacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
 UsuarioCreacion NVARCHAR(150) NOT NULL DEFAULT 'correo-ai', Activo BIT NOT NULL DEFAULT 1);
 CREATE INDEX IX_CorreosAI_Hilo ON prc.CorreosAI(Hilo, Estado);
 CREATE TABLE prc.DocumentosCorreo (
 IdDocumentoCorreo INT IDENTITY PRIMARY KEY, IdCorreoAI INT NOT NULL REFERENCES prc.CorreosAI(IdCorreoAI),
 IdOrdenCompra INT NOT NULL REFERENCES prc.OrdenesCompra(IdOrdenCompra),
 Tipo VARCHAR(12) NOT NULL, Folio NVARCHAR(80) NOT NULL, Huella CHAR(64) NOT NULL,
 FechaCreacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
 FechaActualizacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
 UsuarioCreacion NVARCHAR(150) NOT NULL DEFAULT 'correo-ai', Activo BIT NOT NULL DEFAULT 1,
 UNIQUE(IdOrdenCompra,Tipo,Folio), UNIQUE(IdOrdenCompra,Huella,Tipo));
END;
IF NOT EXISTS(SELECT 1 FROM sis.ModulosRutas WHERE Ruta='/correo-ai')
 INSERT sis.ModulosRutas(IdModuloRuta,Nombre,Ruta,Endpoint,Icono,Orden,Habilitado)
 VALUES(NEWID(),N'Correo y revisión','/correo-ai','/api/correo-ai','mail',12,1);
INSERT sis.PermisosAcciones(IdPermisoAccion,IdModuloRuta,MetodoHttp,Descripcion)
 SELECT NEWID(),m.IdModuloRuta,v.metodo,N'Revisar correos de compras'
 FROM sis.ModulosRutas m CROSS JOIN (VALUES ('GET'),('POST')) v(metodo)
 WHERE m.Ruta='/correo-ai' AND NOT EXISTS(SELECT 1 FROM sis.PermisosAcciones p WHERE p.IdModuloRuta=m.IdModuloRuta AND p.MetodoHttp=v.metodo);
INSERT sis.RolesPermisos(IdRol,IdPermisoAccion)
 SELECT r.IdRol,p.IdPermisoAccion FROM sis.PermisosAcciones p JOIN sis.ModulosRutas m ON m.IdModuloRuta=p.IdModuloRuta
 CROSS JOIN sis.Roles r WHERE m.Ruta='/correo-ai' AND r.Nombre='admin'
 AND NOT EXISTS(SELECT 1 FROM sis.RolesPermisos x WHERE x.IdRol=r.IdRol AND x.IdPermisoAccion=p.IdPermisoAccion);
COMMIT;
GO
