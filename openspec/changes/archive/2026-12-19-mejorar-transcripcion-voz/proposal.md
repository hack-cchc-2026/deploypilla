# Cambio: Mejorar la captura y transcripción de la voz desde el celular

**Módulos:** `orquestador` (y `pedidos`, que comparte el cliente de voz)

## Problema
Desde un celular, el agente no entendía bien las indicaciones habladas. Causas encontradas:
1. El modelo de voz (`openai/gpt-audio-mini`) transcribe bien en silencio pero **se desploma con ruido de fondo** (en pruebas, ~100 % de error con ruido fuerte), mientras que otros modelos de audio se mantienen.
2. El cliente cortaba la grabación tras 1,4 s de silencio (las pausas al pensar partían la frase en dos turnos), usaba un umbral fijo de volumen (una voz baja o un celular lejos no se detectaba) y no subía el volumen del audio.
3. Empezaba a escuchar apenas terminaba de hablar el agente, captando su propio eco.
4. El transcriptor no conocía los nombres del negocio (obras, proveedores) ni cómo escribir cantidades, horas y números de orden.

## Cambio
- Nuevo `LLM_STT_MODEL` (modelo de transcripción, `google/gemini-3-flash-preview` recomendado; mucho más estable con ruido). Si falla o no existe, se usa automáticamente `LLM_VOZ_MODEL`. Costo medido: menos de US$ 0,001 por frase.
- La transcripción recibe los nombres de obras y proveedores como contexto, escribe cantidades y horas con dígitos y los números de orden como `OC-AAAA-NNNNN`, y se limpian los encabezados que algunos modelos agregan.
- Cliente de voz: umbral adaptativo al ruido del lugar (se mide el ruido en los primeros 0,5 s), el fin de frase espera 2 s de silencio, se ignoran ruidos de menos de 0,25 s, se pide cancelación de eco/ruido/volumen al celular, se normaliza el volumen antes de enviar (hasta 10 veces) y se espera 0,45 s tras la voz del agente antes de escuchar. La pantalla indica "Le escucho… siga hablando" cuando detecta voz.
