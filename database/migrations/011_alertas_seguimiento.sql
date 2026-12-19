-- ============================================================
-- 011_alertas_seguimiento.sql — Pedidos: alertas por falta de respuesta del seguimiento
-- Nuevos tipos: SIN_SEGUIMIENTO (pedido en ruta sin novedades) y SIN_ETA (en ruta sin hora estimada cerca de la ventana).
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================
IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_PedidosAlertas_Tipo' AND definition NOT LIKE '%SIN_SEGUIMIENTO%')
BEGIN
    ALTER TABLE prc.PedidosAlertas DROP CONSTRAINT CK_PedidosAlertas_Tipo;
    ALTER TABLE prc.PedidosAlertas ADD CONSTRAINT CK_PedidosAlertas_Tipo CHECK (Tipo IN
        ('ATRASADO','ETA_VENCIDA','ETA_FUERA','SIN_DESPACHO','INACTIVIDAD','DISPUTA_LARGA','SIN_SEGUIMIENTO','SIN_ETA'));
END
GO
