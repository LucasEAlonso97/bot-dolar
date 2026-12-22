<?php
declare(strict_types=1);

/**
 * Bot del Dólar — punto de entrada.
 *
 *   php bot.php             Corre el bot en esta consola (Ctrl+C para cortarlo)
 *   php bot.php --once      Procesa lo pendiente una sola vez y termina (para las pruebas)
 *   php bot.php --servicio  Modo segundo plano: no usa la consola, guarda todo en bot.log y,
 *                           si algo falla al arrancar (sin internet, MySQL apagado), reintenta solo.
 *                           Es el modo que usan los scripts de la carpeta windows/ con php-win.exe.
 *   php bot.php --estado    Muestra si el bot está corriendo, si MySQL responde y el final del log.
 */

use BotDolar\{Bot, Database, DolarApi, Mensajes, Repositorio, Tareas, Telegram, TelegramException};

if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-win') {
    exit('Este script se ejecuta desde la consola: php bot.php');
}

$config = require __DIR__ . '/bootstrap.php';

$modo = match (true) {
    in_array('--servicio', $argv, true) => 'servicio',
    in_array('--estado', $argv, true)   => 'estado',
    in_array('--once', $argv, true)     => 'once',
    default                             => 'normal',
};

const ARCHIVO_LOCK = __DIR__ . '/bot.lock';
const ARCHIVO_PID  = __DIR__ . '/bot.pid';

$archivoLog = getenv('BOT_LOG') ?: ($modo === 'servicio' || $modo === 'estado' ? __DIR__ . '/bot.log' : null);
if ($archivoLog !== null && $modo !== 'estado') {
    ini_set('log_errors', '1');
    ini_set('error_log', $archivoLog);
}

/** Error al arrancar: en modo servicio se reintenta; en los demás modos se muestra y se sale. */
final class ErrorDeArranque extends RuntimeException {}

function logear(string $texto): void
{
    global $archivoLog, $modo;
    $linea = '[' . date('d/m H:i:s') . "] $texto\n";
    if ($modo !== 'servicio') {
        echo $linea;
    }
    if ($archivoLog !== null) {
        // Cuando el log pasa de 5 MB se renombra a bot.old.log y empieza uno nuevo.
        clearstatcache(true, $archivoLog);
        if (is_file($archivoLog) && filesize($archivoLog) > 5 * 1024 * 1024) {
            @rename($archivoLog, preg_replace('/\.log$/', '', $archivoLog) . '.old.log');
        }
        file_put_contents($archivoLog, $linea, FILE_APPEND | LOCK_EX);
    }
}

function salirConError(string $texto): never
{
    global $archivoLog;
    @fwrite(STDERR, $texto . "\n");
    if ($archivoLog !== null) {
        file_put_contents($archivoLog, '[' . date('d/m H:i:s') . '] ERROR: ' . str_replace("\n", ' ', $texto) . "\n", FILE_APPEND | LOCK_EX);
    }
    exit(1);
}

/** Conecta MySQL y Telegram. Si algo falla, lanza ErrorDeArranque con una explicación. */
function arrancar(array $config): array
{
    if ($config['token'] === '') {
        throw new ErrorDeArranque("Falta el token del bot.\nCreá config.local.php (copiá config.local.example.php) y pegá ahí el token de @BotFather.");
    }

    Database::configurar($config);
    Database::reiniciar();
    try {
        Database::conexion();
    } catch (PDOException $e) {
        throw new ErrorDeArranque("No me pude conectar a MySQL: {$e->getMessage()}\nRevisá que MySQL esté prendido, que hayas importado database.sql y los datos de config.local.php.");
    }

    $tg     = new Telegram($config['token'], $config['telegram_url']);
    $dolar  = new DolarApi($config['dolar_api_url']);
    $repo   = new Repositorio();
    try {
        $repo->migrar(); // pone al día las tablas de instalaciones anteriores
    } catch (PDOException $e) {
        throw new ErrorDeArranque("No pude actualizar las tablas de MySQL: {$e->getMessage()}");
    }
    $msj    = new Mensajes($dolar, $repo);
    $bot    = new Bot($tg, $dolar, $repo, $msj, $config['max_alertas']);
    $tareas = new Tareas($tg, $dolar, $repo, $msj);

    try {
        $yo = $tg->llamar('getMe');
        $tg->llamar('deleteWebhook'); // long polling no funciona si hay un webhook configurado
        $tg->llamar('setMyCommands', ['commands' => [
            ['command' => 'dolar',     'description' => 'Todas las cotizaciones'],
            ['command' => 'blue',      'description' => 'Dólar blue'],
            ['command' => 'oficial',   'description' => 'Dólar oficial'],
            ['command' => 'mep',       'description' => 'Dólar MEP'],
            ['command' => 'brecha',    'description' => 'Brecha con el oficial'],
            ['command' => 'semana',    'description' => 'Cómo se movió en los últimos 7 días'],
            ['command' => 'convertir', 'description' => 'Convertir dólares y pesos'],
            ['command' => 'alerta',    'description' => 'Crear alerta de precio'],
            ['command' => 'alertas',   'description' => 'Ver mis alertas'],
            ['command' => 'resumen',   'description' => 'Resumen diario'],
            ['command' => 'ayuda',     'description' => 'Ver todos los comandos'],
        ]]);
    } catch (TelegramException $e) {
        throw new ErrorDeArranque(in_array($e->getCode(), [401, 404], true)
            ? "Telegram rechazó el token: {$e->getMessage()}\nRevisá que lo hayas copiado completo desde @BotFather."
            : "Telegram respondió con un error: {$e->getMessage()}");
    } catch (RuntimeException $e) {
        throw new ErrorDeArranque($e->getMessage() . "\n¿Tenés conexión a internet?");
    }

    $bot->setUsuarioBot($yo['username']);
    return [$tg, $bot, $repo, $tareas, $yo['username']];
}

function mostrarEstado(array $config): void
{
    global $archivoLog;

    // Si el archivo de bloqueo está tomado, hay un bot corriendo.
    $corriendo = false;
    $f = @fopen(ARCHIVO_LOCK, 'c');
    if ($f !== false) {
        if (flock($f, LOCK_EX | LOCK_NB)) {
            flock($f, LOCK_UN);
        } else {
            $corriendo = true;
        }
        fclose($f);
    }
    $pid = is_file(ARCHIVO_PID) ? trim((string) file_get_contents(ARCHIVO_PID)) : '';

    $socket = @fsockopen($config['db_host'], $config['db_port'], $errno, $errstr, 2);
    $mysql = $socket !== false;
    if ($socket) {
        fclose($socket);
    }

    echo "\n";
    echo $corriendo ? "  Bot:    funcionando" . ($pid !== '' ? " (proceso $pid)" : '') . "\n" : "  Bot:    detenido\n";
    echo $mysql ? "  MySQL:  funcionando\n" : "  MySQL:  no responde en {$config['db_host']}:{$config['db_port']}\n";

    if (PHP_OS_FAMILY === 'Windows') {
        exec('schtasks /Query /TN "Bot del Dolar" 2>NUL', $salida, $codigo);
        echo $codigo === 0 ? "  Inicio automático con Windows: activado\n" : "  Inicio automático con Windows: desactivado\n";
    }

    echo "\n";
    if ($archivoLog !== null && is_file($archivoLog)) {
        echo "  Últimas líneas de bot.log:\n";
        $lineas = file($archivoLog, FILE_IGNORE_NEW_LINES) ?: [];
        foreach (array_slice($lineas, -15) as $l) {
            echo "  $l\n";
        }
    } else {
        echo "  Todavía no hay bot.log (el bot nunca corrió en segundo plano).\n";
    }
    echo "\n";
}

// ===================================================================

if ($modo === 'estado') {
    mostrarEstado($config);
    exit(0);
}

// Solo un bot a la vez: Telegram no deja que dos programas lean el mismo bot.
$lock = fopen(ARCHIVO_LOCK, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    if ($modo === 'servicio') {
        exit(0); // ya hay uno corriendo en segundo plano
    }
    salirConError("El bot ya está corriendo en segundo plano.\nSi querés correrlo acá, primero detenelo con windows\\detener.bat.");
}
file_put_contents(ARCHIVO_PID, (string) getmypid());

$espera = 10;
while (true) {
    try {
        [$tg, $bot, $repo, $tareas, $usuario] = arrancar($config);
        break;
    } catch (ErrorDeArranque $e) {
        if ($modo !== 'servicio') {
            salirConError($e->getMessage());
        }
        logear('No pude arrancar: ' . str_replace("\n", ' ', $e->getMessage()) . " Reintento en $espera segundos.");
        sleep($espera);
        $espera = min($espera * 2, 300);
    }
}

logear("Bot @$usuario funcionando. Escribile en Telegram: https://t.me/$usuario");
if ($modo === 'normal') {
    logear('Ctrl+C para detenerlo.');
}

$offset = (int) $repo->leerEstado('offset', '0');
$ultimaRevision = 0;

while (true) {
    try {
        $updates = $tg->recibir($offset, $modo === 'once' ? 0 : 25);

        foreach ($updates as $u) {
            $offset = $u['update_id'] + 1;
            $repo->guardarEstado('offset', (string) $offset);

            $quien = $u['message']['from']['first_name'] ?? $u['callback_query']['from']['first_name'] ?? '?';
            $que = $u['message']['text'] ?? (isset($u['callback_query']) ? '[botón] ' . ($u['callback_query']['data'] ?? '') : '[otro]');
            logear("$quien: $que");

            try {
                $bot->manejar($u);
            } catch (Throwable $e) {
                if ($e instanceof PDOException) {
                    Database::reiniciar(); // MySQL cortó la conexión: se reconecta en la próxima consulta
                }
                logear('Error procesando mensaje: ' . $e->getMessage());
            }
        }

        if (time() - $ultimaRevision >= $config['intervalo_alertas']) {
            $ultimaRevision = time();
            $tareas->ejecutar();
        }
    } catch (PDOException $e) {
        logear('Se cortó MySQL, reconectando... (' . $e->getMessage() . ')');
        Database::reiniciar();
        sleep(5);
    } catch (Throwable $e) {
        logear('Error: ' . $e->getMessage());
        sleep(5);
    }

    if ($modo === 'once') {
        break;
    }
}
