@echo off
setlocal
REM Prende el bot en segundo plano, sin ventanas. Si ya estaba andando, no hace nada.
call "%~dp0_comun.cmd" || (pause & exit /b 1)
call "%~dp0_limpiar-version-anterior.cmd"

start "" "%PHPWIN%" "%RAIZ%\bot.php" --servicio
echo Iniciando el bot en segundo plano...
timeout /t 6 /nobreak >nul
"%PHP%" "%RAIZ%\bot.php" --estado
pause
