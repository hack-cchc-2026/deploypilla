## ADDED Requirements

### Requirement: Recordatorios por silencio
Mensajería SHALL encolar un correo por intervalo cumplido y etapa sin respuesta, con orden, obra, tarea y enlace en HTML y texto. El máximo no incluye el aviso original ni los reintentos SMTP.

#### Scenario: Sin respuesta
- **WHEN** vence el intervalo desde el inicio de la etapa o último envío y no se alcanzó el límite
- **THEN** se encola una sola vez aunque coincidan ciclos, sin ráfaga de envíos atrasados.

#### Scenario: Respuesta o cambio antes de enviar
- **WHEN** llega respuesta humana del destinatario al hilo de la etapa, cambia el responsable o el estado, se pausa o se agota el límite
- **THEN** no se entrega un recordatorio obsoleto y no se avanza automáticamente el pedido. La apertura del enlace y los mensajes automáticos no son respuestas.

#### Scenario: Fallo transitorio
- **WHEN** falla SMTP
- **THEN** se reintenta el mismo mensaje revalidando la etapa sin consumir otro recordatorio ni registrar tokens en auditoría.
