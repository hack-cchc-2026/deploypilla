# Cambio: Órdenes de retiro (una orden de compra, varias entregas)

**Módulos:** `pedidos` (modelo y flujo), `orquestador` (crear y consultar retiros) y `mensajeria` (ingreso por correo y asistente del proveedor)

## Problema
Hoy una orden de compra (OC) tiene **una sola entrega**: una ventana, una ETA y un recorrido completo por la máquina de estados. En obra se compra una cantidad total (por ejemplo 200 sacos de cemento) que se entrega **a lo largo de la obra**: 25 el lunes, otros 25 dos lunes después, y así. Con el modelo actual hay que crear una OC por cada entrega, y se pierde que todas pertenecen a una misma compra.

## Cambio
- Una **OC** pasa a ser el acuerdo de compra: define los productos y las cantidades **pactadas**, y se **valida** una sola vez (el flujo actual de aprobación).
- De cada OC salen **una o varias órdenes de retiro**. Cada retiro es una entrega concreta: su ventana, sus cantidades por producto y su propio recorrido (revisión de stock, preparación, retiro, ruta, recepción, ingreso a bodega).
- El sistema lleva el **saldo** de cada producto (pactado − ya programado − ya recibido) y **no permite programar más de lo pactado**.
- La OC se **cierra** cuando todo lo pactado fue recibido (o cuando el Comprador la cierra con saldo, dejando constancia).
- **Compatibilidad:** una OC sin calendario de entregas funciona como hoy: al validarse genera automáticamente **un solo retiro** con todas las cantidades y su ventana.
- El cliente (obra) y el proveedor **consultan y actualizan retiros**: el enlace de acción, el chat y las alertas pasan a operar sobre el retiro.

## Fuera de alcance
Facturación y pagos por retiro; precios; cambios de la máquina de estados (se reutiliza tal cual en cada retiro).
