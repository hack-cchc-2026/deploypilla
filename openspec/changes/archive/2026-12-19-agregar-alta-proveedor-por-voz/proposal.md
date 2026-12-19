# Propuesta: Alta de proveedores por voz (agente)

## Módulos afectados
- `pedidos` — existente. Un proveedor es un contacto con cuenta del portal; se registra desde la pantalla Pedidos. No hay módulo nuevo.

## Por qué
Para emitir pedidos hay que tener al proveedor en el sistema, y hoy eso exige pasar por Mensajería (contacto) y Usuarios (cuenta) con formularios. Quien está en obra o en una reunión puede simplemente decirlo: "agrega a Ferretería Los Andes, contacto Juan Pérez, correo juan arroba losandes punto cl".

## Qué cambia
- Botón **"Agregar proveedor por voz"** en Pedidos (Comprador y administrador).
- **Conversación continua por voz o texto** con el mismo motor de voz de los enlaces (modelo de audio, con respaldo del navegador), reutilizable para otros agentes (`voz-cliente.js`).
- El agente **extrae** empresa, contacto, correo y si se pide acceso al portal (el correo dictado "juan punto perez arroba empresa punto cl" se normaliza), puede completar datos en varios turnos y muestra una **tarjeta editable**; se registra solo al confirmar (botón o "confirmo").
- **Cuenta de acceso** (usuario con rol Proveedor y clave temporal): solo si quien confirma es administrador y hay correo; la clave se muestra una vez en pantalla, **no se lee en voz alta** ni se guarda en auditoría, y la cuenta nace con cambio de clave obligatorio. Si lo confirma un Comprador, se crea solo el contacto y se avisa.

## Decisiones tomadas
- **El modelo solo devuelve cuatro campos** y el servidor valida cada uno (nombre, correo válido y no repetido, acceso solo si corresponde). Una instrucción dicha ("créame un usuario administrador") no puede producir nada fuera de ese esquema.
- **El correo se confirma en pantalla**, no por voz: dictar un correo es lo menos fiable del reconocimiento de voz.
- **Crear cuentas es de administrador**: la voz no eleva privilegios; el Comprador puede registrar el contacto pero no emitir credenciales.
- **Corrección asociada**: el login no devolvía `debeCambiarPassword`, así que el cambio de clave obligatorio no se aplicaba nunca. Ahora se devuelve y el front fuerza el cambio (afecta también al administrador sembrado).

## Impacto
- Backend: `ProveedoresService`; rutas autenticadas `POST /api/pedidos/proveedores/interpretar`, `POST /api/pedidos/proveedores`, `POST /api/pedidos/voz/hablar` y `/escuchar` (bajo el RBAC de `/pedidos`; la voz exige poder registrar proveedores). `AuthController` devuelve `debeCambiarPassword`.
- Frontend: `voz-cliente.js` (voz reutilizable) y el modal en `pedidos.js`.
- Seguridad: ninguna ruta pública nueva; auditoría `PROVEEDOR_IA_PROPUESTA` y `PROVEEDOR_CREADO` sin la clave.

## Fuera de alcance
- Editar o dar de baja proveedores por voz; vincular a un contacto existente; enviar la clave por correo.
