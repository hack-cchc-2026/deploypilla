# Tareas: Calendario de recepciones por obra

## obras
- [x] obras.7 BD: migración `009_obras_calendario.sql` (capacidad de recepción, índice de traslapes)
- [x] obras.8 Backend: reservas y `validarReserva`/`proponerHueco` en `ObrasModel`/`ObrasService`, endpoint de calendario, capacidad en el CRUD
- [x] obras.9 Pedidos: rechazar choques al crear/editar y recomprobar dentro de la transacción con la obra bloqueada
- [x] obras.10 Orquestador: no ingresar órdenes que chocan, ofrecer el hueco libre, informar capacidad y próximas recepciones
- [x] obras.11 Frontend: calendario semanal en `/obras`, campo de capacidad y ocupación del día en el formulario de orden
- [x] obras.12 Verificación: 23 pruebas de API (capacidad inválida, choque con capacidad 1, hueco sugerido, contigua, edición sin chocar consigo misma, capacidad 2, obra sin control, calendario y permisos, carrera de 3 reservas simultáneas: gana 1), conversación real del orquestador (choque con hueco sugerido, ventana libre, consulta de obra) y pantalla en navegador sin errores de JS

## Cierre
- [x] Aplicar el delta a `openspec/specs/obras/spec.md`
- [x] Mover el cambio a `changes/archive/2026-12-19-agregar-calendario-recepcion-obras/`
