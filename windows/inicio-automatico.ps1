# Activa o desactiva que el bot arranque solo cuando iniciás sesión en Windows.
#   inicio-automatico.ps1 activar
#   inicio-automatico.ps1 desactivar
# Crea un acceso directo en la carpeta "Inicio" de Windows (no necesita permisos de administrador).

param([ValidateSet('activar', 'desactivar')][string]$Accion = 'activar')

$Servicio = Join-Path $PSScriptRoot 'servicio.ps1'
$Raiz     = Split-Path -Parent $PSScriptRoot
$Atajo    = Join-Path ([Environment]::GetFolderPath('Startup')) 'Bot del Dolar.lnk'

if ($Accion -eq 'desactivar') {
    if (Test-Path $Atajo) {
        Remove-Item $Atajo -Force
        Write-Host 'Listo: el bot ya no arranca solo con Windows.' -ForegroundColor Yellow
    } else {
        Write-Host 'El inicio automático no estaba activado.'
    }
    exit 0
}

$shell = New-Object -ComObject WScript.Shell
$acceso = $shell.CreateShortcut($Atajo)
$acceso.TargetPath       = Join-Path $env:WINDIR 'System32\WindowsPowerShell\v1.0\powershell.exe'
$acceso.Arguments        = "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$Servicio`""
$acceso.WorkingDirectory = $Raiz
$acceso.WindowStyle      = 7   # minimizado
$acceso.Description      = 'Bot del Dólar (Telegram)'
$acceso.Save()

Write-Host 'Listo: el bot va a arrancar solo cada vez que inicies sesión en Windows.' -ForegroundColor Green
Write-Host "Acceso directo creado en: $Atajo"
