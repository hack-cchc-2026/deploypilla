# Propuesta: Módulo Proveedores

**Módulo:** `proveedores` (nuevo) · **Ruta:** `/proveedores`, `/api/proveedores` · **Schema:** `prc`

## Problema
Hoy un proveedor es solo un contacto con nombre, empresa y correo. No hay dónde verlos todos, editarlos ni darlos de baja, y los agentes (orquestador de órdenes de compra, alta por voz) trabajan con una lista de nombres sin saber nada del proveedor: ni su rubro, ni cómo suele cobrar, ni en cuánto entrega. Cada orden se ingresa "a ciegas" y el comprador repite siempre los mismos datos.

## Cambio propuesto
1. **Módulo Proveedores** (administrador y Comprador): listado con búsqueda y filtros, ficha con sus órdenes, alta, edición y baja lógica.
2. **Ficha enriquecida** (columnas nuevas en `prc.Contactos`, sin tabla nueva): RUT, teléfono, dirección, rubro, condición de pago habitual (días), plazo de entrega habitual (días) y notas.
3. **Los agentes usan esa información**:
   - El orquestador conoce el rubro y las condiciones de cada proveedor: ayuda a elegir proveedor ("cemento" → el de rubro cementos), propone el plazo de pago habitual cuando la persona no lo dice, informa el plazo de entrega habitual al pedir la ventana, y responde "consultar proveedor" con su ficha y sus órdenes activas.
   - El agente puede registrar teléfono, rubro y condiciones al crear un proveedor por conversación.
   - El formulario de Pedidos propone el plazo de pago del proveedor elegido.

## Fuera de alcance
- Calificaciones o evaluación de desempeño (ya existen los indicadores de Pedidos).
- Crear la cuenta del portal por el agente (sigue siendo acción de administrador).
- Importación masiva.

## Riesgos y decisiones
- Reutilizar `prc.Contactos` evita duplicar entidades y mantiene intactas las FK de órdenes y Mensajería.
- Una baja no puede dejar órdenes activas sin proveedor: se bloquea (409) mientras haya órdenes en curso.
- El agente solo **propone** valores por defecto desde la ficha; la persona los ve y confirma.
