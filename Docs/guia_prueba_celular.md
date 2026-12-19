# Guía: probar ObraSync desde el celular (con voz)

Para quién: quien prueba la aplicación desde un celular Android o iPhone, conectado por Tailscale a la PC que corre ObraSync.
Tiempo: unos 15 minutos.

---

## 0. Antes de empezar (en la PC)

Confirme que está todo encendido:

| Qué | Cómo comprobarlo | Debe decir |
|---|---|---|
| PC encendida y sin suspenderse | — | — |
| Docker corriendo | `docker ps` | `sgr_base_app`, `sgr_base_mensajeria` y `sgr_base_sqlserver` en **Up** |
| Tailscale conectado | icono de Tailscale | Conectado |
| Publicación HTTPS activa | `tailscale serve status` | `https://ipedevmovil.tail4c983d.ts.net (tailnet only)` |
| Dirección de los enlaces | `APP_URL` en el `.env` | `https://ipedevmovil.tail4c983d.ts.net` |

Si cambió algo en el `.env`, recree los contenedores: `docker compose up -d app_php mensajeria_worker`.

## 1. Preparar el celular

1. Instale **Tailscale** y entre con la **misma cuenta** que usa la PC.
2. Verifique que Tailscale diga **Conectado** (la PC `ipedevmovil` debe aparecer en la lista de dispositivos).
3. Use **Chrome** (Android) o **Safari** (iPhone). Para la voz, mejor con **audífonos**: así el micrófono no capta la voz del asistente.

## 2. Abrir la aplicación

1. En el navegador del celular abra: **https://ipedevmovil.tail4c983d.ts.net**
2. Inicie sesión con el usuario de prueba **comprador@demo.cl** (la clave de demo la tiene quien instaló el sistema).
3. Debe ver el menú con **Orquestador, Pedidos, Proveedores y Obras**.

> Siempre con `https://`. Si el navegador muestra una pantalla de error, revise la sección 7.

## 3. Generar el enlace del orquestador

1. Menú **Orquestador → Generar enlace**.
2. En **Orden de compra del enlace** deje *Nueva orden: se reserva el próximo número* (o elija una orden en borrador/devuelta para corregirla).
3. Pulse **Generar enlace**. Anote el número que aparece (por ejemplo `OC-2026-00031`).
4. Pulse **Abrir**. Se abre la conversación en otra pestaña.

Qué debe ver: arriba, el número de la orden y la etiqueta **Reservada**; el saludo del asistente (con un aviso si hay órdenes atrasadas o en riesgo).

## 4. Pruebas de voz (las importantes)

Pulse **🔈 Conversar por voz**, acepte el permiso del **micrófono** y espere a que diga *"Escuchando… hable ahora"*. Hable con naturalidad, a unos 20–30 cm del celular.

| # | Diga | Debe ocurrir |
|---|---|---|
| 1 | "Quiero ingresar una orden para Ferretería Demo en la obra Torre Norte con doce baldes de pintura" | Aparece **lo que dijo** en el chat, la tarjeta del borrador se llena y el asistente pide lo que falta (ventana de entrega, quién recibe, plazo de pago) |
| 2 | Haga una **pausa de 1–2 segundos** en medio de una frase | La frase no se corta en dos turnos |
| 3 | "Entrega el próximo lunes entre las nueve y las once, recibe Pedro Soto, pago a treinta días" | El borrador se completa y pide **confirmar** |
| 4 | "Sí" (o pulse el botón **Confirmar**) | Dice que ingresó la orden con **el número reservado**; el encabezado pasa a **Borrador** |
| 5 | "Cambia el plazo de pago a cuarenta y cinco días" (sin decir el número) | Modifica **esa** orden; pide confirmar |
| 6 | "Sí" y luego "sí" a *¿La envío a aprobación?* | Queda **Pendiente de aprobación** |
| 7 | "¿Qué riesgos hay?" | Lista las órdenes atrasadas o en riesgo y qué hacer |
| 8 | "¿Cuándo se puede entregar en la obra Torre Norte?" | Responde los horarios de recepción de la obra |

**Si algo no se entiende bien**, anote: *lo que dijo* y *lo que apareció en pantalla*. Con eso se ajusta.

## 5. Pruebas adicionales (opcionales)

- **Voz baja / ruido:** repita la prueba 1 hablando bajo o con ruido de fondo (TV, calle). Debe entender igual, quizá con un poco más de espera.
- **Sin voz:** escriba los mismos mensajes en el chat; el resultado debe ser el mismo.
- **Proveedor nuevo por voz:** "Registra al proveedor Aceros del Sur, rubro fierros, paga a sesenta días, correo ventas arroba aceros punto cl" → pide confirmar y lo crea.
- **Choque de calendario:** pida entrega a una hora que ya tiene otra orden en una obra con capacidad 1 → debe proponer el próximo espacio libre.
- **Enlace vencido:** un enlace revocado o vencido debe mostrar "Enlace no disponible".

## 6. Qué comprobar al terminar

- [ ] La voz del asistente se oyó clara y completa.
- [ ] El micrófono entendió las frases (cantidades y horas con números).
- [ ] La orden quedó con el **número reservado** y cambió de estado en la lista del Orquestador (en la PC o el celular).
- [ ] Nada se registró sin pedir confirmación.
- [ ] Tiempo de espera por turno aceptable (≈ 5–8 s con voz; es más lento que el texto).

## 7. Si algo falla

| Síntoma | Causa probable | Qué hacer |
|---|---|---|
| La página no abre | Tailscale desconectado en el celular o la PC | Conectar Tailscale en ambos; probar `https://ipedevmovil.tail4c983d.ts.net` |
| Pantalla de error de seguridad | Escribió `http://` | Usar `https://` |
| "Permita el uso del micrófono" | Permiso denegado | Candado de la barra de direcciones → Permisos → Micrófono → Permitir; recargar |
| No aparece el botón de voz | Navegador sin micrófono o sin HTTPS | Usar Chrome/Safari y `https://` |
| El asistente se interrumpe solo o se escucha eco | Parlante abierto | Usar audífonos |
| "No alcancé a escucharlo" | Habló muy bajo o muy lejos, o hay mucho ruido | Acercar el celular y repetir |
| Entiende mal una palabra | Nombre poco común | Repetirlo, o escribirlo en el chat |
| "Enlace no disponible" | Venció (12 h) o fue revocado | Generar uno nuevo |
| Los enlaces dicen `localhost` | `APP_URL` mal puesto | Corregir `APP_URL` en el `.env` y recrear contenedores |
| El asistente solo responde con la voz del navegador | Falló el modelo de voz | Revisar saldo y clave de OpenRouter |

**Revisar registros en la PC**

- Servidor: `docker logs --tail 50 sgr_base_app`
- Procesos en segundo plano (alertas): `docker logs --tail 50 sgr_base_mensajeria`
- Errores de la aplicación: `storage/logs/app-AAAA-MM-DD.log`

## 8. Datos útiles

- **Modelos de IA** (en el `.env`): texto `LLM_MODEL`, oído `LLM_STT_MODEL` (Qwen Omni con respaldo), voz del asistente `LLM_VOZ_MODEL`.
- **Costo:** un turno de voz completo cuesta cerca de **US$ 0,001**; una orden completa, alrededor de **US$ 0,01**.
- **Seguridad del enlace:** quien tenga el enlace actúa como el comprador, **no lo comparta**. Vale 12 horas y se puede revocar desde el módulo Orquestador.
- **Datos de prueba:** las órdenes creadas en las pruebas quedan en la base (el historial de órdenes no se puede borrar). Use obras y proveedores de demo.
