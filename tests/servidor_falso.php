<?php
// Servidor que imita la API de Telegram y dolarapi.com para probar el bot sin internet.
// Lo levanta tests/probar.php con: php -S 127.0.0.1:8765 tests/servidor_falso.php

$tmp = __DIR__ . '/tmp';
$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');

// ---- dolarapi.com ----
if ($ruta === '/v1/dolares') {
    $archivo = "$tmp/dolares.json";
    if (!is_file($archivo)) {
        http_response_code(500);
        echo '{"error":"caído"}';
        return;
    }
    echo file_get_contents($archivo);
    return;
}

// ---- Telegram: /bot<token>/<metodo> ----
if (!preg_match('#^/bot([^/]+)/(\w+)$#', $ruta, $m)) {
    http_response_code(404);
    echo '{"ok":false,"error_code":404,"description":"Not Found"}';
    return;
}
[, $token, $metodo] = $m;
$params = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];

if ($token === 'TOKEN_MALO') {
    http_response_code(401);
    echo '{"ok":false,"error_code":401,"description":"Unauthorized"}';
    return;
}

$ok = fn($r) => print json_encode(['ok' => true, 'result' => $r], JSON_UNESCAPED_UNICODE);

switch ($metodo) {
    case 'getMe':
        $ok(['id' => 1, 'is_bot' => true, 'username' => 'BotDePrueba']);
        break;

    case 'getUpdates':
        $archivo = "$tmp/updates.json";
        $updates = is_file($archivo) ? json_decode(file_get_contents($archivo), true) : [];
        @unlink($archivo);
        $offset = (int) ($params['offset'] ?? 0);
        $ok(array_values(array_filter($updates, fn($u) => $u['update_id'] >= $offset)));
        break;

    case 'sendMessage':
    case 'editMessageText':
    case 'answerCallbackQuery':
        // Chat 999 simula un usuario que bloqueó al bot
        if ((string) ($params['chat_id'] ?? '') === '999') {
            http_response_code(403);
            echo '{"ok":false,"error_code":403,"description":"Forbidden: bot was blocked by the user"}';
            return;
        }
        file_put_contents("$tmp/enviados.jsonl", json_encode(['metodo' => $metodo] + $params, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
        $ok($metodo === 'answerCallbackQuery' ? true : ['message_id' => random_int(100, 9999), 'chat' => ['id' => $params['chat_id']]]);
        break;

    default: // deleteWebhook, setMyCommands, etc.
        $ok(true);
}
