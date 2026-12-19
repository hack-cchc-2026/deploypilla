# Correo de prueba: orden de compra por correo

Sirve para probar el ingreso de órdenes de compra por correo (el sistema va en copia).

## Datos de prueba en el sistema
- **Obra:** Edificio Torre Norte (recibe de lunes a viernes, 08:00–18:00; responsable Ignacio).
- **Proveedores:** Aceros del Sur SpA (`ignacio.alhazin+aceros@gmail.com`) y Cementos Andinos Ltda (`ignacio.alhazin+cementos@gmail.com`).
  Los correos usan un alias de Gmail (`+aceros`, `+cementos`): llegan a tu misma bandeja.

## Cómo enviarlo
- **De:** el correo de un usuario con rol Comprador o administrador.
- **Para:** `ignacio.alhazin+aceros@gmail.com`
- **Cc:** `obrasync.deploypilla@gmail.com`
- **Asunto:** Orden de compra - varillas de acero
- **Adjunto:** `orden_compra_prueba.pdf` (esta misma carpeta)
- **Cuerpo:** *Hola Marta, te envío la orden de compra adjunta para entrega en obra. Saludos.*

Con solo el PDF adjunto debería bastar: trae obra, proveedor, ventana, quién recibe, plazo de pago y productos.

## Variante sin PDF (todo en el cuerpo)
> Hola Marta, necesito 20 toneladas de varillas de acero de 12 mm para la obra Edificio Torre Norte.
> Entrega el martes 22 de diciembre entre las 09:00 y las 13:00. Recibe Ignacio. Pago a 30 días.

## Para probar los errores
- Cambia la ventana a un domingo: debe responder que la obra no recibe ese día.
- Quita "quién recibe" o el plazo de pago: debe listar lo que falta y no crear la orden.
- Escribe una obra que no existe: no se crea ninguna obra nueva y te avisa.
