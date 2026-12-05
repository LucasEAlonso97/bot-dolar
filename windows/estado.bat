@echo off
setlocal
REM Muestra si el bot y MySQL estan andando, y las ultimas lineas del log.
call "%~dp0_comun.cmd" || (pause & exit /b 1)
"%PHP%" "%RAIZ%\bot.php" --estado
pause
