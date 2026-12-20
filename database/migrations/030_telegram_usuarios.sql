-- ============================================================
-- 030_telegram_usuarios.sql — Vinculación de Telegram para
-- usuarios internos (sis.Usuarios): el repartidor y el
-- recepcionista reciben avisos operativos con su enlace.
-- Cambio OpenSpec: agregar-retiro-correo-telegram
-- Idempotente. Aplicar con: php scripts/apply_migrations.php  (o sqlcmd -f 65001)
-- ============================================================

IF COL_LENGTH('sis.Usuarios', 'TelegramChatId') IS NULL
    ALTER TABLE sis.Usuarios ADD TelegramChatId BIGINT NULL;
GO

IF COL_LENGTH('sis.Usuarios', 'TelegramCodigo') IS NULL
    ALTER TABLE sis.Usuarios ADD TelegramCodigo VARCHAR(32) NULL;
GO

IF COL_LENGTH('sis.Usuarios', 'TelegramCodigoExpira') IS NULL
    ALTER TABLE sis.Usuarios ADD TelegramCodigoExpira DATETIMEOFFSET NULL;
GO
