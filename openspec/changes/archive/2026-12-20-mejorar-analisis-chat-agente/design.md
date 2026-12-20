# Design

## Context
Chat-agente usa reglas antes del modelo y devuelve bloques fijos. Su especificación inicial está archivada sin sincronización.

## Goals / Non-Goals
Producir una conclusión útil para la decisión solicitada. No editar órdenes, contactar terceros ni modificar permisos.

## Decisions
- chat-agente: calcular hallazgos por métrica y referencias visibles con cantidades por material cuando existan. Distinguir problemas pendientes de antecedentes históricos.
- chat-agente: pasar al modelo configurado hechos agregados con identificadores temporales y objetivo de la consulta, sin filas crudas, contactos, texto de documentos ni historial. Permitir priorización estructurada y validar referencias antes de presentar evidencia local.
- chat-agente: conservar filtros y foco de repreguntas, ofrecer análisis local en ausencia de IA y el desglose completo bajo petición.

## Risks / Trade-offs
No equiparar porcentajes de un solo caso a recurrencia. Limitar llamadas y validar la salida del modelo; no ejecutar instrucciones generadas.
