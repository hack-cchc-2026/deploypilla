# Tareas: Abrir enlace vigente

## orquestador
- [x] orquestador.7 BD: migración `010_orquestador_abrir.sql` (`TokenCifrado`)
- [x] orquestador.8 Backend: cifrado/descifrado del token, `OrquestadorService::abrir`, ruta autenticada `GET /api/orquestador/abrir`, `puedeAbrir` en el listado
- [x] orquestador.9 Frontend: botón **Abrir** en los enlaces vigentes (pestaña nueva; "No reabrible" para los emitidos antes)
- [x] orquestador.10 Verificación: 11 pruebas de API (URL idéntica a la emitida, página operativa, permisos 401/403, id inválido/inexistente, token no visible en la BD, sin token guardado y valor corrupto → 409, revocado y vencido → 410) y prueba con clic real en navegador

## Cierre
- [x] Delta aplicado a `openspec/specs/orquestador/spec.md`
