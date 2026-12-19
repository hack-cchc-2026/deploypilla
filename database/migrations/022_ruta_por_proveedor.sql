-- ============================================================
-- 022: el proveedor informa la ruta y la entrega; el cliente confirma la llegada
--   - BODEGA_ORIGEN (proveedor) puede salir en ruta, reprogramar, informar incidencias,
--     retomar la ruta y marcar "entregado en destino" (antes solo el repartidor).
--   - RECEPCIONISTA (cliente) puede confirmar que el pedido llegó (EN_RUTA → ENTREGADO_EN_DESTINO).
--   El repartidor conserva sus transiciones. Idempotente.
-- ============================================================
INSERT INTO prc.PedidosTransiciones
    (EstadoOrigen, EstadoDestino, Rol, Etiqueta, RequiereEta, RequiereObservacion, RequiereEvidencia, ItemsRequeridos)
SELECT v.o, v.d, v.r, v.e, v.eta, v.obs, v.evi, v.itm
FROM (VALUES
    ('ENTREGADO_A_TRANSPORTISTA', 'EN_RUTA',              'BODEGA_ORIGEN', N'Salir en ruta (informar ETA)',  1, 0, 0, 'NINGUNO'),
    ('EN_RUTA',                   'REPROGRAMADO',         'BODEGA_ORIGEN', N'Reprogramar entrega',           1, 1, 0, 'NINGUNO'),
    ('EN_RUTA',                   'INCIDENCIA_RUTA',      'BODEGA_ORIGEN', N'Informar incidencia en ruta',   0, 1, 0, 'NINGUNO'),
    ('EN_RUTA',                   'ENTREGADO_EN_DESTINO', 'BODEGA_ORIGEN', N'Entregado en destino',          0, 0, 0, 'NINGUNO'),
    ('REPROGRAMADO',              'EN_RUTA',              'BODEGA_ORIGEN', N'Retomar ruta (informar ETA)',   1, 0, 0, 'NINGUNO'),
    ('INCIDENCIA_RUTA',           'EN_RUTA',              'BODEGA_ORIGEN', N'Retomar ruta (informar ETA)',   1, 0, 0, 'NINGUNO'),
    ('EN_RUTA',                   'ENTREGADO_EN_DESTINO', 'RECEPCIONISTA', N'Confirmar que llegó el pedido', 0, 0, 0, 'NINGUNO')
) AS v(o, d, r, e, eta, obs, evi, itm)
WHERE NOT EXISTS (SELECT 1 FROM prc.PedidosTransiciones t
                  WHERE t.EstadoOrigen = v.o AND t.EstadoDestino = v.d AND t.Rol = v.r);
GO
