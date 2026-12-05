@echo off
setlocal
REM Deja todo listo para que el bot funcione solo:
REM   1. Instala MySQL de XAMPP como servicio de Windows (arranca solo con la compu).
REM   2. Crea la tarea "Bot del Dolar" en el Programador de tareas (al iniciar sesion).
REM   3. Prende el bot ahora.
REM Necesita permiso de administrador una sola vez (por el servicio de MySQL y la tarea).

net session >nul 2>&1
if errorlevel 1 (
  echo Hace falta permiso de administrador. Acepta el aviso de Windows que va a aparecer.
  powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
  exit /b
)

call "%~dp0_comun.cmd" || (pause & exit /b 1)
call "%~dp0_limpiar-version-anterior.cmd"

echo.
echo [1/3] MySQL como servicio de Windows...
sc query mysql >nul 2>&1
if errorlevel 1 (
  REM Si MySQL esta prendido a mano, se apaga para que lo tome el servicio.
  "%XAMPP_DIR%\mysql\bin\mysqladmin.exe" -u root shutdown >nul 2>&1
  timeout /t 3 /nobreak >nul
  "%XAMPP_DIR%\mysql\bin\mysqld.exe" --install mysql --defaults-file="%XAMPP_DIR%\mysql\bin\my.ini"
) else (
  echo       Ya estaba instalado.
)
sc config mysql start= auto >nul
net start mysql >nul 2>&1
sc query mysql | find "RUNNING" >nul
if errorlevel 1 (
  echo       ATENCION: el servicio de MySQL no arranco. Fijate que no haya otro MySQL
  echo       prendido ^(por ejemplo, desde el panel de XAMPP^) y volve a correr este archivo.
) else (
  echo       MySQL funcionando.
)

echo.
echo [2/3] Tarea programada "Bot del Dolar"...
"%PHP%" "%~dp0tarea.php" "%TEMP%\bot-dolar-tarea.xml" >nul || (echo       No se pudo generar la tarea. & pause & exit /b 1)
schtasks /Create /TN "Bot del Dolar" /XML "%TEMP%\bot-dolar-tarea.xml" /F >nul
if errorlevel 1 (
  echo       No se pudo crear la tarea programada.
  del "%TEMP%\bot-dolar-tarea.xml" >nul 2>&1
  pause
  exit /b 1
)
del "%TEMP%\bot-dolar-tarea.xml" >nul 2>&1
echo       Listo: el bot va a arrancar solo cada vez que inicies sesion.

echo.
echo [3/3] Prendiendo el bot...
schtasks /Run /TN "Bot del Dolar" >nul
timeout /t 8 /nobreak >nul
"%PHP%" "%RAIZ%\bot.php" --estado
pause
