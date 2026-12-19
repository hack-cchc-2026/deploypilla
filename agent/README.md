# ObraSync AI · Correo y revisión

Instalación local de referencia en deploypilla-main, puerto 8083. El contenedor correo arranca con Docker y usa SQL Server a través de la capa de negocio PHP. El script de PowerShell se ejecuta desde la raíz del proyecto. No requiere Outlook, VS Code ni una sesión del navegador. Docker Desktop debe iniciar con Windows y el equipo debe estar encendido. Para operación sin un usuario conectado, desplegar el mismo servicio en un servidor Docker permanente con los archivos del proyecto presentes.

## Puesta en marcha

1. Partir del proyecto con app_php y db_sqlserver activos, con su archivo .env privado y la imagen PHP del proyecto ya construida. Indicar CORREO_PHP_IMAGE si la imagen tiene otro nombre. No publicar .env. El instalador utiliza docker-compose.override.yml si existe.
2. Copiar las variables de agent/correo.env.example al .env de la raíz y completar solamente los canales autorizados. Con variables vacías el proceso queda en espera. No enviar claves por chat.
3. Ejecutar desde PowerShell los comandos siguientes. El primero crea una base independiente con nombre aleatorio e imprime su nombre. El segundo aplica las migraciones del proyecto y arranca el servicio en la base de la aplicación. Para una instalación existente revisar las migraciones y disponer de copia de seguridad antes de aplicarlas.

```powershell
.\scripts\correo.ps1 -TestOnly
.\scripts\correo.ps1
Invoke-RestMethod http://localhost:8094/health
docker compose -f docker-compose.yml -f docker-compose.override.yml -f compose.correo.yml logs --tail 60 correo
```

Si no existe el override, omitir su argumento en el último comando. Tras cambiar credenciales o el código del worker, ejecutar el instalador con -SkipBuild y reiniciar correo si el contenedor no fue recreado. Docker conserva el volumen correo_state con la cola y los cursores. No usar down -v. La política unless-stopped reinicia al fallar el proceso. Un contenedor detenido explícitamente debe arrancarse de nuevo. La prueba deja su base para inspección. No usar las cuentas de demostración fuera del entorno local.

## Correo institucional

Registrar una aplicación en Microsoft Entra con acceso de lectura de correo de aplicación autorizado por el administrador. Restringirlo al buzón institucional con el mecanismo de alcance de Exchange de la organización. Utilizar el identificador del tenant, aplicación, secreto y dirección del buzón. No se necesita Mail.Send. El servicio no envía correo.

Para autorizar escrituras, el administrador del correo debe eliminar cualquier X-ObraSync-Verified aportado por remitentes y estampar ese encabezado con la dirección verificada en minúsculas solo tras validar identidad y autenticidad del origen. Confiar únicamente en la regla institucional. Mantener GRAPH_TRUST_STAMP=0 hasta validar la regla. La cuenta emisora debe estar activa con rol Comprador y figurar en OC_BUYERS. El proveedor debe tener su propia cuenta activa con rol Proveedor y contacto vinculado. La obra, el proveedor y el repartidor deben existir.

Microsoft Graph consulta Inbox por delta cada 30 segundos en condiciones normales. GRAPH_SINCE solo se lee al inicializar el cursor del buzón. Si está vacío se comienza en el instante de primer arranque del canal. Los enlaces nextLink y deltaLink se confirman junto con los mensajes en la cola SQLite. Se consulta la cadena por conversationId y se usan referencias de OC del hilo. No se aplican automáticamente mensajes antiguos anteriores al inicio. El cuerpo se solicita como texto completo. Se retiran citas comunes al interpretar la respuesta nueva. Los reintentos usan espera creciente y registran incidencias sin escribir los secretos en logs.

## Formatos admitidos

Una OC nueva requiere PDF con texto o escaneo legible. Un campo por línea. El correo puede ir dirigido al proveedor con copia al buzón. Ejemplo de contenido del PDF con una fecha futura de muestra:

```text
Orden de compra: OC-CV-101
Obra: Cerro Verde
Proveedor: proveedor@demo.cl
Responsable: Marcela Soto
Plazo: 30
Entrega: 2030-01-07 08:00 - 13:00
Item: CEM25 | sacos de cemento 25 kg | 40
Item: PVC | tubos PVC | 12
```

Se aceptan también Faena, Tienda o Proyecto como etiqueta de obra, DD/MM/AAAA y expresiones de día de semana en hora de Santiago. No se supone la unidad si no viene en la descripción. Se procesan hasta seis PDF de 12 MB y 25 páginas cada uno. Poppler extrae texto y Tesseract procesa páginas de texto escaso. Se conservan huellas, folios y extractos de hasta 6000 caracteres de cada PDF, no los binarios. Otros adjuntos pasan a revisión. Los originales permanecen en el buzón.

La OC se crea pendiente de aprobación. Un aprobador distinto debe autorizarla en Pedidos. No existe aprobación por correo. Respuestas posteriores dentro del mismo hilo o con la referencia OC explícita, en orden:

1. Estado: EN_REVISION_ORIGEN y Entrega: lunes 10:00 en líneas separadas.
2. Estado: EN_PREPARACION más líneas Despacho: CEM25 | 40 y Despacho: PVC | 12.
3. El pedido está empacado.
4. El pedido está listo para retiro. Adjuntar PDF con Orden de retiro: RT-482.
5. Estado: ENTREGADO_A_TRANSPORTISTA y Repartidor: repartidor@demo.cl. Adjuntar PDF con Guía de despacho: GD-482. Puede incluir Confirmamos la entrega para el lunes a las 11:00.

Se distingue entrega al transportista de recepción en obra. Una ETA nueva no modifica la reserva de calendario. Cambiar la ventana requiere revisión. Se conservan las validaciones de aplicación y la trazabilidad por CORREO. La clasificación automática es por formatos y frases reconocibles. Las propuestas de Ollama para texto ambiguo se muestran para revisión, sin ejecutar instrucciones ni enviar documentos a OpenRouter.

## Operación y revisión

Iniciar sesión de nuevo si el menú está cacheado. Correo y revisión está asignado inicialmente a admin. GET muestra resumen, últimos mensajes (hasta 100, priorizando pendientes), extractos y alertas. POST marca revisado o reintenta con los datos originales, por ejemplo tras completar la aprobación. Marcar revisado no modifica la orden. Para datos erróneos, corregir en Pedidos o pedir reenvío con un nuevo identificador. Los adjuntos ilegibles no se reparan con Reintentar. El dashboard actualiza el indicador cada 30 segundos. El módulo Pedidos usa su recarga existente. No se insertan datos de prueba en la instalación del equipo.

El estado local en /health indica configuración de canales, última sincronización Graph y mensajes pendientes. Tener credenciales configuradas no demuestra que sean válidas. Verificar last_sync y los logs. En producción aislar el volumen y SQL Server, definir retención del correo y usar un usuario SQL limitado con CORREO_DB_USER y CORREO_DB_PASSWORD en lugar de la cuenta de desarrollo. El entorno de pruebas necesita permiso de creación de base. No publicar el puerto de administración, los logs ni el endpoint de salud.

## WhatsApp Cloud API

Completar WA_VERSION con una versión vigente habilitada para la app de Meta, WA_PHONE_ID con el identificador del número, WA_SECRET con el secreto de la aplicación, WA_VERIFY con un token privado de verificación y WA_TOKEN con un token de envío. WA_USERS es un JSON de teléfonos internacionales sin + a emails internos con permiso de lectura de Pedidos. Verificar titularidad antes de habilitar cada número. Exponer solo /whatsapp desde un proxy HTTPS autorizado hacia http://127.0.0.1:8094/whatsapp y suscribir mensajes en Meta. Preservar el cuerpo sin cambios y X-Hub-Signature-256. No habilitar envíos para números ajenos.

El servicio verifica la firma del webhook, descarta números no inscritos y comprueba la cuenta activa, el rol interno y GET /pedidos antes de consultar. Las preguntas se resuelven por nombre de obra, fecha o número de OC. Se puede solicitar historial por OC. No cambia pedidos desde WhatsApp. Un fallo de red posterior a que Meta acepte el envío podría dar lugar a respuestas repetidas. Ejemplo: ¿Qué materiales deberían llegar el lunes a Cerro Verde y en qué estado están?

## Prueba reproducible

agent/test_cv.py crea mensajes MIME con copia, simula Graph y la entrada firmada de WhatsApp y captura la salida sin usar proveedores reales. Ejecuta extracción de PDF, OCR de la orden de retiro, aprobación por una cuenta separada, transiciones, eventos, autorización, duplicados y reapertura de la cola contra PHP y SQL Server reales. Debe terminar con CERRO VERDE OK. La fecha se calcula para el lunes siguiente. El archivo agent/fixture.php solo admite bases con prefijo correo_test_.

Referencias: [Microsoft Graph delta](https://learn.microsoft.com/en-us/graph/delta-query-messages), [leer un mensaje](https://learn.microsoft.com/en-us/graph/api/message-get?view=graph-rest-1.0), [WhatsApp Cloud API](https://developers.facebook.com/docs/whatsapp/cloud-api/webhooks).
