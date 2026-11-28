@echo off
REM El bot deja de arrancar solo con Windows (no lo detiene si esta corriendo).
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0inicio-automatico.ps1" desactivar
pause
