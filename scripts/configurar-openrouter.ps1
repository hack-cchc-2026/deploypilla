$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..')
$path = (Resolve-Path .env).Path
$contenido = [IO.File]::ReadAllText($path)
if ($contenido -notmatch '(?m)^LLM_PROVIDER=openrouter\s*$' -or $contenido -notmatch '(?m)^LLM_API_KEY=') {
    throw 'Primero configura OpenRouter en .env'
}
$secreto = Read-Host 'Pega la nueva clave de OpenRouter y presiona Enter' -AsSecureString
try {
    $clave = [Net.NetworkCredential]::new('', $secreto).Password
    if ($clave -notmatch '^sk-or-[a-zA-Z0-9_-]{20,}$') { throw 'Formato de clave incorrecto' }
    [IO.File]::WriteAllText($path, ($contenido -replace '(?m)^LLM_API_KEY=[^\r\n]*', "LLM_API_KEY=$clave"))
} finally {
    $clave = $null
    $contenido = $null
    $secreto.Dispose()
}
docker compose up -d --no-build --no-deps app_php mensajeria_worker
if ($LASTEXITCODE) { throw 'Revisa Docker Desktop y vuelve a ejecutar el script.' }
Write-Host 'Clave guardada en .env y servicios actualizados.'
