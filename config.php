<?php
// Configuración del bot.
// NO pongas tu token acá: creá un archivo config.local.php (git lo ignora)
// copiando config.local.example.php, o usá variables de entorno.
$local = is_file(__DIR__ . '/config.local.php') ? require __DIR__ . '/config.local.php' : [];

$valor = fn(string $env, string $clave, mixed $defecto) => getenv($env) !== false ? getenv($env) : ($local[$clave] ?? $defecto);

return [
    // Token que te da @BotFather
    'token'          => $valor('BOT_TOKEN', 'token', ''),

    // Base de datos MySQL
    'db_host'        => $valor('DB_HOST', 'db_host', '127.0.0.1'),
    'db_port'        => (int) $valor('DB_PORT', 'db_port', 3306),
    'db_name'        => $valor('DB_NAME', 'db_name', 'bot_dolar'),
    'db_user'        => $valor('DB_USER', 'db_user', 'root'),
    'db_pass'        => $valor('DB_PASS', 'db_pass', ''),

    // Cada cuántos segundos se revisan las alertas y los resúmenes diarios
    'intervalo_alertas' => (int) $valor('INTERVALO_ALERTAS', 'intervalo_alertas', 120),

    // Máximo de alertas activas por usuario
    'max_alertas'    => (int) $valor('MAX_ALERTAS', 'max_alertas', 10),

    'zona_horaria'   => $valor('ZONA_HORARIA', 'zona_horaria', 'America/Argentina/Buenos_Aires'),

    // URLs de los servicios externos (se cambian solo para las pruebas)
    'telegram_url'   => $valor('TELEGRAM_URL', 'telegram_url', 'https://api.telegram.org'),
    'dolar_api_url'  => $valor('DOLAR_API_URL', 'dolar_api_url', 'https://dolarapi.com/v1'),
];
