<?php
declare(strict_types=1);

namespace BotDolar;

/** Error devuelto por la API de Telegram (por ejemplo 403 si el usuario bloqueó al bot). */
final class TelegramException extends \RuntimeException {}
