-- 024: textos amigables: «informar ETA» → «informar hora estimada de entrega». Idempotente.
UPDATE prc.PedidosTransiciones
SET Etiqueta = REPLACE(Etiqueta, N'informar ETA', N'indicar hora estimada de entrega')
WHERE Etiqueta LIKE N'%informar ETA%';
GO
