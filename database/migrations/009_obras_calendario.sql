-- ============================================================
-- 009_obras_calendario.sql — Calendario de recepciones por obra (evitar choques)
-- Cambio OpenSpec: agregar-calendario-recepcion-obras
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- Cuántas recepciones puede atender la obra a la vez. NULL = sin control (obras existentes).
IF COL_LENGTH('prc.Obras', 'CapacidadRecepcion') IS NULL
    ALTER TABLE prc.Obras ADD CapacidadRecepcion TINYINT NULL;
GO

IF NOT EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_Obras_Capacidad')
    ALTER TABLE prc.Obras ADD CONSTRAINT CK_Obras_Capacidad CHECK (CapacidadRecepcion IS NULL OR CapacidadRecepcion BETWEEN 1 AND 20);
GO

-- Búsqueda de traslapes de ventanas por obra
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_OrdenesCompra_ObraVentana' AND object_id = OBJECT_ID('prc.OrdenesCompra'))
    CREATE INDEX IX_OrdenesCompra_ObraVentana ON prc.OrdenesCompra(IdObra, VentanaDesde, VentanaHasta) INCLUDE (EstadoActual, Activo);
GO
