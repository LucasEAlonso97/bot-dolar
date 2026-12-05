<?php
declare(strict_types=1);

namespace BotDolar;

/** Cliente mínimo de la Bot API de Telegram. */
final class Telegram
{
    public function __construct(
        private string $token,
        private string $baseUrl = 'https://api.telegram.org',
    ) {}

    public function llamar(string $metodo, array $params = [], int $timeout = 15): mixed
    {
        $ch = curl_init("{$this->baseUrl}/bot{$this->token}/{$metodo}");
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($params ?: new \stdClass(), JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
        ]);
        Curl::usarCertificadosDeWindows($ch);
        $crudo = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($crudo === false) {
            throw new \RuntimeException("No se pudo conectar con Telegram: $error");
        }
        $res = json_decode((string) $crudo, true);
        if (!is_array($res) || !($res['ok'] ?? false)) {
            throw new TelegramException(
                $res['description'] ?? 'Respuesta inválida de Telegram',
                (int) ($res['error_code'] ?? 0)
            );
        }
        return $res['result'];
    }

    /** Long polling: espera hasta $espera segundos a que lleguen mensajes nuevos. */
    public function recibir(int $offset, int $espera = 25): array
    {
        return $this->llamar('getUpdates', [
            'offset'          => $offset,
            'timeout'         => $espera,
            'allowed_updates' => ['message', 'callback_query'],
        ], $espera + 10);
    }

    public function enviar(int|string $chatId, string $texto, ?array $teclado = null): array
    {
        $params = [
            'chat_id'    => $chatId,
            'text'       => $texto,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ];
        if ($teclado !== null) {
            $params['reply_markup'] = $teclado;
        }
        return $this->llamar('sendMessage', $params);
    }

    public function editar(int|string $chatId, int $mensajeId, string $texto, ?array $teclado = null): void
    {
        $params = [
            'chat_id'    => $chatId,
            'message_id' => $mensajeId,
            'text'       => $texto,
            'parse_mode' => 'HTML',
        ];
        if ($teclado !== null) {
            $params['reply_markup'] = $teclado;
        }
        try {
            $this->llamar('editMessageText', $params);
        } catch (TelegramException $e) {
            // Telegram da error si el texto no cambió; no es un problema real.
            if (!str_contains($e->getMessage(), 'message is not modified')) {
                throw $e;
            }
        }
    }

    public function responderBoton(string $callbackId, string $texto = ''): void
    {
        $this->llamar('answerCallbackQuery', ['callback_query_id' => $callbackId, 'text' => $texto]);
    }
}
