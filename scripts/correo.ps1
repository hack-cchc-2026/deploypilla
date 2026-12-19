param([switch]$TestOnly, [switch]$SkipBuild)
$ErrorActionPreference='Stop'
Set-Location (Join-Path $PSScriptRoot '..')
$compose=@('compose','-f','docker-compose.yml')
if(Test-Path docker-compose.override.yml){$compose+=@('-f','docker-compose.override.yml')}
$compose+=@('-f','compose.correo.yml')
function Invoke-CorreoDocker {
    & docker @compose @args
    if($LASTEXITCODE -ne 0){throw "Error Docker ($LASTEXITCODE)"}
}
if(!(Test-Path .env)){throw 'Configure .env primero.'}
if(!$SkipBuild){Invoke-CorreoDocker build correo}
Invoke-CorreoDocker up -d --wait db_sqlserver
if($TestOnly){
    $db='correo_test_'+[guid]::NewGuid().ToString('N').Substring(0,10)
    Write-Host "Base aislada de prueba $db"
    $run=@('run','--rm','--no-deps','-T','-e',"DB_NAME=$db",'-e','CORREO_OLLAMA_MODEL=', 'correo')
    Invoke-CorreoDocker @run php scripts/apply_migrations.php
    Invoke-CorreoDocker @run php scripts/seed_pedidos_demo.php | Out-Null
    Invoke-CorreoDocker @run python3 -u agent/test_cv.py
    exit 0
}
Invoke-CorreoDocker exec -T app_php php scripts/apply_migrations.php
Invoke-CorreoDocker up -d --no-deps --force-recreate --wait --wait-timeout 100 correo
Invoke-CorreoDocker ps correo
