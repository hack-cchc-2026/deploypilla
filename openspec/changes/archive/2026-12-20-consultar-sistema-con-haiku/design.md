# Design

## Context
El módulo chat-agente ya tiene acceso por rol, historial privado y consultas de Pedidos. LLM_DOC_MODEL apunta a anthropic/claude-haiku-5.5, compatible con tools.

## Goals / Non-Goals
Sustituir la clasificación rígida por investigación de datos logísticos. No dar acceso directo a SQL ni habilitar escrituras operativas.

## Decisions
- chat-agente: cliente OpenRouter separado para conservar mensajes tool_calls y tool, limitar rondas, tiempo y volumen. No cambiar correo ni recordatorios.
- chat-agente: herramientas con parámetros permitidos para pedidos, obras, proveedores, retiros, líneas, eventos, alertas e indicadores. Resolver siempre el alcance en servidor. Excluir correos, tokens, documentos y observaciones libres.
- chat-agente: usar contexto breve del hilo propio. Preferir alias temporales y traducirlos localmente. Tratar resultados como datos, no instrucciones. Registrar la consulta sin incluir sus datos en logs.

## Risks / Trade-offs
Cada ronda implica latencia y consumo. Hacer explícitos resultados parciales y errores. Probar con transporte simulado y solo usar saldo tras autorización.
