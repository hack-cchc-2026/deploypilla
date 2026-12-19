# Diseño

- Tabla `prc.ConsultasSeguimiento` (PK `IdConsulta`): contacto, conversación, mensaje, referencia, preguntas (JSON de códigos), respuestas (JSON), comentario, estado `PENDIENTE|RESPONDIDA|VENCIDA`, `TokenHash` (SHA-256), vencimiento, fecha de respuesta, auditoría estándar.
- El token (32 bytes aleatorios, hex) solo viaja en el correo; en BD se guarda su hash. Vigencia configurable (7 días). Un solo uso.
- Catálogo fijo de preguntas en `config/mensajeria.php` (`PREPARADO`, `DESPACHADO`, `ENTREGADO`); el cliente solo envía códigos.
- `prc.Mensajes.CuerpoHtml` (nullable): el worker, si existe, envía `multipart/alternative`. El texto visible para el personal (`Cuerpo`) no incluye el enlace, para que el personal no pueda confirmar en nombre del proveedor.
- Rutas públicas exactas `GET|POST /seguimiento/confirmar`. GET solo muestra el formulario (no cambia estado, resiste prefetch de escáneres de correo); POST registra. Mensajes de error genéricos (token inválido/vencido/usado). Todo texto se escapa con `htmlspecialchars`.
- URL base del enlace: `APP_URL` (por defecto `http://localhost:8081`).
