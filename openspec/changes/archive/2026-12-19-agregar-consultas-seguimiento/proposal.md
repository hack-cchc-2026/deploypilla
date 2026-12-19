# Agregar consultas de seguimiento por correo (prototipo)

## Módulo
`mensajeria`

## Por qué
Mientras se desarrolla el módulo de pedidos, el sistema debe poder preguntar al proveedor por el estado de un pedido (¿preparado?, ¿despachado?, ¿entregado?) y recibir su confirmación sin que deba iniciar sesión.

## Qué cambia
- Personal con permiso POST en `/mensajeria` envía una **consulta de seguimiento** a un contacto con correo: referencia del pedido, preguntas a elegir y nota opcional.
- El correo es HTML (con alternativa de texto) e incluye un botón "Responder y confirmar".
- El botón abre una página pública con enlace de un solo uso: el proveedor marca Sí/No por pregunta, agrega un comentario y confirma.
- La respuesta queda registrada y se refleja en el hilo de la conversación como mensaje entrante.

## Fuera de alcance (prototipo)
Relación con una tabla de pedidos real (la referencia es texto libre), recordatorios automáticos, otros canales.
