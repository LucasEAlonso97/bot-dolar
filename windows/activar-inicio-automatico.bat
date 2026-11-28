@echo off
REM Hace que el bot arranque solo al iniciar sesion en Windows, y lo prende ahora.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0inicio-automatico.ps1" activar
start "" powershell -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "%~dp0servicio.ps1"
echo.
echo El bot ya quedo corriendo en segundo plano.
pause
