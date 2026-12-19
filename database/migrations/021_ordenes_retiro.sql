-- ============================================================
-- 021_ordenes_retiro.sql — Una orden de compra con varias órdenes de retiro
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- Un retiro es una fila de prc.OrdenesCompra con Tipo = 'RETIRO' y su orden de compra en IdOrdenCompraPadre.
-- ============================================================

IF COL_LENGTH('prc.OrdenesCompra', 'Tipo') IS NULL
BEGIN
    ALTER TABLE prc.OrdenesCompra ADD Tipo VARCHAR(10) NOT NULL CONSTRAINT DF_OrdenesCompra_Tipo DEFAULT 'COMPRA';
END
GO

IF COL_LENGTH('prc.OrdenesCompra', 'IdOrdenCompraPadre') IS NULL
BEGIN
    ALTER TABLE prc.OrdenesCompra ADD IdOrdenCompraPadre INT NULL;
END
GO

IF COL_LENGTH('prc.OrdenesCompra', 'MotivoCierre') IS NULL
BEGIN
    ALTER TABLE prc.OrdenesCompra ADD MotivoCierre NVARCHAR(500) NULL;   -- cierre manual de la OC con saldo pendiente
END
GO

IF NOT EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_OrdenesCompra_Tipo')
BEGIN
    ALTER TABLE prc.OrdenesCompra ADD CONSTRAINT CK_OrdenesCompra_Tipo CHECK (
        (Tipo = 'COMPRA' AND IdOrdenCompraPadre IS NULL) OR (Tipo = 'RETIRO' AND IdOrdenCompraPadre IS NOT NULL));
END
GO

IF NOT EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'FK_OrdenesCompra_Padre')
BEGIN
    ALTER TABLE prc.OrdenesCompra ADD CONSTRAINT FK_OrdenesCompra_Padre
        FOREIGN KEY (IdOrdenCompraPadre) REFERENCES prc.OrdenesCompra(IdOrdenCompra);
END
GO

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_OrdenesCompra_Padre' AND object_id = OBJECT_ID('prc.OrdenesCompra'))
BEGIN
    CREATE INDEX IX_OrdenesCompra_Padre ON prc.OrdenesCompra(IdOrdenCompraPadre) WHERE IdOrdenCompraPadre IS NOT NULL;
END
GO

-- Estados nuevos de la orden de compra: EN_EJECUCION (tiene retiros en curso) y CERRADA (todo recibido o cierre con saldo)
IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_OrdenesCompra_Estado' AND definition NOT LIKE '%EN_EJECUCION%')
BEGIN
    ALTER TABLE prc.OrdenesCompra DROP CONSTRAINT CK_OrdenesCompra_Estado;
END
GO

IF NOT EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_OrdenesCompra_Estado')
BEGIN
    ALTER TABLE prc.OrdenesCompra ADD CONSTRAINT CK_OrdenesCompra_Estado CHECK (EstadoActual IN (
        'BORRADOR','PENDIENTE_APROBACION','RECHAZADA','DEVUELTA_EMISOR','APROBADA',
        'EN_REVISION_ORIGEN','REVISION_CON_DIFERENCIAS','EN_PREPARACION','EMPACADO',
        'LISTO_PARA_RETIRO','ENTREGADO_A_TRANSPORTISTA','EN_RUTA','REPROGRAMADO',
        'INCIDENCIA_RUTA','ENTREGADO_EN_DESTINO','EN_INSPECCION_RECEPCION',
        'RECEPCION_CONFORME','RECEPCION_PARCIAL','RECEPCION_RECHAZADA',
        'EN_DISPUTA_O_REPOSICION','INGRESADO_A_BODEGA','EN_EJECUCION','CERRADA'));
END
GO
