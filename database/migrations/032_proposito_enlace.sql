IF COL_LENGTH('prc.PedidosEnlaces', 'Proposito') IS NULL
    ALTER TABLE prc.PedidosEnlaces ADD Proposito NVARCHAR(20) NOT NULL
        CONSTRAINT DF_PedidosEnlaces_Proposito DEFAULT N'GENERAL'
        CONSTRAINT CK_PedidosEnlaces_Proposito CHECK (Proposito IN (N'GENERAL', N'INICIO_DESPACHO'));
