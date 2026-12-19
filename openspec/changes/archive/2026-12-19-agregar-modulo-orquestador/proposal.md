# Propuesta: Módulo Orquestador (órdenes de compra por conversación desde un enlace)

## Módulos afectados
- `orquestador` — **nuevo** (`/orquestador` para gestionar enlaces; `/c/{token}` y `/api/orquestador/*` para usarlos). Se registra en `modules.md`.
- `pedidos` — existente: el orquestador reutiliza su servicio (creación de OC, transiciones, consultas) y se relaja un requisito (ver abajo).

## Por qué
Quien está en terreno o en una reunión necesita ingresar una orden de compra y saber en todo momento qué pasa con ella sin abrir un sistema con usuario y contraseña ni llenar formularios. El informe CChC-Gemines 2026 muestra que el seguimiento vive en correo y WhatsApp (93% y 88%) porque la herramienta formal es pesada, y que los problemas nacen cuando no se sabe a quién está asignado el pedido ni dónde está.

## Qué cambia
- **Un enlace abre una conversación (texto o voz)** con un agente que va identificando y generando lo necesario:
  - **Ingresar una orden de compra**: el agente arma un borrador, pregunta lo que falta (obra, proveedor, ventana de entrega, quién recibe, plazo de pago, productos y cantidades) y la ingresa al confirmar.
  - **Crear el proveedor (y la obra) si no existen**, dentro de la misma conversación.
  - **Consultar** si una orden está asignada a un proveedor y en qué estado está; si un proveedor existe; qué órdenes tiene; cuáles están atrasadas.
  - **Enviar a aprobación** la orden recién ingresada.
- **Gestión de enlaces** (pantalla `/orquestador`): generar (para uno mismo, o un administrador para un Comprador), ver estado y uso, y revocar.
- **Proveedores sin cuenta**: una orden puede asignarse a un proveedor que aún no tiene acceso al portal (hasta ahora se exigía cuenta). Los atiende el personal.

## Decisiones tomadas
- **El enlace es una credencial con poderes de Comprador**, más sensible que el de Pedidos (que solo habilita pasos operativos de un pedido). Por eso: vigencia corta (12 h), solo hash del token, revocable, límite de uso por minuto, respuesta uniforme ante token inválido, y **no puede aprobar ni crear cuentas de usuario** (eso exige iniciar sesión).
- **El modelo solo extrae**; el servidor mantiene el borrador, valida y decide qué falta. Toda escritura requiere confirmación explícita ("confirmo" o botón) y se hace con el contexto real del usuario del enlace. Las consultas se responden con datos del sistema, no con el modelo.
- **La conversación vive en el servidor** (borrador por enlace en la BD) para que continúe entre mensajes y entre dispositivos; el modelo recibe el borrador y la última pregunta, no el historial completo.
- **Obra y proveedor inexistentes se crean al confirmar**, todo en una sola transacción: si algo falla, no queda nada a medias.

## Impacto
- BD: `006_orquestador.sql` (`prc.OrquestadorEnlaces` con el estado de la conversación en JSON), módulo y permisos (admin y Comprador).
- Backend: `OrquestadorModel`, `OrquestadorService`, `OrquestadorController`; rutas públicas `/c/{token}` y `/api/orquestador/{estado,chat,accion,hablar,escuchar}`; gestión autenticada `GET/DELETE /api/orquestador` y `POST /api/orquestador/enlace`. `PedidosService::crear` acepta el canal `ENLACE`; `ProveedoresService::validar` pasa a público; los proveedores sin cuenta ya pueden asignarse a órdenes.
- Frontend: página `orquestador.php`/`orquestador.js` (chat, tarjeta del borrador, voz) y módulo `modules/orquestador.js`.
- Seguridad: **rutas públicas nuevas** (credencial = token del enlace); la gestión usa el RBAC de `/orquestador`.

## Fuera de alcance
- Crear cuentas de acceso al portal o aprobar órdenes por enlace; editar órdenes ya ingresadas; adjuntar documentos (PDF de la orden) para que el agente los lea.
