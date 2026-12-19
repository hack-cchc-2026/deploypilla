-- ============================================================
-- 010_orquestador_abrir.sql — Orquestador: poder volver a abrir un enlace vigente desde la pantalla de gestión
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

-- Token CIFRADO (AES-256-GCM con una clave derivada de TOKEN_SECRET), solo para el botón "Abrir" de enlaces vigentes.
-- La búsqueda y la validación siguen usando únicamente el hash: sin TOKEN_SECRET, la base sola no revela ningún enlace.
-- Los enlaces emitidos antes de esta migración quedan en NULL (no se pueden reabrir).
IF COL_LENGTH('prc.OrquestadorEnlaces', 'TokenCifrado') IS NULL
    ALTER TABLE prc.OrquestadorEnlaces ADD TokenCifrado NVARCHAR(400) NULL;
GO
