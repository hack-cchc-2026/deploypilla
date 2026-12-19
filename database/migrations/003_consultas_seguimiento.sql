-- ============================================================
-- 003_consultas_seguimiento.sql — Consultas de seguimiento por correo (prototipo)
-- Cambio OpenSpec: agregar-consultas-seguimiento  (módulo mensajeria)
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

IF COL_LENGTH('prc.Mensajes', 'CuerpoHtml') IS NULL
    ALTER TABLE prc.Mensajes ADD CuerpoHtml NVARCHAR(MAX) NULL;
GO

IF OBJECT_ID('prc.ConsultasSeguimiento', 'U') IS NULL
BEGIN
    CREATE TABLE prc.ConsultasSeguimiento (
        IdConsulta          INT IDENTITY(1,1) PRIMARY KEY,
        IdContacto          INT NOT NULL,
        IdConversacion      INT NULL,
        IdMensaje           INT NULL,
        Referencia          NVARCHAR(100) NOT NULL,
        Preguntas           NVARCHAR(200) NOT NULL,   -- JSON: ["PREPARADO","DESPACHADO"]
        Nota                NVARCHAR(500) NULL,
        Respuestas          NVARCHAR(500) NULL,       -- JSON: {"PREPARADO":true,...}
        Comentario          NVARCHAR(500) NULL,
        Estado              VARCHAR(10) NOT NULL DEFAULT 'PENDIENTE',
        TokenHash           CHAR(64) NOT NULL,
        VenceEn             DATETIMEOFFSET NOT NULL,
        RespondidaEn        DATETIMEOFFSET NULL,
        FechaCreacion       DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        FechaActualizacion  DATETIMEOFFSET NOT NULL DEFAULT SYSDATETIMEOFFSET(),
        UsuarioCreacion     NVARCHAR(150) NOT NULL DEFAULT 'SYSTEM',
        Activo              BIT NOT NULL DEFAULT 1,
        CONSTRAINT CK_Consultas_Estado CHECK (Estado IN ('PENDIENTE', 'RESPONDIDA')),
        CONSTRAINT FK_Consultas_Contactos FOREIGN KEY (IdContacto) REFERENCES prc.Contactos(IdContacto),
        CONSTRAINT FK_Consultas_Conversaciones FOREIGN KEY (IdConversacion) REFERENCES prc.Conversaciones(IdConversacion),
        CONSTRAINT FK_Consultas_Mensajes FOREIGN KEY (IdMensaje) REFERENCES prc.Mensajes(IdMensaje)
    );
    CREATE UNIQUE INDEX UX_Consultas_TokenHash ON prc.ConsultasSeguimiento(TokenHash);
    CREATE INDEX IX_Consultas_Contacto ON prc.ConsultasSeguimiento(IdContacto, FechaCreacion);
END
GO
