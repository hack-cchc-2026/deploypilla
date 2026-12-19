$ErrorActionPreference='Stop'
Set-Location (Join-Path $PSScriptRoot '..')
$path=(Resolve-Path .env).Path
function Set-TelegramSetting([string]$key,[string]$value) {
    $s=[IO.File]::ReadAllText($path)
    $pattern="(?m)^$key=[^\r\n]*"
    if ([regex]::Matches($s,$pattern).Count -ne 1) {throw "Revisa $key en .env"}
    [IO.File]::WriteAllText($path,($s -replace $pattern,"$key=$value"))
}
function Restart-ObraSyncBot {
    docker compose up -d --no-deps --no-build --wait app_php mensajeria_worker
    if ($LASTEXITCODE) {throw 'Revisa Docker Desktop.'}
}
$token=[regex]::Match([IO.File]::ReadAllText($path),'(?m)^TELEGRAM_BOT_TOKEN=([^\r\n]*)').Groups[1].Value.Trim()
if (!$token) {
    $secure=Read-Host 'Pega el token del bot de @BotFather (entrada oculta)' -AsSecureString
    try {$token=[Net.NetworkCredential]::new('', $secure).Password.Trim()} finally {$secure.Dispose()}
}
if ($token -notmatch '^[0-9]+:[A-Za-z0-9_-]+$') {throw 'Formato de token incorrecto.'}
try {
    $bot=Invoke-RestMethod -Method Post -Uri "https://api.telegram.org/bot$token/getMe" -TimeoutSec 15
    $hook=Invoke-RestMethod -Method Post -Uri "https://api.telegram.org/bot$token/getWebhookInfo" -TimeoutSec 15
} catch {throw 'No se pudo verificar el bot. Comprueba el token y la conexion.'}
if (!$bot.ok -or !$hook.ok -or $hook.result.url) {throw 'Bot sin validar o con webhook activo. Usa un bot exclusivo para ObraSync.'}
Set-TelegramSetting TELEGRAM_BOT_TOKEN $token
$token=$null
Restart-ObraSyncBot
Write-Host "Entra a https://t.me/$($bot.result.username) y escribe /id por privado."
$chat=Read-Host 'Pega solo tu ID numerico de Telegram'
if ($chat -notmatch '^[1-9][0-9]{0,17}$') {throw 'ID incorrecto'}
$email=(Read-Host 'Correo de tu usuario interno de ObraSync').Trim()
if ($email -notmatch '^[a-zA-Z0-9._+-]+@[a-zA-Z0-9.-]+$') {throw 'Correo invalido'}
$raw=[regex]::Match([IO.File]::ReadAllText($path),'(?m)^TELEGRAM_USERS=([^\r\n]*)').Groups[1].Value.Trim().Trim("'")
$users=$raw | ConvertFrom-Json
if ($users.$chat -and $users.$chat -ne $email) {throw 'Este ID ya esta asociado a otra cuenta.'}
$users | Add-Member -NotePropertyName $chat -NotePropertyValue $email -Force
Set-TelegramSetting TELEGRAM_USERS ("'"+($users | ConvertTo-Json -Compress)+"'")
Restart-ObraSyncBot
Write-Host 'Vinculo configurado. Prueba en el bot: Que llega a Torre Norte?'
