SET XACT_ABORT ON;
SET QUOTED_IDENTIFIER ON;
SET ANSI_NULLS ON;
BEGIN TRANSACTION;
IF COL_LENGTH(N'prc.PedidosEnlaces', N'IdEventoSalida') IS NULL
BEGIN
    ALTER TABLE prc.PedidosEnlaces ADD IdEventoSalida INT NULL REFERENCES prc.PedidosEventos(IdPedidoEvento);
END;
GO
IF OBJECT_ID(N'prc.CK_Enlaces_Recepcion', N'C') IS NULL
BEGIN
    ALTER TABLE prc.PedidosEnlaces ADD CONSTRAINT CK_Enlaces_Recepcion CHECK
        (IdEventoSalida IS NULL OR (Proposito = N'GENERAL' AND IdUsuario IS NOT NULL AND CorreoDestino IS NOT NULL));
    CREATE UNIQUE INDEX UX_Enlaces_EventoSalida ON prc.PedidosEnlaces(IdEventoSalida) WHERE IdEventoSalida IS NOT NULL;
END;
-- Un aviso interno usa la misma cola SMTP sin crear una conversación de proveedor.
IF COL_LENGTH(N'prc.Mensajes', N'IdEnlaceRecepcion') IS NULL
BEGIN
    ALTER TABLE prc.Mensajes ALTER COLUMN IdConversacion INT NULL;
    ALTER TABLE prc.Mensajes ADD IdEnlaceRecepcion INT NULL REFERENCES prc.PedidosEnlaces(IdPedidoEnlace);
END;
GO
IF OBJECT_ID(N'prc.CK_Mensajes_Destino', N'C') IS NULL
BEGIN
    ALTER TABLE prc.Mensajes ADD CONSTRAINT CK_Mensajes_Destino CHECK (
        (IdConversacion IS NOT NULL AND IdEnlaceRecepcion IS NULL)
        OR (IdConversacion IS NULL AND IdEnlaceRecepcion IS NOT NULL AND Direccion = 'SALIENTE')
    );
    CREATE UNIQUE INDEX UX_Mensajes_Recepcion ON prc.Mensajes(IdEnlaceRecepcion) WHERE IdEnlaceRecepcion IS NOT NULL;
END;
COMMIT;
GO
