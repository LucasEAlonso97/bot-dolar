@echo off
setlocal
REM El bot deja de arrancar solo con Windows. No lo detiene si esta corriendo
REM (para eso, detener.bat) y deja MySQL instalado como servicio.

net session >nul 2>&1
if errorlevel 1 (
  echo Hace falta permiso de administrador. Acepta el aviso de Windows que va a aparecer.
  powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
  exit /b
)

schtasks /Delete /TN "Bot del Dolar" /F >nul 2>&1
if errorlevel 1 (
  echo El inicio automatico no estaba activado.
) else (
  echo Listo: el bot ya no arranca solo con Windows.
)
echo.
echo MySQL sigue instalado como servicio. Si queres sacarlo, abri el panel de XAMPP
echo como administrador y toca la X verde al lado de MySQL.
pause
