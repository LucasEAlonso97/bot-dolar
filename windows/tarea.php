<?php
declare(strict_types=1);

/**
 * Genera el XML de la tarea programada "Bot del Dolar" para el Programador de tareas de Windows.
 * Lo usa activar-inicio-automatico.bat:  php tarea.php <archivo-salida.xml>
 *
 * Se usa XML (y no solo "schtasks /SC ONLOGON") porque así se pueden desactivar dos
 * opciones que Windows trae por defecto y que cortarían el bot:
 *   - "Detener la tarea si se ejecuta más de 3 días"
 *   - "Detener si la computadora pasa a usar batería" (en notebooks)
 */

$salida = $argv[1] ?? null;
if ($salida === null) {
    fwrite(STDERR, "Uso: php tarea.php <archivo-salida.xml>\n");
    exit(1);
}

$raiz    = dirname(__DIR__);
$phpWin  = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'php-win.exe';
$bot     = $raiz . DIRECTORY_SEPARATOR . 'bot.php';
$usuario = (getenv('USERDOMAIN') ?: '') !== ''
    ? getenv('USERDOMAIN') . '\\' . getenv('USERNAME')
    : (string) getenv('USERNAME');

if (PHP_OS_FAMILY === 'Windows' && !is_file($phpWin)) {
    fwrite(STDERR, "No encontré $phpWin\n");
    exit(1);
}

$x = fn(string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

$xml = <<<XML
<?xml version="1.0" encoding="UTF-16"?>
<Task version="1.2" xmlns="http://schemas.microsoft.com/windows/2004/02/mit/task">
  <RegistrationInfo>
    <Description>Bot del Dólar para Telegram. Corre bot.php en segundo plano al iniciar sesión.</Description>
  </RegistrationInfo>
  <Triggers>
    <LogonTrigger>
      <Enabled>true</Enabled>
      <UserId>{$x($usuario)}</UserId>
      <Delay>PT30S</Delay>
    </LogonTrigger>
  </Triggers>
  <Principals>
    <Principal id="Author">
      <UserId>{$x($usuario)}</UserId>
      <LogonType>InteractiveToken</LogonType>
      <RunLevel>LeastPrivilege</RunLevel>
    </Principal>
  </Principals>
  <Settings>
    <MultipleInstancesPolicy>IgnoreNew</MultipleInstancesPolicy>
    <DisallowStartIfOnBatteries>false</DisallowStartIfOnBatteries>
    <StopIfGoingOnBatteries>false</StopIfGoingOnBatteries>
    <AllowHardTerminate>true</AllowHardTerminate>
    <StartWhenAvailable>true</StartWhenAvailable>
    <RunOnlyIfNetworkAvailable>false</RunOnlyIfNetworkAvailable>
    <IdleSettings>
      <StopOnIdleEnd>false</StopOnIdleEnd>
      <RestartOnIdle>false</RestartOnIdle>
    </IdleSettings>
    <AllowStartOnDemand>true</AllowStartOnDemand>
    <Enabled>true</Enabled>
    <Hidden>false</Hidden>
    <RunOnlyIfIdle>false</RunOnlyIfIdle>
    <WakeToRun>false</WakeToRun>
    <ExecutionTimeLimit>PT0S</ExecutionTimeLimit>
    <Priority>7</Priority>
    <RestartOnFailure>
      <Interval>PT1M</Interval>
      <Count>999</Count>
    </RestartOnFailure>
  </Settings>
  <Actions Context="Author">
    <Exec>
      <Command>{$x($phpWin)}</Command>
      <Arguments>"{$x($bot)}" --servicio</Arguments>
      <WorkingDirectory>{$x($raiz)}</WorkingDirectory>
    </Exec>
  </Actions>
</Task>
XML;

// El Programador de tareas espera el XML en UTF-16 con BOM.
$xml = str_replace("\n", "\r\n", $xml);
file_put_contents($salida, "\xFF\xFE" . mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8'));
echo "XML de la tarea generado en $salida\n";
