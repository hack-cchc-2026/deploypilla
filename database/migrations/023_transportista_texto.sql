-- ============================================================
-- 023: el transportista se informa con su nombre (texto), sin exigir un usuario con rol Repartidor.
-- Idempotente.
-- ============================================================
IF COL_LENGTH('prc.OrdenesCompra', 'Transportista') IS NULL
BEGIN
    ALTER TABLE prc.OrdenesCompra ADD Transportista NVARCHAR(150) NULL;
END
GO
