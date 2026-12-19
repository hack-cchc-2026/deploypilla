# Propuesta: Voz del orquestador con un modelo de audio

## Módulos afectados
- `pedidos` — existente (orquestador por enlace).

## Por qué
La página del enlace usaba la voz del navegador (reconocimiento y síntesis nativos): depende del navegador, no funciona en varios y suena robótica. El usuario necesita que el asistente **hable** con un modelo de audio (OpenRouter, `openai/gpt-audio-mini`), no solo escriba.

## Qué cambia
- **Dos modelos con roles distintos**: `LLM_MODEL` (texto) entiende y propone; `LLM_VOZ_MODEL` (audio) pone la boca y el oído. Un modelo de audio no sirve como cerebro (rechaza peticiones de solo texto y exige streaming con salida de audio).
- **Escuchar**: la página graba el micrófono (corte automático al callar), lo convierte a WAV 16 kHz y el servidor lo transcribe con el modelo de audio.
- **Hablar**: el servidor sintetiza la respuesta (streaming PCM16 → WAV) y la página la reproduce.
- **Respaldo**: sin `LLM_VOZ_MODEL`, o si el audio falla o no es fiel, se usa la voz del navegador.

## Decisiones tomadas
- **Verificación de fidelidad del audio**: un modelo de audio es conversacional y a veces *contesta* en vez de leer ("Entendido, voy a leerlo…" o responde una pregunta). Cada audio se compara con su propia transcripción (que el modelo entrega en el stream); si no dice casi lo mismo, se descarta, se reintenta una vez y, si persiste, se usa la voz del navegador. Así nunca se informa algo distinto de lo que el sistema quiso decir. En pruebas: 4 de 5 frases leídas fielmente; la pregunta "¿Cómo va mi pedido?" cayó correctamente al respaldo.
- **El texto transcrito es un mensaje más**: pasa por el mismo asistente de texto y por la misma validación; el modelo de audio no decide ni ejecuta nada.
- **Límite de uso** por enlace subido a 24/min (un turno de voz = escuchar + chat + hablar).

## Impacto
- Backend: `VozService`; `POST /api/enlace/hablar` y `POST /api/enlace/escuchar` (públicas con token, como el resto del enlace); config `LLM_VOZ_MODEL`, `LLM_VOZ_VOZ`.
- Frontend: `enlace.js` (grabación, VAD, WAV, reproducción).
- Seguridad: las dos rutas exigen token válido, cuentan para el límite; `hablar` lee texto libre del cliente (máx. 700 caracteres) — riesgo de uso abusivo acotado por el token y el límite.

## Fuera de alcance
- Conversación de audio de extremo a extremo con el modelo (sin pasar por texto); reconocimiento sin conexión.
