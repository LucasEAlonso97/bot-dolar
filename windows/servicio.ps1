# Mantiene el Bot del Dólar corriendo en segundo plano.
# - Prende MySQL de XAMPP si está apagado.
# - Si el bot se cae (se cortó internet, un error, etc.), lo vuelve a levantar.
# - Guarda todo lo que pasa en bot.log, en la carpeta del proyecto.
# No hace falta correrlo a mano: usá iniciar.bat.

$ErrorActionPreference = 'Continue'

$Raiz       = Split-Path -Parent $PSScriptRoot
$Xampp      = if ($env:XAMPP_DIR) { $env:XAMPP_DIR } else { 'C:\xampp' }
$Php        = Join-Path $Xampp 'php\php.exe'
$Mysqld     = Join-Path $Xampp 'mysql\bin\mysqld.exe'
$MyIni      = Join-Path $Xampp 'mysql\bin\my.ini'
$PuertoDb   = 3306
$Log        = Join-Path $Raiz 'bot.log'
$LogViejo   = Join-Path $Raiz 'bot.old.log'
$PidArchivo = Join-Path $Raiz 'bot.pid'
$Utf8       = New-Object System.Text.UTF8Encoding($false)

function Escribir([string]$texto) {
    $linea = '[{0}] [servicio] {1}' -f (Get-Date -Format 'dd/MM HH:mm:ss'), $texto
    for ($i = 0; $i -lt 5; $i++) {
        try {
            [System.IO.File]::AppendAllText($Log, $linea + "`r`n", $Utf8)
            return
        } catch {
            Start-Sleep -Milliseconds 200   # el bot está escribiendo en el mismo archivo
        }
    }
}

function Rotar-Log {
    # Cuando bot.log pasa de 5 MB, se renombra a bot.old.log y empieza uno nuevo.
    try {
        if ((Test-Path $Log) -and (Get-Item $Log).Length -gt 5MB) {
            Move-Item $Log $LogViejo -Force -ErrorAction Stop
        }
    } catch {
        # si justo está en uso, se rota en la próxima vuelta
    }
}

function MySQL-Prendido {
    $cliente = New-Object System.Net.Sockets.TcpClient
    try {
        $cliente.Connect('127.0.0.1', $PuertoDb)
        return $true
    } catch {
        return $false
    } finally {
        $cliente.Close()
    }
}

function Asegurar-MySQL {
    if (MySQL-Prendido) { return }
    if (-not (Test-Path $Mysqld)) {
        Escribir "MySQL no está prendido y no encontré $Mysqld."
        return
    }
    Escribir 'Prendiendo MySQL...'
    Start-Process -FilePath $Mysqld -ArgumentList "--defaults-file=`"$MyIni`"", '--standalone' -WindowStyle Hidden
    for ($i = 0; $i -lt 30; $i++) {
        Start-Sleep -Seconds 1
        if (MySQL-Prendido) {
            Escribir 'MySQL prendido.'
            return
        }
    }
    Escribir 'MySQL no respondió después de 30 segundos.'
}

# ---- Solo una copia a la vez ----
$mutex = New-Object System.Threading.Mutex($false, 'Local\BotDolarServicio')
try {
    $libre = $mutex.WaitOne(0)
} catch [System.Threading.AbandonedMutexException] {
    $libre = $true   # el servicio anterior se cerró a la fuerza (por ejemplo con detener.bat)
}
if (-not $libre) {
    exit 0   # ya hay uno corriendo
}

Rotar-Log
Set-Content -Path $PidArchivo -Value $PID -Encoding ASCII
Escribir "Servicio iniciado (PID $PID)."

if (-not (Test-Path $Php)) {
    Escribir "No encontré PHP en $Php. Si XAMPP está en otra carpeta, definí la variable de entorno XAMPP_DIR."
    exit 1
}

$env:BOT_LOG = $Log
$espera = 10

while ($true) {
    Rotar-Log
    Asegurar-MySQL

    $inicio = Get-Date
    $proceso = Start-Process -FilePath $Php -ArgumentList 'bot.php' -WorkingDirectory $Raiz -WindowStyle Hidden -PassThru
    $null = $proceso.Handle   # necesario para poder leer ExitCode después
    $proceso.WaitForExit()
    $codigo = $proceso.ExitCode

    # Si anduvo un buen rato, se reinicia rápido; si se cae enseguida, se espera cada vez más (hasta 5 min).
    if (((Get-Date) - $inicio).TotalMinutes -gt 5) {
        $espera = 10
    } else {
        $espera = [Math]::Min($espera * 2, 300)
    }
    Escribir "El bot se detuvo (código $codigo). Lo reinicio en $espera segundos."
    Start-Sleep -Seconds $espera
}
