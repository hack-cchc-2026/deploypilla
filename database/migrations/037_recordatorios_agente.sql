SET XACT_ABORT ON;
SET QUOTED_IDENTIFIER ON;
SET ANSI_NULLS ON;
BEGIN TRANSACTION;
IF COL_LENGTH('prc.Mensajes','IdEventoAgente') IS NULL
    ALTER TABLE prc.Mensajes ADD
        IdEventoAgente INT NULL REFERENCES prc.PedidosEventos(IdPedidoEvento),
        NumeroRecordatorio INT NULL,
        DestinatarioAgente NVARCHAR(64) NULL,
        CorreoAgente NVARCHAR(320) NULL,
        RespondidoEn DATETIMEOFFSET NULL;
GO
IF OBJECT_ID('prc.CK_Mensajes_Seguimiento','C') IS NULL
BEGIN
    ALTER TABLE prc.Mensajes DROP CONSTRAINT CK_Mensajes_Destino;
    ALTER TABLE prc.Mensajes ADD CONSTRAINT CK_Mensajes_Destino CHECK (
        (IdConversacion IS NOT NULL AND IdEnlaceRecepcion IS NULL AND NumeroRecordatorio IS NULL)
        OR (IdConversacion IS NULL AND IdEnlaceRecepcion IS NOT NULL AND Direccion='SALIENTE' AND NumeroRecordatorio IS NULL)
        OR (IdConversacion IS NULL AND IdEnlaceRecepcion IS NULL AND NumeroRecordatorio IS NOT NULL AND Direccion='SALIENTE')
    );
    ALTER TABLE prc.Mensajes ADD CONSTRAINT CK_Mensajes_Seguimiento CHECK (
        (NumeroRecordatorio IS NULL OR (NumeroRecordatorio BETWEEN 1 AND 10 AND IdEventoAgente IS NOT NULL AND DestinatarioAgente IS NOT NULL))
        AND (IdEventoAgente IS NULL OR CorreoAgente IS NOT NULL)
    );
    CREATE UNIQUE INDEX UX_Mensajes_Recordatorio ON prc.Mensajes(IdEventoAgente,NumeroRecordatorio)
        WHERE NumeroRecordatorio IS NOT NULL AND Activo=1;
    CREATE INDEX IX_Mensajes_EventoAgente ON prc.Mensajes(IdEventoAgente) WHERE IdEventoAgente IS NOT NULL;
END;
COMMIT;
GO
