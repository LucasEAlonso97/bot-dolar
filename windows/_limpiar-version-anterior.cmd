@echo off
REM Saca lo que instalaba la version anterior de estos scripts (acceso directo en
REM la carpeta Inicio y el servicio en PowerShell). Si no existe, no hace nada.
del "%APPDATA%\Microsoft\Windows\Start Menu\Programs\Startup\Bot del Dolar.lnk" >nul 2>&1
powershell -NoProfile -Command "Get-CimInstance Win32_Process | Where-Object { $_.ProcessId -ne $PID -and (($_.Name -eq 'powershell.exe' -and $_.CommandLine -like '*servicio.ps1*') -or ($_.Name -eq 'php.exe' -and $_.CommandLine -like '*bot.php*')) } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }" >nul 2>&1
exit /b 0
