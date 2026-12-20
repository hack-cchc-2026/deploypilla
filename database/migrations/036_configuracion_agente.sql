SET XACT_ABORT ON;
SET QUOTED_IDENTIFIER ON;
SET ANSI_NULLS ON;
BEGIN TRANSACTION;
IF OBJECT_ID('sis.ConfiguracionesAgente','U') IS NULL
BEGIN
    CREATE TABLE sis.ConfiguracionesAgente (
        IdConfiguracionAgente UNIQUEIDENTIFIER PRIMARY KEY DEFAULT NEWID(),
        Habilitado BIT NOT NULL DEFAULT 0,
        IntervaloMinutos INT NOT NULL DEFAULT 180 CHECK (IntervaloMinutos BETWEEN 5 AND 10080),
        MaximoReenvios INT NOT NULL DEFAULT 2 CHECK (MaximoReenvios BETWEEN 1 AND 10),
        PrimeraActivacion DATETIMEOFFSET NULL,
        FechaCreacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion NVARCHAR(100) NOT NULL DEFAULT N'SISTEMA',
        Activo BIT NOT NULL DEFAULT 1
    );
    CREATE UNIQUE INDEX UX_ConfiguracionAgente_Activa ON sis.ConfiguracionesAgente(Activo) WHERE Activo=1;
    INSERT INTO sis.ConfiguracionesAgente DEFAULT VALUES;
END;
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE Ruta='/admin/agente')
    INSERT INTO sis.ModulosRutas (IdModuloRuta,Nombre,Ruta,Endpoint,Icono,Orden,IdPadre,Habilitado)
    SELECT NEWID(),N'Configuración del agente','/admin/agente','/api/admin/agente','bot',4,IdPadre,1
    FROM sis.ModulosRutas WHERE Ruta='/admin/usuarios';

INSERT INTO sis.PermisosAcciones (IdPermisoAccion,IdModuloRuta,MetodoHttp,Descripcion)
SELECT NEWID(),m.IdModuloRuta,v.metodo,v.descripcion
FROM sis.ModulosRutas m CROSS JOIN (VALUES ('GET',N'Consultar configuración del agente'),('PUT',N'Configurar recordatorios')) v(metodo,descripcion)
WHERE m.Ruta='/admin/agente' AND NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones a WHERE a.IdModuloRuta=m.IdModuloRuta AND a.MetodoHttp=v.metodo);
INSERT INTO sis.RolesPermisos (IdRol,IdPermisoAccion)
SELECT r.IdRol,a.IdPermisoAccion FROM sis.Roles r CROSS JOIN sis.PermisosAcciones a
JOIN sis.ModulosRutas m ON m.IdModuloRuta=a.IdModuloRuta
WHERE r.Nombre='admin' AND m.Ruta='/admin/agente' AND a.MetodoHttp IN ('GET','PUT')
AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos p WHERE p.IdRol=r.IdRol AND p.IdPermisoAccion=a.IdPermisoAccion);
COMMIT;
