# Tareas: Voz con modelo de audio

## pedidos
- [x] pedidos.15 Backend: `VozService` (síntesis por streaming con verificación de fidelidad, transcripción), rutas públicas `/api/enlace/hablar` y `/api/enlace/escuchar`, config `LLM_VOZ_MODEL`/`LLM_VOZ_VOZ`, `docker-compose.yml` y `.env.example`
- [x] pedidos.16 Frontend: grabación con corte por silencio, conversión a WAV 16 kHz, reproducción del audio del modelo, respaldo a la voz del navegador
- [x] pedidos.17 Verificación: ida y vuelta texto → voz → texto con el modelo real; guarda de fidelidad (4/5 fieles, 1 al respaldo); canal completo en navegador con micrófono simulado (grabar → transcribir → propuesta lista para confirmar)
  - Conversación continua: el agente habla y vuelve a escuchar solo (estado visible, pausa tras 3 silencios, desbloqueo de audio con el toque, respaldo a la voz del navegador si el audio se bloquea).
  - Pendiente: probar con un micrófono y parlantes reales en un celular (requiere HTTPS).

## Cierre
- [x] Aplicar al spec `openspec/specs/pedidos/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-19-agregar-voz-modelo-audio/`
