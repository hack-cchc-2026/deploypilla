# Design

## Context
`pedidos` hoy condiciona la URL a `ProveedorIdUsuario`. El enlace general ofrece más acciones que las solicitadas. `prc.PedidosEnlaces.IdUsuario` es obligatorio y el QR de inicio requiere retiro y repartidor. La OC de prueba es simple, está en revisión y no tiene proveedor vinculado a un usuario.

## Goals / Non-Goals
Completar la preparación sin contraseña y pasar el control al chofer mediante un enlace distinto. No modificar los permisos del portal, el flujo general de Telegram ni los requisitos de otros canales.

## Decisions
- `pedidos`: extender los enlaces con propósito de gestión y referencia a contacto. Permitir usuario nulo solo para gestión por contacto identificado o inicio por transportista nominal. Conservar las restricciones de los enlaces generales. Vincular proveedor y destinatario al emitir; vincular el QR a la entrega concreta. Validar vigencia, revocación, asignación y estado al operar.
- `pedidos`: usar rutas dedicadas y no aceptar el enlace de proveedor en las API generales. Derivar en servidor el pedido, rol y siguiente transición. Verificar etapa esperada bajo bloqueo y reutilizar las reglas de `PedidosService` y su auditoría. Para externos registrar contacto o transportista y canal `ENLACE` sin suplantar una cuenta. Mantener el alta de retiros separada.
- `pedidos`: mostrar pasos con un único botón de confirmación y comentario no obligatorio. Recoger cantidades al validar stock y nombre o repartidor en el último paso; folio opcional. Generar el QR localmente con la librería existente. Reutilizar la pantalla de inicio y la comprobación de recepción para OC simple y retiro, incluso con chofer sin usuario. La vista del proveedor nunca habilita `EN_RUTA`.
- `mensajeria`: adaptar los avisos de validación y retiro existentes, no añadir un segundo envío. Usar `CuerpoHtml`, la cola y el soporte multipart de `SmtpClient`, con URL de `APP_URL`, texto alternativo y escape de contenido. Evitar que el enlace aparezca en registros, vistas de conversación o respuestas citadas. Comprobar el destinatario al despachar.

## Risks / Trade-offs
Quien recibe el enlace puede operar la etapa vigente. Limitar datos y duración, evitar caché y referencias externas. Un nombre de chofer identifica lo declarado por el proveedor, no acredita identidad verificada. El dominio de Tailscale actual solo es accesible desde la red privada. Probar con correo capturado, sin enviar a contactos reales.
