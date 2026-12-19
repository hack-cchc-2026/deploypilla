-- ============================================================
-- 012_orquestador_orden.sql — Cada enlace del Orquestador queda asociado a un número de orden de compra
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- Numeración de órdenes por secuencia (antes: MAX(IdOrdenCompra)+1). Permite RESERVAR un número para un enlace
-- sin que otra orden lo tome. Continúa desde el último identificador usado.
IF NOT EXISTS (SELECT 1 FROM sys.sequences WHERE name = 'SeqNumeroOC' AND schema_id = SCHEMA_ID('prc'))
BEGIN
    DECLARE @n INT = (SELECT ISNULL(MAX(IdOrdenCompra), 0) + 1 FROM prc.OrdenesCompra);
    DECLARE @sql NVARCHAR(200) = N'CREATE SEQUENCE prc.SeqNumeroOC AS INT START WITH ' + CAST(@n AS NVARCHAR(12)) + N' INCREMENT BY 1 NO CACHE';
    EXEC sp_executesql @sql;
END
GO

-- Número reservado (u orden existente) del enlace. IdOrdenCompra NULL = número reservado, la orden aún no se ingresó.
IF COL_LENGTH('prc.OrquestadorEnlaces', 'NumeroOC') IS NULL
    ALTER TABLE prc.OrquestadorEnlaces ADD NumeroOC NVARCHAR(50) NULL;
GO
IF COL_LENGTH('prc.OrquestadorEnlaces', 'IdOrdenCompra') IS NULL
    ALTER TABLE prc.OrquestadorEnlaces ADD IdOrdenCompra INT NULL;
GO
IF NOT EXISTS (SELECT 1 FROM sys.foreign_keys WHERE name = 'FK_OrquestadorEnlaces_Orden')
    ALTER TABLE prc.OrquestadorEnlaces ADD CONSTRAINT FK_OrquestadorEnlaces_Orden FOREIGN KEY (IdOrdenCompra) REFERENCES prc.OrdenesCompra(IdOrdenCompra);
GO
