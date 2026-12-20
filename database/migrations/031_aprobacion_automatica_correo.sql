-- El actor SISTEMA faltaba en el CHECK de PedidosTransiciones (los eventos ya lo
-- admiten): se recrea la restricción incluyéndolo.
IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_PedidosTransiciones_Rol'
           AND parent_object_id = OBJECT_ID('prc.PedidosTransiciones'))
    ALTER TABLE prc.PedidosTransiciones DROP CONSTRAINT CK_PedidosTransiciones_Rol;
GO
ALTER TABLE prc.PedidosTransiciones WITH CHECK
    ADD CONSTRAINT CK_PedidosTransiciones_Rol
    CHECK ([Rol] IN ('EMISOR','APROBADOR','BODEGA_ORIGEN','REPARTIDOR','RECEPCIONISTA','SISTEMA'));
GO

-- ============================================================
-- 031: aprobación automática de las OC ingresadas por correo
--   El correo verificado del emisor ya es la autorización: la OC creada por el
--   pipeline de correo pasa PENDIENTE_APROBACION (EMISOR) y luego APROBADA con
--   actor SISTEMA — sin aprobador humano. Solo el contexto interno de sistema
--   puede ejecutarla (ningún rol de usuario mapea a SISTEMA). Idempotente.
-- ============================================================
INSERT INTO prc.PedidosTransiciones
    (EstadoOrigen, EstadoDestino, Rol, Etiqueta, RequiereEta, RequiereObservacion, RequiereEvidencia, ItemsRequeridos)
SELECT v.o, v.d, v.r, v.e, v.eta, v.obs, v.evi, v.itm
FROM (VALUES
    ('PENDIENTE_APROBACION', 'APROBADA', 'SISTEMA', N'Aprobación automática por ingreso por correo', 0, 0, 0, 'NINGUNO')
) AS v(o, d, r, e, eta, obs, evi, itm)
WHERE NOT EXISTS (SELECT 1 FROM prc.PedidosTransiciones t
                  WHERE t.EstadoOrigen = v.o AND t.EstadoDestino = v.d AND t.Rol = v.r);
