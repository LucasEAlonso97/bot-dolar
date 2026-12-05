<?php
declare(strict_types=1);

// Autoload simple: BotDolar\Algo -> src/Algo.php
spl_autoload_register(function (string $clase): void {
    $prefijo = 'BotDolar\\';
    if (str_starts_with($clase, $prefijo)) {
        $archivo = __DIR__ . '/src/' . str_replace('\\', '/', substr($clase, strlen($prefijo))) . '.php';
        if (is_file($archivo)) {
            require $archivo;
        }
    }
});

$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['zona_horaria']);

foreach (['curl', 'pdo_mysql', 'mbstring'] as $ext) {
    if (!extension_loaded($ext)) {
        @fwrite(STDERR, "Falta la extensión de PHP '$ext'. Activala en tu php.ini.\n");
        exit(1);
    }
}

return $config;
