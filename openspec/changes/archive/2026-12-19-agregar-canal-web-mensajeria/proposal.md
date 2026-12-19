# Propuesta: Canal web (chat interno) y agente de IA en Mensajería

## Módulos afectados
- `mensajeria` (extiende el módulo existente; **no** crea módulo nuevo)
- `/portal` es una pantalla del mismo módulo para el rol Proveedor (ruta propia, permisos propios)

## Por qué
Los proveedores necesitan un lugar dentro de la plataforma para conversar con ObraSync sin depender de correo o Telegram, y esa conversación debe poder ser atendida por un agente de IA con traspaso a una persona.

## Qué cambia
- Tercer canal `WEB` en el modelo de contactos, conversaciones y mensajes.
- Rol **Proveedor** (usuario normal de `sis.Usuarios`, creado por un administrador) con acceso solo a `/portal`.
- Vínculo contacto ↔ usuario (`prc.Contactos.IdUsuario`).
- Una conversación continua por proveedor; estado de atención `AGENTE` o `PERSONA` (traspaso).
- Agente de IA (API de Claude por `curl`) que responde en el worker. Fail-closed si falta `ANTHROPIC_API_KEY`.

## Decisiones tomadas (por defecto, sin respuesta explícita del usuario)
1. Usuarios de proveedores: los crea un administrador (sin autoregistro).
2. Una conversación continua por proveedor (sin hilos por pedido todavía).
3. Etapa A (chat + personal) y Etapa B (agente conversacional sin herramientas) en este cambio; herramientas sobre pedidos (Etapa C) quedan fuera hasta que exista el módulo de pedidos.
4. Actualización de pantalla por consulta periódica (3 s), no WebSockets.

## Fuera de alcance
Herramientas del agente sobre pedidos, adjuntos, varios hilos por proveedor, autoregistro, notificación por correo/Telegram al proveedor.
