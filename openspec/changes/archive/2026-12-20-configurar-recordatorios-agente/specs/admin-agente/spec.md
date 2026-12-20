## Purpose
Administrar la frecuencia del seguimiento logístico y conocer el alcance real del agente.

## ADDED Requirements

### Requirement: Configuración de recordatorios
Administración SHALL permitir consultar y guardar activación, intervalo en minutos y máximo de correos por etapa con permisos independientes y auditoría.

#### Scenario: Guardar política
- **WHEN** un administrador guarda entre 5 y 10080 minutos y entre 1 y 10 recordatorios
- **THEN** el siguiente ciclo usa los valores sin reiniciar; una pausa impide nuevas entregas de recordatorios.

#### Scenario: Protección
- **WHEN** falta permiso o se proporcionan valores no válidos
- **THEN** se rechaza la operación sin alterar la configuración.

### Requirement: Habilidades y mejoras
El módulo SHALL separar las capacidades disponibles de las mejoras no implementadas.

#### Scenario: Consultar capacidades
- **WHEN** se abre Configuración del agente
- **THEN** se muestran las habilidades con sus condiciones y las propuestas futuras sin presentarlas como operativas.
