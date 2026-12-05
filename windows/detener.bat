@echo off
setlocal
REM Detiene el bot. MySQL queda prendido.
call "%~dp0_comun.cmd" || (pause & exit /b 1)

if not exist "%RAIZ%\bot.pid" goto :no_corre
set /p PIDBOT=<"%RAIZ%\bot.pid"
tasklist /FI "PID eq %PIDBOT%" /NH | find /I "php" >nul
if errorlevel 1 goto :no_corre

taskkill /PID %PIDBOT% /F >nul
del "%RAIZ%\bot.pid" >nul 2>&1
echo Bot detenido.
pause
exit /b 0

:no_corre
echo El bot no estaba corriendo.
pause
