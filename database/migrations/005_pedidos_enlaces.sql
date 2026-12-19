-- ============================================================
-- 005_pedidos_enlaces.sql — Orquestador por enlace (check / chat / voz) del módulo `pedidos`
-- Cambio OpenSpec: agregar-orquestador-enlaces
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- ------------------------------------------------------------
-- 1. ENLACES DE ACCIÓN (credencial temporal por pedido y persona)
--    Solo se guarda el HASH del token: el enlace en claro se muestra una única vez.
-- ------------------------------------------------------------
IF OBJECT_ID('prc.PedidosEnlaces', 'U') IS NULL
BEGIN
    CREATE TABLE prc.PedidosEnlaces (
        IdPedidoEnlace       INT IDENTITY(1,1) PRIMARY KEY,
        IdOrdenCompra        INT NOT NULL,
        IdUsuario            UNIQUEIDENTIFIER NOT NULL,     -- persona que actúa con el enlace
        TokenHash            CHAR(64) NOT NULL,             -- SHA-256 del token (nunca el token)
        ExpiraEn             DATETIMEOFFSET NOT NULL,
        RevocadoEn           DATETIMEOFFSET NULL,
        UltimoUsoEn          DATETIMEOFFSET NULL,
        Usos                 INT NOT NULL DEFAULT 0,
        ChatVentanaInicio    DATETIMEOFFSET NULL,           -- límite de uso del chat por minuto
        ChatEnVentana        INT NOT NULL DEFAULT 0,
        IdUsuarioEmisor      UNIQUEIDENTIFIER NULL,         -- quién generó el enlace (NULL = sistema)
        FechaCreacion        DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion   DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion      NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo               BIT NOT NULL DEFAULT 1,
        CONSTRAINT FK_PedidosEnlaces_OrdenesCompra FOREIGN KEY (IdOrdenCompra)
            REFERENCES prc.OrdenesCompra(IdOrdenCompra),
        CONSTRAINT FK_PedidosEnlaces_Usuario FOREIGN KEY (IdUsuario) REFERENCES sis.Usuarios(IdUsuario),
        CONSTRAINT FK_PedidosEnlaces_Emisor FOREIGN KEY (IdUsuarioEmisor) REFERENCES sis.Usuarios(IdUsuario)
    );
    CREATE UNIQUE INDEX UX_PedidosEnlaces_Token ON prc.PedidosEnlaces(TokenHash);
    CREATE INDEX IX_PedidosEnlaces_Orden ON prc.PedidosEnlaces(IdOrdenCompra, IdUsuario);
END
GO

CREATE OR ALTER TRIGGER prc.trg_PedidosEnlaces_Updated ON prc.PedidosEnlaces AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.PedidosEnlaces t INNER JOIN inserted i ON t.IdPedidoEnlace = i.IdPedidoEnlace;
END;
GO

-- ------------------------------------------------------------
-- 2. CANALES NUEVOS EN EL REGISTRO DE EVENTOS
--    ENLACE = botón de check desde el enlace; VOZ = propuesta confirmada por el chat de voz
-- ------------------------------------------------------------
IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_PedidosEventos_Canal')
    ALTER TABLE prc.PedidosEventos DROP CONSTRAINT CK_PedidosEventos_Canal;
ALTER TABLE prc.PedidosEventos ADD CONSTRAINT CK_PedidosEventos_Canal CHECK (CanalOrigen IN
    ('WEB','API','CORREO','TELEGRAM','AGENTE_IA','SISTEMA','ENLACE','VOZ'));
GO
