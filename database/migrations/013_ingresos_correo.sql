-- ============================================================
-- 013_ingresos_correo.sql — Órdenes de compra recibidas por correo (el sistema va en copia)
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- Un registro por correo procesado: evita reprocesar el mismo Message-ID y deja trazabilidad del resultado.
IF OBJECT_ID('prc.IngresosCorreo', 'U') IS NULL
BEGIN
    CREATE TABLE prc.IngresosCorreo (
        IdIngresoCorreo      INT IDENTITY(1,1) PRIMARY KEY,
        MessageId            NVARCHAR(300) NOT NULL,        -- Message-ID del correo (único: un correo se procesa una vez)
        IdUsuario            UNIQUEIDENTIFIER NULL,         -- emisor interno que lo envió
        Asunto               NVARCHAR(200) NULL,
        Estado               VARCHAR(12) NOT NULL,          -- CREADA | INCOMPLETA | IGNORADA | ERROR
        IdOrdenCompra        INT NULL,
        Detalle              NVARCHAR(1000) NULL,           -- lo que faltaba o el motivo
        FechaCreacion        DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion   DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion      NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo               BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_IngresosCorreo_Estado CHECK (Estado IN ('CREADA', 'INCOMPLETA', 'IGNORADA', 'ERROR')),
        CONSTRAINT FK_IngresosCorreo_Usuario FOREIGN KEY (IdUsuario) REFERENCES sis.Usuarios(IdUsuario),
        CONSTRAINT FK_IngresosCorreo_Orden FOREIGN KEY (IdOrdenCompra) REFERENCES prc.OrdenesCompra(IdOrdenCompra)
    );
    CREATE UNIQUE INDEX UX_IngresosCorreo_MessageId ON prc.IngresosCorreo(MessageId);
    CREATE INDEX IX_IngresosCorreo_Usuario ON prc.IngresosCorreo(IdUsuario, FechaCreacion);
END
GO

CREATE OR ALTER TRIGGER prc.trg_IngresosCorreo_Updated ON prc.IngresosCorreo AFTER UPDATE AS
BEGIN
    SET NOCOUNT ON;
    UPDATE t SET FechaActualizacion = SYSDATETIMEOFFSET()
    FROM prc.IngresosCorreo t INNER JOIN inserted i ON t.IdIngresoCorreo = i.IdIngresoCorreo;
END
GO
