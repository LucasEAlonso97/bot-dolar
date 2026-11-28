# Muestra si el bot y MySQL están andando, y las últimas líneas del log.

$Raiz = Split-Path -Parent $PSScriptRoot
$Log  = Join-Path $Raiz 'bot.log'

$bot = Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" | Where-Object { $_.CommandLine -match 'bot\.php' }

$mysql = $false
$cliente = New-Object System.Net.Sockets.TcpClient
try { $cliente.Connect('127.0.0.1', 3306); $mysql = $true } catch {} finally { $cliente.Close() }

$atajo = Join-Path ([Environment]::GetFolderPath('Startup')) 'Bot del Dolar.lnk'

Write-Host ''
if ($bot) {
    Write-Host '  Bot:    funcionando' -ForegroundColor Green
} else {
    Write-Host '  Bot:    detenido' -ForegroundColor Red
}
if ($mysql) {
    Write-Host '  MySQL:  funcionando' -ForegroundColor Green
} else {
    Write-Host '  MySQL:  apagado' -ForegroundColor Red
}
if (Test-Path $atajo) {
    Write-Host '  Inicio automático con Windows: activado' -ForegroundColor Green
} else {
    Write-Host '  Inicio automático con Windows: desactivado' -ForegroundColor DarkGray
}

Write-Host ''
if (Test-Path $Log) {
    Write-Host '  Últimas líneas de bot.log:' -ForegroundColor Cyan
    Get-Content $Log -Tail 15 -Encoding UTF8 | ForEach-Object { Write-Host "  $_" }
} else {
    Write-Host '  Todavía no hay bot.log (el bot nunca corrió en segundo plano).'
}
Write-Host ''
