-- ============================================================
-- 029_adjuntos_correo.sql — Almacena los adjuntos (binario) de los
-- correos recibidos por ambos pipelines: agente Gmail (CorreosAI),
-- ingreso de OC por IMAP (IngresosCorreo) y conversación (Mensajes).
-- Cambio OpenSpec: almacenar-adjuntos-correo
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

IF OBJECT_ID('prc.AdjuntosCorreo', 'U') IS NULL
BEGIN
    CREATE TABLE prc.AdjuntosCorreo (
        IdAdjuntoCorreo   INT IDENTITY(1,1) PRIMARY KEY,
        IdCorreoAI        INT NULL,
        IdIngresoCorreo   INT NULL,
        IdMensaje         INT NULL,
        IdOrdenCompra     INT NULL,                  -- copia para la visibilidad por fila
        NombreArchivo     NVARCHAR(200) NOT NULL,
        ContentType       VARCHAR(80) NOT NULL,
        TamanoBytes       INT NOT NULL,
        Hash              CHAR(64) NOT NULL,          -- SHA-256 del contenido (= DocumentosCorreo.Huella si es documento de la OC)
        Contenido         VARBINARY(MAX) NOT NULL,
        FechaCreacion     DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion   NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo            BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_AdjuntosCorreo_Padre CHECK (
            (CASE WHEN IdCorreoAI IS NULL THEN 0 ELSE 1 END
           + CASE WHEN IdIngresoCorreo IS NULL THEN 0 ELSE 1 END
           + CASE WHEN IdMensaje IS NULL THEN 0 ELSE 1 END) = 1),
        CONSTRAINT FK_AdjuntosCorreo_CorreoAI FOREIGN KEY (IdCorreoAI) REFERENCES prc.CorreosAI(IdCorreoAI),
        CONSTRAINT FK_AdjuntosCorreo_Ingreso FOREIGN KEY (IdIngresoCorreo) REFERENCES prc.IngresosCorreo(IdIngresoCorreo),
        CONSTRAINT FK_AdjuntosCorreo_Mensaje FOREIGN KEY (IdMensaje) REFERENCES prc.Mensajes(IdMensaje),
        CONSTRAINT FK_AdjuntosCorreo_Orden FOREIGN KEY (IdOrdenCompra) REFERENCES prc.OrdenesCompra(IdOrdenCompra)
    );
END
GO

-- Los índices filtrados exigen QUOTED_IDENTIFIER y ANSI_NULLS en ON al crearse.
SET QUOTED_IDENTIFIER ON;
SET ANSI_NULLS ON;
GO

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_AdjuntosCorreo_Hash' AND object_id = OBJECT_ID('prc.AdjuntosCorreo'))
    CREATE INDEX IX_AdjuntosCorreo_Hash    ON prc.AdjuntosCorreo(Hash) WHERE Activo = 1;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_AdjuntosCorreo_OC' AND object_id = OBJECT_ID('prc.AdjuntosCorreo'))
    CREATE INDEX IX_AdjuntosCorreo_OC      ON prc.AdjuntosCorreo(IdOrdenCompra) WHERE IdOrdenCompra IS NOT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_AdjuntosCorreo_Correo' AND object_id = OBJECT_ID('prc.AdjuntosCorreo'))
    CREATE INDEX IX_AdjuntosCorreo_Correo  ON prc.AdjuntosCorreo(IdCorreoAI) WHERE IdCorreoAI IS NOT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_AdjuntosCorreo_Ingreso' AND object_id = OBJECT_ID('prc.AdjuntosCorreo'))
    CREATE INDEX IX_AdjuntosCorreo_Ingreso ON prc.AdjuntosCorreo(IdIngresoCorreo) WHERE IdIngresoCorreo IS NOT NULL;
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_AdjuntosCorreo_Mensaje' AND object_id = OBJECT_ID('prc.AdjuntosCorreo'))
    CREATE INDEX IX_AdjuntosCorreo_Mensaje ON prc.AdjuntosCorreo(IdMensaje) WHERE IdMensaje IS NOT NULL;
GO
