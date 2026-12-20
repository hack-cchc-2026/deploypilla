## ADDED Requirements

### Requirement: Botón de gestión en el aviso al proveedor
El sistema SHALL encolar el aviso de validación de una OC o de programación de un retiro al correo asociado al contacto proveedor activo, con el botón HTML «Gestionar pedido» y el mismo enlace temporal en la versión de texto.

#### Scenario: Contacto sin cuenta
- **WHEN** se valida una OC para un contacto con correo válido pero sin usuario del portal
- **THEN** el aviso identifica la OC, obra y ventana de entrega y permite gestionar solo ese pedido sin iniciar sesión.

#### Scenario: Entregas por retiro
- **WHEN** se programan dos retiros
- **THEN** cada aviso identifica su retiro, ventana y cantidades, con un enlace distinto y sin duplicar el aviso anterior de ese retiro.

#### Scenario: Destinatario no disponible
- **WHEN** falta el correo, no es válido o cambió respecto al destinatario al encolar
- **THEN** no se envía a otro destinatario ni se revierte el estado; se registra el problema sin revelar el enlace.
