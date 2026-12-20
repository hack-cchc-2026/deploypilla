SET XACT_ABORT ON;
BEGIN TRANSACTION;
IF OBJECT_ID('prc.ChatsAgente','U') IS NULL
BEGIN
    CREATE TABLE prc.ChatsAgente (
        IdChatAgente INT IDENTITY PRIMARY KEY,
        IdUsuario UNIQUEIDENTIFIER NOT NULL REFERENCES sis.Usuarios(IdUsuario),
        Titulo NVARCHAR(160) NOT NULL,
        FechaCreacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion NVARCHAR(100) NOT NULL,
        Activo BIT NOT NULL DEFAULT 1
    );
    CREATE INDEX IX_ChatsAgente_Usuario ON prc.ChatsAgente(IdUsuario,Activo,FechaActualizacion DESC);
END;
IF OBJECT_ID('prc.TurnosAgente','U') IS NULL
BEGIN
    CREATE TABLE prc.TurnosAgente (
        IdTurnoAgente INT IDENTITY PRIMARY KEY,
        IdChatAgente INT NOT NULL REFERENCES prc.ChatsAgente(IdChatAgente),
        Pregunta NVARCHAR(2000) NOT NULL,
        Respuesta NVARCHAR(MAX) NOT NULL,
        Contexto NVARCHAR(MAX) NOT NULL CHECK (ISJSON(Contexto)=1),
        FechaCreacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion NVARCHAR(100) NOT NULL,
        Activo BIT NOT NULL DEFAULT 1
    );
    CREATE INDEX IX_TurnosAgente_Chat ON prc.TurnosAgente(IdChatAgente,IdTurnoAgente);
END;
IF NOT EXISTS (SELECT 1 FROM sis.Roles WHERE Nombre=N'ObraSync-Agente')
    INSERT INTO sis.Roles(IdRol,Nombre,Descripcion) VALUES(NEWID(),N'ObraSync-Agente',N'Consultas al agente de ObraSync');
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE Ruta='/chat-agente')
    INSERT INTO sis.ModulosRutas(IdModuloRuta,Nombre,Ruta,Endpoint,Icono,Orden,Habilitado)
    VALUES(NEWID(),N'Chat con el agente','/chat-agente','/api/chat-agente','messages-square',6,1);
INSERT INTO sis.PermisosAcciones(IdPermisoAccion,IdModuloRuta,MetodoHttp,Descripcion)
SELECT NEWID(),m.IdModuloRuta,v.metodo,v.descripcion FROM sis.ModulosRutas m
CROSS JOIN (VALUES ('GET',N'Consultar chats propios'),('POST',N'Preguntar al agente')) v(metodo,descripcion)
WHERE m.Ruta='/chat-agente' AND NOT EXISTS (
    SELECT 1 FROM sis.PermisosAcciones a WHERE a.IdModuloRuta=m.IdModuloRuta AND a.MetodoHttp=v.metodo
);
INSERT INTO sis.RolesPermisos(IdRol,IdPermisoAccion)
SELECT r.IdRol,a.IdPermisoAccion FROM sis.Roles r CROSS JOIN sis.PermisosAcciones a
JOIN sis.ModulosRutas m ON m.IdModuloRuta=a.IdModuloRuta
WHERE r.Nombre=N'ObraSync-Agente' AND m.Ruta='/chat-agente' AND a.MetodoHttp IN ('GET','POST')
AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp WHERE rp.IdRol=r.IdRol AND rp.IdPermisoAccion=a.IdPermisoAccion);
COMMIT;
