@echo off
REM Variables comunes para los scripts de esta carpeta. No hace falta ejecutarlo a mano.
if not defined XAMPP_DIR set "XAMPP_DIR=C:\xampp"
for %%I in ("%~dp0..") do set "RAIZ=%%~fI"
set "PHP=%XAMPP_DIR%\php\php.exe"
set "PHPWIN=%XAMPP_DIR%\php\php-win.exe"
if not exist "%PHPWIN%" (
  echo No encontre PHP en %XAMPP_DIR%\php
  echo Si XAMPP esta en otra carpeta, crea la variable de entorno XAMPP_DIR con esa ruta.
  exit /b 1
)
exit /b 0
