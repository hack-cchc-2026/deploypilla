# Proposal

## Why
El equipo necesita consultar órdenes y comparar proveedores en una conversación privada, sin volver a introducir chat en los enlaces de operación.

## What Changes
- Crear un chat independiente para el rol activo ObraSync-Agente con conversaciones persistentes por usuario.
- Consultar OC, retiros y datos de desempeño autorizados, con seguimiento de contexto y referencias verificables.
- Separar preparación y stock de transporte y recepción. Indicar la muestra y los datos que faltan.

## Capabilities
### New Capabilities
- `chat-agente`: conversaciones privadas de consulta y análisis logístico.

### Modified Capabilities
Ninguna. No cambia el flujo operativo de Pedidos.

## Impact
Módulo afectado: chat-agente. Migración SQL Server, permisos GET y POST, menú y vista SPA. Lectura de datos de Pedidos sin efectuar transiciones, emitir enlaces ni enviar avisos.
