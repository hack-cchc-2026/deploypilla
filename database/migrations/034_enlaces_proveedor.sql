SET XACT_ABORT ON;
BEGIN TRANSACTION;
IF COL_LENGTH(N'prc.PedidosEnlaces', N'IdContacto') IS NULL
BEGIN
    ALTER TABLE prc.PedidosEnlaces DROP CONSTRAINT CK_PedidosEnlaces_Proposito;
    ALTER TABLE prc.PedidosEnlaces ALTER COLUMN IdUsuario UNIQUEIDENTIFIER NULL;
    ALTER TABLE prc.PedidosEnlaces ADD
        IdContacto INT NULL REFERENCES prc.Contactos(IdContacto),
        CorreoDestino NVARCHAR(320) NULL,
        IdEventoEntrega INT NULL REFERENCES prc.PedidosEventos(IdPedidoEvento);
END;
GO
IF OBJECT_ID(N'prc.CK_PedidosEnlaces_Proposito', N'C') IS NULL
    ALTER TABLE prc.PedidosEnlaces ADD CONSTRAINT CK_PedidosEnlaces_Proposito CHECK (
        (Proposito = N'GENERAL' AND IdUsuario IS NOT NULL)
        OR (Proposito = N'PROVEEDOR' AND IdContacto IS NOT NULL AND CorreoDestino IS NOT NULL AND IdUsuario IS NULL)
        OR (Proposito = N'INICIO_DESPACHO' AND (IdUsuario IS NOT NULL OR IdEventoEntrega IS NOT NULL))
    );
COMMIT;
GO
