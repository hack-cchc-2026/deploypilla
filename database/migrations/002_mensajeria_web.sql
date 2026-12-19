-- ============================================================
-- 002_mensajeria_web.sql — Canal web (chat interno), rol Proveedor y agente
-- Cambio OpenSpec: agregar-canal-web-mensajeria
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- ------------------------------------------------------------
-- 1. COLUMNAS NUEVAS
-- ------------------------------------------------------------
IF COL_LENGTH('prc.Conversaciones', 'Atencion') IS NULL
    ALTER TABLE prc.Conversaciones ADD Atencion VARCHAR(8) NOT NULL
        CONSTRAINT DF_Conversaciones_Atencion DEFAULT 'AGENTE';
GO
IF COL_LENGTH('prc.Conversaciones', 'IdUsuarioAtiende') IS NULL
    ALTER TABLE prc.Conversaciones ADD IdUsuarioAtiende UNIQUEIDENTIFIER NULL;
GO
IF COL_LENGTH('prc.Contactos', 'IdUsuario') IS NULL
    ALTER TABLE prc.Contactos ADD IdUsuario UNIQUEIDENTIFIER NULL;
GO
IF COL_LENGTH('prc.Mensajes', 'AgentePendiente') IS NULL
    ALTER TABLE prc.Mensajes ADD AgentePendiente BIT NOT NULL
        CONSTRAINT DF_Mensajes_AgentePendiente DEFAULT 0;
GO
IF COL_LENGTH('prc.Mensajes', 'IntentosAgente') IS NULL
    ALTER TABLE prc.Mensajes ADD IntentosAgente INT NOT NULL
        CONSTRAINT DF_Mensajes_IntentosAgente DEFAULT 0;
GO

-- ------------------------------------------------------------
-- 2. CHECKS, FK E ÍNDICES
-- ------------------------------------------------------------
IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_Conversaciones_Canal')
    ALTER TABLE prc.Conversaciones DROP CONSTRAINT CK_Conversaciones_Canal;
ALTER TABLE prc.Conversaciones ADD CONSTRAINT CK_Conversaciones_Canal
    CHECK (Canal IN ('EMAIL', 'TELEGRAM', 'WEB'));
GO
IF NOT EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_Conversaciones_Atencion')
    ALTER TABLE prc.Conversaciones ADD CONSTRAINT CK_Conversaciones_Atencion
        CHECK (Atencion IN ('AGENTE', 'PERSONA'));
GO
IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_EstadoSincronizacion_Canal')
    ALTER TABLE prc.EstadoSincronizacion DROP CONSTRAINT CK_EstadoSincronizacion_Canal;
ALTER TABLE prc.EstadoSincronizacion ADD CONSTRAINT CK_EstadoSincronizacion_Canal
    CHECK (Canal IN ('EMAIL', 'TELEGRAM', 'AGENTE'));
GO
IF NOT EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'FK_Contactos_Usuarios')
    ALTER TABLE prc.Contactos ADD CONSTRAINT FK_Contactos_Usuarios
        FOREIGN KEY (IdUsuario) REFERENCES sis.Usuarios(IdUsuario);
GO
IF NOT EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'FK_Conversaciones_UsuarioAtiende')
    ALTER TABLE prc.Conversaciones ADD CONSTRAINT FK_Conversaciones_UsuarioAtiende
        FOREIGN KEY (IdUsuarioAtiende) REFERENCES sis.Usuarios(IdUsuario);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'UX_Contactos_IdUsuario' AND object_id = OBJECT_ID('prc.Contactos'))
    CREATE UNIQUE INDEX UX_Contactos_IdUsuario
        ON prc.Contactos(IdUsuario) WHERE Activo = 1 AND IdUsuario IS NOT NULL;
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_Mensajes_AgentePendiente' AND object_id = OBJECT_ID('prc.Mensajes'))
    CREATE INDEX IX_Mensajes_AgentePendiente
        ON prc.Mensajes(AgentePendiente, FechaCreacion) WHERE AgentePendiente = 1;
GO

-- ------------------------------------------------------------
-- 3. ROL PROVEEDOR + MÓDULO /portal (solo para ese rol)
-- ------------------------------------------------------------
IF NOT EXISTS (SELECT 1 FROM sis.Roles WHERE IdRol = 'D0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A44')
    INSERT INTO sis.Roles (IdRol, Nombre, Descripcion)
    VALUES ('D0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A44', N'Proveedor',
            N'Usuario externo de un proveedor: solo accede al chat del portal');
GO
IF NOT EXISTS (SELECT 1 FROM sis.ModulosRutas WHERE IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0002')
    INSERT INTO sis.ModulosRutas (IdModuloRuta, Nombre, Ruta, Endpoint, Icono, Orden, IdPadre, Habilitado)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0002', N'Portal proveedor', '/portal', '/api/portal', 'message-square', 5, NULL, 1);
GO
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0021')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0021', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0002', 'GET', N'Ver su chat');
IF NOT EXISTS (SELECT 1 FROM sis.PermisosAcciones WHERE IdPermisoAccion = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0022')
    INSERT INTO sis.PermisosAcciones (IdPermisoAccion, IdModuloRuta, MetodoHttp, Descripcion)
    VALUES ('A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0022', 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0002', 'POST', N'Escribir en su chat');
GO
INSERT INTO sis.RolesPermisos (IdRol, IdPermisoAccion)
SELECT 'D0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A44', pa.IdPermisoAccion
FROM sis.PermisosAcciones pa
WHERE pa.IdModuloRuta = 'A5EEBC99-9C0B-4EF8-BB6D-6BB9BD3F0002'
  AND NOT EXISTS (SELECT 1 FROM sis.RolesPermisos rp
                  WHERE rp.IdRol = 'D0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A44'
                    AND rp.IdPermisoAccion = pa.IdPermisoAccion);
GO
