# Cambio: Ingreso de órdenes de compra por correo

**Módulos:** `mensajeria` (recepción del correo y lectura de adjuntos) y `pedidos` / `orquestador` (validación y creación de la orden)

## Problema
Hoy la orden de compra solo se ingresa conversando con el Orquestador. En la práctica el Comprador ya envía la orden al proveedor por correo (en el cuerpo, como PDF o como imagen). Debería bastar con **copiar al correo del sistema** para que el agente la lea y la ingrese, sin escribirla otra vez.

## Cambio
- El comprador envía la orden al proveedor y pone en copia el buzón del sistema. El agente lee el cuerpo y los adjuntos (PDF e imágenes), extrae la orden y, si está completa y válida, la **ingresa directo a aprobación** (`PENDIENTE_APROBACION`).
- **Solo se aceptan correos de usuarios internos registrados** con rol emisor (Comprador o administrador). Cualquier otro remitente se descarta, como hoy. Además se exige que el correo haya pasado la verificación SPF o DKIM del servidor receptor (anti-suplantación).
- El **proveedor** sale de los destinatarios del correo (el contacto registrado con ese correo), no de lo que "adivine" el modelo.
- Las reglas de negocio son las mismas del Orquestador (obra, ventana dentro del horario de la obra, quién recibe, plazo de pago, productos). Si falta algo o no es válido, **no se crea nada** y el sistema responde al emisor por correo con lo que falta.
- Cada correo se procesa **una sola vez** (por su Message-ID) y queda registrado en `prc.IngresosCorreo` con su resultado. La orden queda con canal de origen `CORREO` y sigue la segregación de funciones: quien la emite no puede aprobarla.
- El modelo lee los adjuntos con un modelo multimodal configurable (`LLM_DOC_MODEL`); sin él, solo se lee el cuerpo del correo (fail-closed para adjuntos).
