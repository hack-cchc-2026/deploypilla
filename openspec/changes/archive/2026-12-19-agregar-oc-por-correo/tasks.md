# Tareas: Ingreso de órdenes de compra por correo

## mensajeria
- [x] mensajeria.30 Lector MIME: destinatarios (Para/Cc), cabecera de autenticación, `Auto-Submitted` y adjuntos permitidos
- [x] mensajeria.31 `DocumentoIaService`: extracción con modelo multimodal (PDF e imágenes), fail-closed sin modelo
- [x] mensajeria.32 `OcCorreoService`: autorización del remitente, anti-reproceso, anti-bucle, respuesta al emisor
- [x] mensajeria.33 Enganche en `procesarCorreoEntrante` y configuración (`LLM_DOC_MODEL`, `OC_CORREO_EXIGIR_AUTH`)

## pedidos
- [x] pedidos.40 BD: migración `013_ingresos_correo.sql` (`prc.IngresosCorreo`) y registro de la PK en `Database::resolvePrimaryKey()`
- [x] pedidos.41 `OrquestadorService::ingresarDesdeCorreo`: valida con `evaluarOc`, crea y envía a aprobación con canal `CORREO`

## Verificación y cierre
- [x] Pruebas: 35 comprobaciones (autenticación SPF/DKIM/DMARC, lector MIME y adjuntos, remitente no autorizado, correo repetido, no es una orden, orden incompleta, obra y proveedor inexistentes, IA caída, orden completa con PDF y con proveedor tomado del destinatario) y una prueba real con PDF y modelo de OpenRouter, todo revertido en la base
- [x] Delta aplicado a `openspec/specs/mensajeria/spec.md` y archivar el cambio
