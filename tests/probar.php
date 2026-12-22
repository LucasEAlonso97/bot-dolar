<?php
declare(strict_types=1);

/**
 * Prueba el bot de punta a punta contra un Telegram simulado y una base MySQL de prueba.
 *
 *   php tests/probar.php
 *
 * Usa la base "bot_dolar_test" (la borra y la vuelve a crear). Toma usuario y
 * contraseña de MySQL de config.local.php o de las variables DB_USER / DB_PASS.
 */

$raiz = dirname(__DIR__);
$tmp = __DIR__ . '/tmp';
@mkdir($tmp);
array_map('unlink', glob("$tmp/*") ?: []);

$config = require "$raiz/config.php";
$puerto = 8765;
$base = "http://127.0.0.1:$puerto";
$dbTest = 'bot_dolar_test';

// ---------- preparar base de prueba ----------
$pdo = new PDO("mysql:host={$config['db_host']};port={$config['db_port']};charset=utf8mb4", $config['db_user'], $config['db_pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec("DROP DATABASE IF EXISTS $dbTest");
$sql = str_replace('bot_dolar', $dbTest, file_get_contents("$raiz/database.sql"));
$pdo->exec($sql);
$pdo->exec("USE $dbTest");

// ---------- levantar el servidor falso ----------
$servidor = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:$puerto", __DIR__ . '/servidor_falso.php'],
    [1 => ['file', "$tmp/servidor.log", 'a'], 2 => ['file', "$tmp/servidor.log", 'a']],
    $pipes
);
register_shutdown_function(fn() => proc_terminate($servidor));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $puerto); $i++) {
    usleep(100_000);
}

// ---------- utilidades ----------
$cotizaciones = [
    ['casa' => 'oficial', 'compra' => 1575, 'venta' => 1625],
    ['casa' => 'blue', 'compra' => 1675, 'venta' => 1695],
    ['casa' => 'bolsa', 'compra' => 1647.9, 'venta' => 1661.9],
    ['casa' => 'contadoconliqui', 'compra' => 1748.3, 'venta' => 1751.3],
    ['casa' => 'mayorista', 'compra' => 1596, 'venta' => 1605],
    ['casa' => 'cripto', 'compra' => 1742.42, 'venta' => 1748.93],
    ['casa' => 'tarjeta', 'compra' => 2047.5, 'venta' => 2112.5],
];
$ponerDolares = function (?array $lista) use ($tmp) {
    if ($lista === null) {
        @unlink("$tmp/dolares.json");
        return;
    }
    $json = array_map(fn($c) => $c + ['moneda' => 'USD', 'nombre' => ucfirst($c['casa']), 'fechaActualizacion' => '2026-11-28T12:00:00.000Z'], $lista);
    file_put_contents("$tmp/dolares.json", json_encode($json));
};
$ponerDolares($cotizaciones);

$updateId = 1000;
$mensaje = function (string $texto, int $chat = 111, string $tipo = 'private') use (&$updateId) {
    return ['update_id' => ++$updateId, 'message' => [
        'message_id' => $updateId, 'text' => $texto, 'date' => time(),
        'chat' => ['id' => $chat, 'type' => $tipo] + ($tipo === 'private' ? [] : ['title' => 'Grupo de prueba']),
        'from' => ['id' => $chat, 'first_name' => 'Lucas'],
    ]];
};
$boton = function (string $data, int $chat = 111) use (&$updateId) {
    return ['update_id' => ++$updateId, 'callback_query' => [
        'id' => 'cb' . $updateId, 'data' => $data, 'from' => ['id' => $chat, 'first_name' => 'Lucas'],
        'message' => ['message_id' => 55, 'chat' => ['id' => $chat, 'type' => 'private']],
    ]];
};

/** Manda los updates al bot, lo corre una vez y devuelve lo que respondió. */
$correr = function (array $updates, array $env = []) use ($tmp, $raiz, $base, $dbTest, $config): array {
    file_put_contents("$tmp/updates.json", json_encode($updates, JSON_UNESCAPED_UNICODE));
    @unlink("$tmp/enviados.jsonl");
    $env += [
        'BOT_TOKEN' => 'TOKEN_PRUEBA', 'TELEGRAM_URL' => $base, 'DOLAR_API_URL' => "$base/v1",
        'DB_NAME' => $dbTest, 'DB_USER' => $config['db_user'], 'DB_PASS' => $config['db_pass'],
        'DB_HOST' => $config['db_host'], 'DB_PORT' => (string) $config['db_port'], 'INTERVALO_ALERTAS' => '0',
    ];
    $p = proc_open([PHP_BINARY, "$raiz/bot.php", '--once'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $raiz, $env + getenv());
    $salida = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    $codigo = proc_close($p);
    $enviados = is_file("$tmp/enviados.jsonl")
        ? array_map(fn($l) => json_decode($l, true), file("$tmp/enviados.jsonl", FILE_IGNORE_NEW_LINES))
        : [];
    return ['enviados' => $enviados, 'salida' => $salida, 'codigo' => $codigo];
};

$ok = 0;
$fallas = 0;
$comprobar = function (string $nombre, bool $condicion, string $detalle = '') use (&$ok, &$fallas) {
    if ($condicion) {
        $ok++;
        echo "  ✔ $nombre\n";
    } else {
        $fallas++;
        echo "  ✘ $nombre\n" . ($detalle !== '' ? "      → $detalle\n" : '');
    }
};
$textos = fn(array $r) => implode("\n---\n", array_map(fn($e) => $e['text'] ?? '', array_filter($r['enviados'], fn($e) => isset($e['text']))));
$contiene = fn(array $r, string $s) => str_contains($textos($r), $s);

// ================== PRUEBAS ==================

echo "\nComandos básicos\n";
$r = $correr([$mensaje('/start')]);
$comprobar('/start saluda', $contiene($r, 'Bot del Dólar'), $textos($r) . $r['salida']);
$comprobar('/start muestra el teclado', isset($r['enviados'][0]['reply_markup']['keyboard']));

$r = $correr([$mensaje('/dolar')]);
$comprobar('/dolar lista el blue', $contiene($r, '<b>Blue</b>') && $contiene($r, '$1.695'), $textos($r));
$comprobar('/dolar muestra decimales al estilo argentino', $contiene($r, '$1.661,90'), $textos($r));
$comprobar('/dolar trae botón Actualizar', ($r['enviados'][0]['reply_markup']['inline_keyboard'][0][0]['callback_data'] ?? '') === 'todas');

$r = $correr([$mensaje('💵 Cotizaciones')]);
$comprobar('el botón del teclado funciona', $contiene($r, 'Dólar hoy'));

$r = $correr([$mensaje('/blue')]);
$comprobar('/blue muestra compra, venta y brecha', $contiene($r, 'Dólar Blue') && $contiene($r, 'Venta: <b>$1.695</b>') && $contiene($r, 'Brecha con el oficial: 4,3%'), $textos($r));

$r = $correr([$mensaje('/mep')]);
$comprobar('/mep usa el dólar bolsa', $contiene($r, 'Dólar MEP'), $textos($r));

$r = $correr([$mensaje('/brecha')]);
$comprobar('/brecha calcula porcentajes', $contiene($r, '+4,3%') && $contiene($r, 'CCL'), $textos($r));

echo "\nConversor\n";
$r = $correr([$mensaje('/convertir 100')]);
$comprobar('100 USD a pesos (blue)', $contiene($r, '$169.500') && $contiene($r, '$167.500'), $textos($r));
$r = $correr([$mensaje('/convertir 150.000 pesos mep')]);
$comprobar('$150.000 a dólares MEP', $contiene($r, 'US$ 90,26'), $textos($r));
$r = $correr([$mensaje('/convertir')]);
$comprobar('sin monto explica cómo usarlo', $contiene($r, 'Decime cuánto'));

echo "\nAlertas\n";
$r = $correr([$mensaje('/alerta blue > 1700')]);
$comprobar('crea alerta blue > 1700', $contiene($r, 'Blue supere $1.700'), $textos($r));
$r = $correr([$mensaje('/alerta blue > 1600')]);
$comprobar('avisa si la alerta ya se cumple', $contiene($r, 'ya está en $1.695'), $textos($r));
$r = $correr([$mensaje('/alerta mep 1500')]);
$comprobar('sin operador deduce "baje de"', $contiene($r, 'MEP baje de $1.500'), $textos($r));
$r = $correr([$mensaje('/alerta pepe 100')]);
$comprobar('rechaza dólar inexistente', $contiene($r, 'No conozco el dólar'), $textos($r));
$r = $correr([$mensaje('/alerta')]);
$comprobar('sin datos explica el formato', $contiene($r, 'decime el dólar y el precio'), $textos($r));

$r = $correr([$mensaje('/alertas')]);
$botones = $r['enviados'][0]['reply_markup']['inline_keyboard'] ?? [];
$comprobar('/alertas lista 2 alertas con botón de borrar', count($botones) === 2 && $contiene($r, 'Blue supere'), $textos($r));

$idMep = (int) $pdo->query("SELECT id FROM alertas WHERE casa='bolsa'")->fetchColumn();
$r = $correr([$boton("del:$idMep")]);
$editado = array_values(array_filter($r['enviados'], fn($e) => $e['metodo'] === 'editMessageText'))[0] ?? [];
$comprobar('el botón borra la alerta y actualiza la lista', !str_contains($editado['text'] ?? '', 'MEP') && str_contains($editado['text'] ?? '', 'Blue'), json_encode($r['enviados'], JSON_UNESCAPED_UNICODE));
$comprobar('la alerta se borró de MySQL', (int) $pdo->query("SELECT COUNT(*) FROM alertas WHERE id=$idMep")->fetchColumn() === 0);

$r = $correr([$mensaje('/borrar 9999')]);
$comprobar('/borrar de una alerta ajena o inexistente', $contiene($r, 'No encontré la alerta #9999'));

echo "\nDisparo de alertas\n";
$r = $correr([]);
$comprobar('no avisa si el precio no llegó', !$contiene($r, 'Alerta'), $textos($r));

$nuevas = $cotizaciones;
$nuevas[1]['venta'] = 1710;
$ponerDolares($nuevas);
$r = $correr([]);
$comprobar('avisa cuando el blue supera $1.700', $contiene($r, 'superó $1.700') && $contiene($r, '$1.710'), $textos($r) . $r['salida']);
$r = $correr([]);
$comprobar('no repite la misma alerta', !$contiene($r, 'superó'), $textos($r));

$pdo->exec("INSERT INTO usuarios (chat_id, nombre) VALUES (999, 'Bloqueado')");
$pdo->exec("INSERT INTO alertas (chat_id, casa, operador, valor) VALUES (999, 'blue', '>', 1700)");
$correr([]);
$comprobar('si el usuario bloqueó al bot, se lo desactiva', (int) $pdo->query('SELECT activo FROM usuarios WHERE chat_id=999')->fetchColumn() === 0);

echo "\nResumen diario\n";
$r = $correr([$mensaje('/resumen 9:00')]);
$comprobar('/resumen 9:00 lo activa', $contiene($r, '09:00'), $textos($r));
$r = $correr([$mensaje('/resumen 25:00')]);
$comprobar('rechaza horas inválidas', $contiene($r, 'No entendí la hora'));
$pdo->exec("UPDATE usuarios SET resumen_hora='00:00', ultimo_resumen=NULL WHERE chat_id=111");
$r = $correr([]);
$comprobar('manda el resumen a la hora', $contiene($r, 'Resumen del dólar'), $textos($r));
$r = $correr([]);
$comprobar('lo manda una sola vez por día', !$contiene($r, 'Resumen del dólar'));
$r = $correr([$mensaje('/resumen off')]);
$comprobar('/resumen off lo apaga', $pdo->query('SELECT resumen_hora FROM usuarios WHERE chat_id=111')->fetchColumn() === null);

echo "\nVariación contra ayer\n";
$ayer = date('Y-m-d 18:00:00', strtotime('-1 day'));
$pdo->exec("INSERT INTO cotizaciones (casa, compra, venta, registrada_en) VALUES ('blue', 1650, 1680, '$ayer')");
$r = $correr([$mensaje('/blue')]);
$comprobar('muestra la suba contra el cierre de ayer', $contiene($r, '▲ 1,8%') && $contiene($r, 'era $1.680'), $textos($r));
$comprobar('el historial guarda cotizaciones', (int) $pdo->query('SELECT COUNT(*) FROM cotizaciones')->fetchColumn() >= 8);

echo "\nGrupos y mensajes sueltos\n";
$r = $correr([$mensaje('hola', 111)]);
$comprobar('en privado, un texto suelto responde con ayuda', $contiene($r, 'No entendí'));
$r = $correr([$mensaje('hola', -500, 'group')]);
$comprobar('en grupo, ignora la charla', count($r['enviados']) === 0);
$r = $correr([$mensaje('/blue@OtroBot', -500, 'group')]);
$comprobar('en grupo, ignora comandos para otro bot', count($r['enviados']) === 0);
$r = $correr([$mensaje('/blue@BotDePrueba', -500, 'group')]);
$comprobar('en grupo, responde comandos con su nombre', $contiene($r, 'Dólar Blue'));

echo "\nMigración desde una base vieja\n";
$pdo->exec('ALTER TABLE alertas DROP COLUMN tipo, DROP COLUMN ultimo_aviso');
$r = $correr([]);
$cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alertas'")->fetchAll(PDO::FETCH_COLUMN);
$comprobar('al arrancar agrega las columnas nuevas', in_array('tipo', $cols, true) && in_array('ultimo_aviso', $cols, true), implode(',', $cols) . $r['salida']);
$comprobar('las alertas viejas quedan como alertas de precio', (int) $pdo->query("SELECT COUNT(*) FROM alertas WHERE tipo <> 'precio'")->fetchColumn() === 0);

echo "\n/semana\n";
$insertar = $pdo->prepare('INSERT INTO cotizaciones (casa, compra, venta, registrada_en) VALUES (:c, :co, :v, :f)');
foreach ([6 => 1600, 5 => 1620, 4 => 1615, 3 => 1650, 2 => 1665] as $haceDias => $venta) {
    $insertar->execute([':c' => 'blue', ':co' => $venta - 20, ':v' => $venta, ':f' => date('Y-m-d 17:00:00', strtotime("-$haceDias days"))]);
    // un valor anterior el mismo día, que no tiene que contar como cierre
    $insertar->execute([':c' => 'blue', ':co' => 1, ':v' => 999, ':f' => date('Y-m-d 10:00:00', strtotime("-$haceDias days"))]);
}
$r = $correr([$mensaje('/semana')]);
$t = $textos($r);
$comprobar('/semana muestra los 7 días del blue', $contiene($r, 'Dólar Blue · últimos 7 días') && $contiene($r, 'Hoy') && substr_count($t, '$1.6') >= 5, $t);
$comprobar('usa el último valor de cada día como cierre', !$contiene($r, '$999'), $t);
$comprobar('dibuja el minigráfico', (bool) preg_match('/<code>[▁▂▃▄▅▆▇█]{7}<\/code>/u', $t), $t);
$comprobar('muestra mínimo, máximo y variación del período', $contiene($r, 'Mínimo $1.600') && $contiene($r, 'Máximo $1.710') && $contiene($r, 'En el período: ▲ 6,9%'), $t);
$comprobar('trae botones para cambiar de dólar', ($r['enviados'][0]['reply_markup']['inline_keyboard'][0][1]['callback_data'] ?? '') === 'sem:oficial');
$r = $correr([$mensaje('/semana ccl')]);
$comprobar('sin historial explica que todavía no hay datos', $contiene($r, 'Todavía no tengo suficiente historial'), $textos($r));
$r = $correr([$mensaje('/semana pepe')]);
$comprobar('dólar inexistente', $contiene($r, 'No conozco el dólar'));
$r = $correr([$boton('sem:oficial')]);
$editado = array_values(array_filter($r['enviados'], fn($e) => $e['metodo'] === 'editMessageText'))[0] ?? [];
$comprobar('el botón cambia a otro dólar', str_contains($editado['text'] ?? '', 'Dólar Oficial'), json_encode($r['enviados'], JSON_UNESCAPED_UNICODE));

echo "\nAlertas por porcentaje\n";
// En este punto el blue está en $1.710 y el cierre de ayer fue $1.680 (+1,8%)
$r = $correr([$mensaje('/alerta blue +5%')]);
$comprobar('crea "blue +5%"', $contiene($r, 'Blue suba 5% en el día') && $contiene($r, 'Hoy va ▲ 1,8%'), $textos($r));
$r = $correr([$mensaje('/alerta blue +1%')]);
$comprobar('si hoy ya se cumplió, avisa desde mañana', $contiene($r, 'a partir de mañana'), $textos($r));
$comprobar('…y queda marcada como avisada hoy', $pdo->query("SELECT ultimo_aviso FROM alertas WHERE tipo='porcentaje' AND valor=1")->fetchColumn() === date('Y-m-d'));
$r = $correr([$mensaje('/alerta mep 2,5%')]);
$comprobar('sin signo: "se mueva" para cualquier lado', $contiene($r, 'MEP se mueva 2,5% en el día'), $textos($r));
$r = $correr([$mensaje('/alerta blue 80%')]);
$comprobar('rechaza porcentajes fuera de rango', $contiene($r, 'entre 0,1% y 50%'), $textos($r));
$r = $correr([$mensaje('/alertas')]);
$comprobar('/alertas lista las de porcentaje', $contiene($r, 'Blue suba 5% en el día') && $contiene($r, 'una vez por día'), $textos($r));

$subida = $nuevas;
$subida[1]['venta'] = 1780.8;   // +6% contra $1.680
$ponerDolares($subida);
$r = $correr([]);
$comprobar('avisa cuando el blue sube más de 5% en el día', $contiene($r, 'subió <b>6,0%</b> hoy') && $contiene($r, '$1.780,80'), $textos($r) . $r['salida']);
$comprobar('la de +1% no repite (ya avisó hoy)', substr_count($textos($r), 'subió') === 1, $textos($r));
$r = $correr([]);
$comprobar('no avisa dos veces el mismo día', !$contiene($r, 'subió'), $textos($r));
$comprobar('la alerta sigue activa', (int) $pdo->query("SELECT activa FROM alertas WHERE tipo='porcentaje' AND valor=5")->fetchColumn() === 1);
$pdo->exec("UPDATE alertas SET ultimo_aviso = '" . date('Y-m-d', strtotime('-1 day')) . "' WHERE tipo='porcentaje' AND valor=5");
$r = $correr([]);
$comprobar('al otro día vuelve a avisar', $contiene($r, 'subió <b>6,0%</b> hoy'), $textos($r));
$ponerDolares($nuevas);

echo "\nErrores\n";
$ponerDolares(null);
$r = $correr([$mensaje('/dolar')]);
$comprobar('si dolarapi está caída, avisa con un mensaje amable', $contiene($r, 'No pude obtener los datos'), $textos($r) . $r['salida']);
$ponerDolares($cotizaciones);
$r = $correr([], ['BOT_TOKEN' => 'TOKEN_MALO']);
$comprobar('token inválido: explica el problema y sale', $r['codigo'] === 1 && str_contains($r['salida'], 'rechazó el token'), $r['salida']);
$r = $correr([], ['BOT_TOKEN' => '']);
$comprobar('sin token: explica cómo configurarlo', $r['codigo'] === 1 && str_contains($r['salida'], 'Falta el token'), $r['salida']);

// ================== RESULTADO ==================
$pdo->exec("DROP DATABASE IF EXISTS $dbTest");
echo "\n" . ($fallas === 0 ? "✅ Todas las pruebas pasaron ($ok)" : "❌ $fallas fallaron, $ok pasaron") . "\n";
exit($fallas === 0 ? 0 : 1);
