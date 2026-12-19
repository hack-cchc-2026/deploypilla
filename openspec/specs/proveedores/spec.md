# Spec: Proveedores — administración de la ficha y uso por los agentes

**Slug:** `proveedores` · **Ruta:** `/proveedores`, `/api/proveedores` · **Schema:** `prc`

## Propósito
Administrar los proveedores (ver, buscar, crear, editar, dar de baja) con una ficha útil para comprar —RUT, rubro, contacto, condición de pago y plazo de entrega habituales— y **usar esa ficha en los agentes** que generan órdenes de compra, para que el comprador no repita datos y el agente entienda a qué proveedor se refiere.

## Requirements

### Requirement: Administración de proveedores
El sistema DEBE permitir a un administrador y a un Comprador listar proveedores con búsqueda por nombre, empresa, correo, RUT o rubro, ver su ficha con las órdenes recientes, crearlos, editarlos y darlos de baja. Los demás roles DEBEN recibir 403.

#### Scenario: Acceso por rol
- **DADO** un Aprobador, un Proveedor o una sesión sin permiso sobre `/proveedores`
- **CUANDO** consulta o modifica proveedores
- **ENTONCES** el sistema responde 403 (401 sin sesión)

#### Scenario: Búsqueda
- **DADO** un proveedor con rubro "cementos y áridos"
- **CUANDO** se busca "áridos" (o cualquier fragmento de nombre, empresa, correo, RUT o rubro)
- **ENTONCES** aparece en el listado; los comodines de SQL escritos en la búsqueda se tratan como texto

### Requirement: Validación de la ficha
El sistema DEBE validar en el servidor, con la misma regla para la pantalla, el alta por voz y el orquestador: nombre o empresa obligatorio, correo válido y no repetido, RUT chileno válido (dígito verificador por módulo 11, normalizado a `12345678-5`) y no repetido, teléfono con formato válido, y condición de pago y plazo de entrega entre 0 y 365 días.

#### Scenario: Datos inválidos o duplicados
- **DADO** un RUT con dígito verificador errado, un teléfono inválido, días fuera de rango, un correo o RUT ya registrados
- **CUANDO** se guarda el proveedor
- **ENTONCES** el sistema responde 422 con el motivo y no guarda nada

#### Scenario: Editar sin chocar consigo mismo
- **DADO** un proveedor con RUT y correo propios
- **CUANDO** se edita conservando esos valores
- **ENTONCES** no se considera duplicado de sí mismo

### Requirement: Baja de proveedores
El sistema DEBE dar de baja lógicamente al proveedor y DEBE bloquear la baja (409) mientras tenga órdenes en curso. Si tenía cuenta del portal, DEBE avisar que la cuenta sigue activa para que se desactive en Usuarios.

#### Scenario: Baja con órdenes en curso
- **DADO** un proveedor con una orden pendiente de aprobación
- **CUANDO** se intenta dar de baja
- **ENTONCES** el sistema responde 409 y el proveedor sigue activo

### Requirement: Acceso al portal solo por administrador
La cuenta del portal (usuario con clave temporal, de cambio obligatorio) DEBE crearse solo por un administrador; si un Comprador la pide, se crea solo el contacto. La clave temporal se muestra una sola vez y no se registra en auditoría ni en logs.

### Requirement: Los agentes usan la ficha del proveedor
El orquestador DEBE conocer el rubro y las condiciones de cada proveedor y, sin que el modelo decida nada por su cuenta:
- sugerir proveedores por rubro cuando la persona dice qué comprar pero no a quién;
- proponer la condición de pago habitual cuando no se dijo el plazo de pago (y avisarlo en la confirmación);
- informar el plazo de entrega habitual al pedir la ventana, y advertir si la ventana empieza antes;
- responder las consultas de un proveedor con su ficha y sus órdenes;
- extraer teléfono, rubro, RUT y condiciones al registrar un proveedor por conversación (un RUT dudoso del modelo no frena el alta).
El formulario de Pedidos DEBE proponer la condición de pago del proveedor elegido, editable.

#### Scenario: Plazo de pago por defecto
- **DADO** un proveedor con condición de pago de 45 días
- **CUANDO** la persona completa la orden sin decir el plazo de pago
- **ENTONCES** el agente completa 45 días, lo informa y la orden se ingresa con ese plazo tras la confirmación

#### Scenario: Proveedor sugerido por rubro
- **DADO** un proveedor de rubro "cementos"
- **CUANDO** la persona pide 100 sacos de cemento sin nombrar proveedor
- **ENTONCES** el agente pregunta por el proveedor y lo menciona como posibilidad

### Requirement: Auditoría
Crear, editar y dar de baja un proveedor DEBE registrarse con `Audit::log` (`PROVEEDOR_CREADO`, `PROVEEDOR_EDITADO`, `PROVEEDOR_BAJA`).

### Requirement: Alta de proveedor por voz desde la orden de compra
Al ingresar una orden de compra en la aplicación, si el proveedor no existe, el sistema DEBE permitir registrarlo sin salir del formulario mediante el chat de voz o de texto del agente (mismas reglas: el agente solo propone, la persona revisa y confirma, el servidor valida). Al confirmar, el proveedor nuevo DEBE quedar seleccionado en la orden y proponerse su condición de pago, sin perder lo ya escrito en el formulario.

#### Scenario: Proveedor inexistente al armar una orden
- **DADO** un Comprador con el formulario de orden abierto y un proveedor que no existe
- **CUANDO** pulsa "¿No existe? Agregar proveedor por voz", lo dicta y confirma la propuesta
- **ENTONCES** el proveedor se registra, queda seleccionado en la orden y el formulario conserva los demás datos
