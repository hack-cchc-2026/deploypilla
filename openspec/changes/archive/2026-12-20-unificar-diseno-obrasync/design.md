# Design

## Context
La SPA comparte app.css, navegación dinámica y componentes. El formulario se renderiza desde app.js y el panel desde router.js.

## Goals / Non-Goals
Mejorar orientación, lectura y confianza visual sin alterar contratos de datos, rutas ni identidad del producto.

## Decisions
- autenticacion: ilustración vectorial de obra, paleta azul de la marca y mensajes claros sin afirmaciones de seguridad no comprobadas.
- dashboard: menú azul profundo y espacio de trabajo claro; resaltar sección activa, accesos por permiso y cifras reales. Tipografía, foco, estados y superficies coherentes en componentes compartidos.

## Risks / Trade-offs
Conservar selectores existentes, evitar desbordes y comprobar tablas, modales, formularios y chat en anchos reducidos.
