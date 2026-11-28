@echo off
REM Muestra si el bot esta andando y las ultimas lineas del log.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0estado.ps1"
pause
