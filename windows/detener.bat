@echo off
REM Detiene el bot. MySQL queda prendido.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0detener.ps1"
pause
