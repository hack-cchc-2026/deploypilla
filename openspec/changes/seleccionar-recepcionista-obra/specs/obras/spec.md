## ADDED Requirements

### Requirement: Selección del responsable de recepción habitual
El sistema SHALL ofrecer en el alta y edición de obras un selector opcional de cuentas activas con asignación activa al rol activo Recepcionista, respetando los permisos de Obras.

#### Scenario: Crear una obra
- **WHEN** un administrador o comprador abre Nueva obra
- **THEN** puede elegir «Sin asignar» o un recepcionista identificado por nombre y correo, sin duplicados aunque tenga varios roles y sin entrada de texto libre.

#### Scenario: Editar una obra
- **WHEN** se vuelve a abrir una obra con un recepcionista elegible
- **THEN** está preseleccionado por identidad y puede conservarse, cambiarse o quitarse.

#### Scenario: Responsable histórico
- **WHEN** la obra tiene un nombre sin cuenta vinculada o el usuario dejó de ser elegible
- **THEN** se indica el valor previo sin ofrecerlo como nueva asignación y editar otros datos no lo borra ni lo vincula automáticamente.

#### Scenario: Sin recepcionistas disponibles
- **WHEN** no hay usuarios elegibles
- **THEN** se informa esa situación y se permite guardar sin nueva asignación.

#### Scenario: Asignación inválida
- **WHEN** se intenta asignar una cuenta inexistente, inactiva o sin rol vigente, incluso si perdió el rol tras abrir el formulario
- **THEN** el servidor responde 422 y no guarda cambios.

#### Scenario: Catálogo protegido
- **WHEN** se consulta el listado sin sesión o sin permiso de Obras
- **THEN** se responde 401 o 403, respectivamente, sin exponer cuentas.
