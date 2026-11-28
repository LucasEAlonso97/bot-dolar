<?php
declare(strict_types=1);

/**
 * Bot del Dólar — punto de entrada.
 *
 *   php bot.php           Corre el bot (Ctrl+C para cortarlo)
 *   php bot.php --once    Procesa lo pendiente una sola vez y termina (útil para probar)
 */

use BotDolar\{Bot, Database, DolarApi, Mensajes, Repositorio, Tareas, Telegram, TelegramException};

if (PHP_SAPI !== 'cli') {
    exit('Este script se ejecuta desde la consola: php bot.php');
}

$config = require __DIR__ . '/bootstrap.php';
$unaVez = in_array('--once', $argv, true);

if ($config['token'] === '') {
    fwrite(STDERR, "Falta el token del bot.\nCreá config.local.php (copiá config.local.example.php) y pegá ahí el token de @BotFather.\n");
    exit(1);
}

Database::configurar($config);
try {
    Database::conexion();
} catch (PDOException $e) {
    fwrite(STDERR, "No me pude conectar a MySQL: {$e->getMessage()}\nRevisá que MySQL esté prendido, que hayas importado database.sql y los datos de config.local.php.\n");
    exit(1);
}

$tg     = new Telegram($config['token'], $config['telegram_url']);
$dolar  = new DolarApi($config['dolar_api_url']);
$repo   = new Repositorio();
$msj    = new Mensajes($dolar, $repo);
$bot    = new Bot($tg, $dolar, $repo, $msj, $config['max_alertas']);
$tareas = new Tareas($tg, $dolar, $repo, $msj);

function logear(string $texto): void
{
    echo '[' . date('d/m H:i:s') . "] $texto\n";
}

try {
    $yo = $tg->llamar('getMe');
    $tg->llamar('deleteWebhook'); // long polling no funciona si hay un webhook configurado
    $tg->llamar('setMyCommands', ['commands' => [
        ['command' => 'dolar',     'description' => 'Todas las cotizaciones'],
        ['command' => 'blue',      'description' => 'Dólar blue'],
        ['command' => 'oficial',   'description' => 'Dólar oficial'],
        ['command' => 'mep',       'description' => 'Dólar MEP'],
        ['command' => 'brecha',    'description' => 'Brecha con el oficial'],
        ['command' => 'convertir', 'description' => 'Convertir dólares y pesos'],
        ['command' => 'alerta',    'description' => 'Crear alerta de precio'],
        ['command' => 'alertas',   'description' => 'Ver mis alertas'],
        ['command' => 'resumen',   'description' => 'Resumen diario'],
        ['command' => 'ayuda',     'description' => 'Ver todos los comandos'],
    ]]);
} catch (TelegramException $e) {
    fwrite(STDERR, "Telegram rechazó el token: {$e->getMessage()}\nRevisá que lo hayas copiado completo desde @BotFather.\n");
    exit(1);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n¿Tenés conexión a internet?\n");
    exit(1);
}

$bot->setUsuarioBot($yo['username']);
logear("Bot @{$yo['username']} funcionando. Escribile en Telegram: https://t.me/{$yo['username']}");
if (!$unaVez) {
    logear('Ctrl+C para detenerlo.');
}

$offset = (int) $repo->leerEstado('offset', '0');
$ultimaRevision = 0;

while (true) {
    try {
        $updates = $tg->recibir($offset, $unaVez ? 0 : 25);

        foreach ($updates as $u) {
            $offset = $u['update_id'] + 1;
            $repo->guardarEstado('offset', (string) $offset);

            $quien = $u['message']['from']['first_name'] ?? $u['callback_query']['from']['first_name'] ?? '?';
            $que = $u['message']['text'] ?? (isset($u['callback_query']) ? '[botón] ' . ($u['callback_query']['data'] ?? '') : '[otro]');
            logear("$quien: $que");

            try {
                $bot->manejar($u);
            } catch (Throwable $e) {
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

    if ($unaVez) {
        break;
    }
}
