# Detiene el bot y el servicio que lo mantiene corriendo. MySQL queda prendido.

$Raiz       = Split-Path -Parent $PSScriptRoot
$PidArchivo = Join-Path $Raiz 'bot.pid'
$Log        = Join-Path $Raiz 'bot.log'
$algo       = $false

# 1. El servicio (PowerShell). Primero, para que no vuelva a levantar el bot.
if (Test-Path $PidArchivo) {
    $id = [int]((Get-Content $PidArchivo -Raw).Trim())
    $proc = Get-Process -Id $id -ErrorAction SilentlyContinue
    if ($proc -and $proc.ProcessName -match 'powershell|pwsh') {
        Stop-Process -Id $id -Force
        $algo = $true
    }
    Remove-Item $PidArchivo -Force
}

# 2. El bot (php.exe bot.php) de esta carpeta
Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" |
    Where-Object { $_.CommandLine -match 'bot\.php' } |
    ForEach-Object {
        Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue
        $algo = $true
    }

if ($algo) {
    $linea = '[{0}] [servicio] Bot detenido a mano.' -f (Get-Date -Format 'dd/MM HH:mm:ss')
    [System.IO.File]::AppendAllText($Log, $linea + "`r`n", (New-Object System.Text.UTF8Encoding($false)))
    Write-Host 'Bot detenido.' -ForegroundColor Yellow
} else {
    Write-Host 'El bot no estaba corriendo.'
}
