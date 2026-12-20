# Design

## Context
Pedidos registra estados, ventanas y líneas. Los indicadores existentes consideran puntual cualquier llegada anterior al límite superior. El chat debe distinguir una llegada anticipada de una dentro de la ventana.

## Goals / Non-Goals
Chat privado de análisis en escritorio y móvil. No operar pedidos, abrir documentos externos, enviar avisos ni alterar los enlaces.

## Decisions
- chat-agente: registrar el módulo para ObraSync-Agente; comprobar rol, permisos, visibilidad actual de Pedidos y propiedad por sesión en servidor. Guardar conversaciones y turnos en prc con contexto de filtros, fecha y auditoría sin texto sensible.
- chat-agente: usar interpretación de lenguaje natural acotada a consultas permitidas y resolución local para consultas comunes si falla el modelo. No ejecutar SQL generado. Obtener datos actuales con consultas parametrizadas, sin entregar filas ni historial al modelo.
- chat-agente: analizar por proveedor y fecha de registro en Chile. Para entregas usar retiros o una OC sin retiros. Calcular preparación desde inicio de preparación a listo para retiro, stock parcial según eventos, llegada real respecto de ambos límites e inspecciones con diferencias entre las resueltas. Mostrar bases, referencias y advertencias para muestras pequeñas.
- chat-agente: ofrecer preguntas sugeridas, nuevo chat, historial y respuestas legibles con referencias verificables. Mantener el contexto por conversación y renderizar texto de forma segura.

## Risks / Trade-offs
Una demo con una OC por proveedor no permite inferir recurrencia. Preguntar antes de confundir nombres parecidos. No sustituir entregas faltantes por ETA ni sumar unidades incompatibles.
