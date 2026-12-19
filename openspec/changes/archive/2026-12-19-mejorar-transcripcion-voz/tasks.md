# Tareas: Mejorar la transcripción de voz

## orquestador
- [x] orquestador.15 `LLM_STT_MODEL` con respaldo a `LLM_VOZ_MODEL`; contexto de nombres del negocio; limpieza de la salida
- [x] orquestador.16 Cliente de voz: umbral adaptativo, pausas tolerantes, normalización de volumen, espera tras el eco, indicador "Le escucho"
- [x] orquestador.17 Verificación: comparación de 7 modelos con audio limpio, bajo y con ruido; respaldo con modelo inexistente; navegador con micrófono simulado (voz al 12 %, ruido de fondo y pausa de 1,6 s → una sola frase completa, con nombres bien escritos)
  - Pendiente: probar con el micrófono real del celular.

## Cierre
- [x] Delta aplicado a `openspec/specs/orquestador/spec.md`
