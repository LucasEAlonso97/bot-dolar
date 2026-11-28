@echo off
REM Prende el bot en segundo plano (sin ventanas). Si ya estaba andando, no hace nada.
start "" powershell -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "%~dp0servicio.ps1"
echo Iniciando el bot en segundo plano...
timeout /t 8 /nobreak >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0estado.ps1"
pause
