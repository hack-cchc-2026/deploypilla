param([string]$Cliente)
if (!$Cliente) {
    Add-Type -AssemblyName System.Windows.Forms
    $pick=New-Object System.Windows.Forms.OpenFileDialog
    $pick.Title='Selecciona el JSON OAuth de Google de tipo Escritorio'
    $pick.Filter='Google OAuth (*.json)|*.json'
    if ($pick.ShowDialog() -ne 'OK') {return}
    $Cliente=$pick.FileName
}
$ErrorActionPreference='Stop'
$file=(Resolve-Path -LiteralPath $Cliente).Path
Set-Location (Join-Path $PSScriptRoot '..')
$compose=@('compose','-f','docker-compose.yml')
if(Test-Path docker-compose.override.yml){$compose+=@('-f','docker-compose.override.yml')}
$compose+=@('-f','compose.correo.yml')
if (!(Get-Content -Raw -LiteralPath $file | ConvertFrom-Json).installed.client_id) {
    throw 'Selecciona un cliente OAuth de tipo Escritorio'
}
function Read-Correos([string]$mensaje) {
    $items=(Read-Host $mensaje).ToLowerInvariant().Split(',') | ForEach-Object {$_.Trim()} | Where-Object {$_}
    foreach($addr in $items) {
        if($addr -notmatch '^[a-z0-9._+-]+@[a-z0-9.-]+\.[a-z]{2,}$'){ throw "Correo no valido" }
    }
    return $items
}
$compras=@(Read-Correos 'Emails de compradores de ObraSync separados por coma')
$proveedores=@(Read-Correos 'Emails de proveedores de ObraSync separados por coma')
$lista=@($compras+$proveedores | Sort-Object -Unique)
if (!$lista.Count){throw 'Indica al menos un remitente autorizado'}
$ia=@(Read-Correos 'De esos emails, cuales autorizas para extractos en OpenRouter (coma, vacio para ninguno)')
foreach($email in $ia){if($email -notin $lista){throw 'Remitente no autorizado'}}
Get-Content -Raw -LiteralPath $file | docker @compose run -T --rm --no-deps -p 127.0.0.1:8765:8765 correo python3 agent/google_auth.py | ForEach-Object {
    if ($_.StartsWith('https://accounts.google.com/o/oauth2/v2/auth?')) {
        Start-Process -FilePath $_
    }
}
if ($LASTEXITCODE) { throw 'No se completo la autorizacion de Google' }
docker @compose up -d --no-deps --force-recreate --wait correo
if ($LASTEXITCODE) { throw 'No se pudo iniciar el agente' }
Invoke-RestMethod http://localhost:8094/health
