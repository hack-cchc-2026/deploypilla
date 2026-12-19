# Gmail por IMAP · Instalación del puerto 8083

El contenedor correo usa GMAIL_IMAP_USER, GMAIL_IMAP_PASSWORD (contraseña de aplicación), GMAIL_MAILBOX y GMAIL_IMAP_FOLDER=INBOX en el .env privado. La contraseña se obtiene del buzón institucional y no se incluye en el repositorio. Esta modalidad tiene prioridad sobre OAuth. Usa TLS y acceso de solo lectura a Recibidos desde el primer UID nuevo. No habilita SMTP. Para limitarlo a una etiqueta existente, cambia GMAIL_IMAP_FOLDER. Cada carpeta comienza en el siguiente UID disponible. Consulta /health en el puerto 8094 y verifica gmail_mode=IMAP y que gmail_sync avance.

GMAIL_SENDERS contiene los remitentes confiables, OC_BUYERS el subconjunto autorizado a emitir y CORREO_IA_SENDERS el subconjunto permitido para fragmentos de texto en OpenRouter. Se separan por comas. Con las listas vacías los mensajes van a revisión. Reinicia con scripts/correo.ps1 -SkipBuild tras configurar. No ejecutes el asistente OAuth para IMAP.

## Alternativa con OAuth
# Gmail y OpenRouter en ObraSync

Configurar GMAIL_MAILBOX=compras@example.com en .env antes de autorizar. Se rechazan otras cuentas.

En la instalación local del puerto 8083 el servicio ya está instalado. El asistente requiere un cliente OAuth de Google de tipo escritorio y permisos para el buzón. No solicita contraseña, no usa Outlook y no envía correos. No guardes el JSON de cliente dentro del repositorio.

1. En [Google Cloud](https://console.cloud.google.com/apis/library/gmail.googleapis.com) habilita Gmail API. Configura la pantalla de consentimiento y, si corresponde, añade tu dirección como usuario de prueba. En [Clientes](https://console.cloud.google.com/auth/clients) crea un cliente de escritorio y descarga el JSON.
2. Crea la etiqueta ObraSync en Gmail y configura un filtro que la aplique a los mensajes de compras y respuestas. La autorización gmail.readonly otorga lectura de todo el buzón. El filtro por etiqueta se aplica en el programa. El servicio comienza con mensajes nuevos desde la autorización. No importa el histórico del buzón.
3. Desde PowerShell, en la raíz de deploypilla-main, ejecuta `.\scripts\conectar-gmail.ps1`. Selecciona el JSON, indica remitentes de compras, proveedores y el subconjunto de remitentes para OpenRouter. Se reemplazan OC_BUYERS, GMAIL_SENDERS y CORREO_IA_SENDERS en el .env local (también afectan al buzón Graph si se usa). Aprueba en Google usando el navegador de ese mismo equipo. El asistente usa PKCE y el puerto local 8765 por cinco minutos. El token de renovación se conserva en el volumen privado de correo. Si la autorización caduca repite el asistente. Revoca el permiso desde tu cuenta de Google para desvincular.
4. Verifica en http://localhost:8094/health que gmail sea true y gmail_sync tenga una fecha UNIX reciente. El primero indica existencia de autorización, el segundo, sincronización. Si falta el último comprueba la etiqueta y los registros de Docker.
5. Los remitentes deben coincidir con usuarios y roles activos. Se exige verificación DMARC de Gmail en el mensaje además de la lista local. Si falta, se deriva a revisión sin enviar a OpenRouter. Para uso institucional valida las reglas de autenticación y delegación con tu administrador.

La sincronización usa historyId y recuperación por fecha de autorización ante un cursor vencido. Se omiten enviados, borradores, spam y papelera. En caso de consulta ambigua, el agente comparte con el modelo configurado en LLM_MODEL solo líneas de pedido seleccionadas de cuerpo y PDF, hasta 4000 caracteres, con eliminación básica de emails y números largos. No se garantiza anonimización completa. No envía el binario. La sugerencia no actualiza automáticamente la orden. Con CORREO_IA=local o sin remitentes autorizados para la nube se usa Ollama. Una caída de OpenRouter activa el mismo respaldo. El webhook de WhatsApp sigue siendo independiente.

Pruebas sin acceso al buzón, con el agente funcionando:

```powershell
docker compose -f docker-compose.yml -f docker-compose.override.yml -f compose.correo.yml exec -T correo python3 agent/test_gmail.py
```

[Guía de Google](https://developers.google.com/workspace/gmail/api/quickstart/python) · [Sincronización incremental](https://developers.google.com/workspace/gmail/api/guides/sync)
