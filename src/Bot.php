<?php
declare(strict_types=1);

namespace BotDolar;

use BotDolar\Formato as F;

/** Recibe cada mensaje o botón tocado y decide qué responder. */
final class Bot
{
    /** Botones del teclado principal => comando que ejecutan */
    private const BOTONES = [
        '💵 Cotizaciones' => 'dolar',
        '📊 Brecha'       => 'brecha',
        '🔔 Mis alertas'  => 'alertas',
        '❓ Ayuda'        => 'ayuda',
    ];

    private string $usuarioBot = '';

    public function __construct(
        private Telegram $tg,
        private DolarApi $dolar,
        private Repositorio $repo,
        private Mensajes $msj,
        private int $maxAlertas = 10,
    ) {}

    public function setUsuarioBot(string $usuario): void
    {
        $this->usuarioBot = strtolower($usuario);
    }

    public function manejar(array $update): void
    {
        if (isset($update['callback_query'])) {
            $this->manejarBoton($update['callback_query']);
        } elseif (isset($update['message']['text'])) {
            $this->manejarMensaje($update['message']);
        }
    }

    // ---------------------------------------------------------------

    private function manejarMensaje(array $m): void
    {
        $chatId = (int) $m['chat']['id'];
        $texto  = trim($m['text']);
        $esGrupo = in_array($m['chat']['type'] ?? 'private', ['group', 'supergroup'], true);

        $nombre = $m['chat']['title'] ?? trim(($m['from']['first_name'] ?? '') . ' ' . ($m['from']['last_name'] ?? ''));
        $this->repo->registrarUsuario($chatId, $nombre);

        if (isset(self::BOTONES[$texto])) {
            $comando = self::BOTONES[$texto];
            $args = '';
        } elseif (preg_match('#^/(\w+)(?:@(\w+))?\s*(.*)$#su', $texto, $p)) {
            // En grupos, ignorar comandos dirigidos a otro bot (/dolar@OtroBot)
            if ($p[2] !== '' && $this->usuarioBot !== '' && strtolower($p[2]) !== $this->usuarioBot) {
                return;
            }
            $comando = strtolower($p[1]);
            $args = trim($p[3]);
        } else {
            if (!$esGrupo) {
                $this->tg->enviar($chatId, 'No entendí 🤔. Tocá un botón o escribí /ayuda para ver los comandos.', $this->tecladoPrincipal());
            }
            return;
        }

        try {
            $this->ejecutar($chatId, $comando, $args, $esGrupo);
        } catch (TelegramException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if ($e instanceof \PDOException) {
                Database::reiniciar(); // MySQL cortó la conexión: el próximo mensaje reconecta
            }
            error_log('[bot] Error en /' . $comando . ': ' . $e->getMessage());
            $this->tg->enviar($chatId, '⚠️ No pude obtener los datos en este momento. Probá de nuevo en un rato.');
        }
    }

    private function ejecutar(int $chatId, string $comando, string $args, bool $esGrupo): void
    {
        // /blue, /mep, /oficial, etc.
        if (($casa = DolarApi::normalizarCasa($comando)) !== null) {
            $this->tg->enviar($chatId, $this->msj->una($casa), $this->botonesCotizacion($casa));
            return;
        }

        match ($comando) {
            'start'     => $this->tg->enviar($chatId,
                "¡Hola! 👋 Soy el <b>Bot del Dólar</b>.\nTe paso las cotizaciones, te aviso cuando el dólar llega al precio que quieras y te mando un resumen diario.\n\n" . $this->msj->ayuda(),
                $esGrupo ? null : $this->tecladoPrincipal()),
            'ayuda', 'help' => $this->tg->enviar($chatId, $this->msj->ayuda()),
            'dolar', 'dolares', 'cotizaciones', 'todas' => $this->tg->enviar($chatId, $this->msj->todas(), $this->botonesTodas()),
            'brecha'    => $this->tg->enviar($chatId, $this->msj->brecha()),
            'semana', 'historial' => $this->semana($chatId, $args),
            'convertir', 'conv' => $this->convertir($chatId, $args),
            'alerta'    => $this->crearAlerta($chatId, $args),
            'alertas'   => $this->tg->enviar($chatId, ...$this->msj->alertas($chatId)),
            'borrar'    => $this->borrarAlerta($chatId, $args),
            'resumen'   => $this->resumen($chatId, $args),
            default     => $this->tg->enviar($chatId, 'No conozco ese comando. Escribí /ayuda para ver la lista.'),
        };
    }

    // ---------- comandos con argumentos ----------

    private function convertir(int $chatId, string $args): void
    {
        $monto = null;
        $desdeDolares = true;
        $casa = 'blue';

        foreach (preg_split('/\s+/', $args, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $t = strtolower($token);
            if (in_array($t, ['usd', 'us$', 'u$s', 'dolar', 'dolares', 'dólares', 'dólar'], true)) {
                $desdeDolares = true;
            } elseif (in_array($t, ['ars', 'pesos', 'peso', '$'], true)) {
                $desdeDolares = false;
            } elseif (($c = DolarApi::normalizarCasa($t)) !== null) {
                $casa = $c;
            } elseif ($monto === null && ($v = F::leerMonto($t)) !== null) {
                $monto = $v;
                if (str_starts_with($t, '$')) {
                    $desdeDolares = false; // "/convertir $150000"
                }
            }
        }

        if ($monto === null) {
            $this->tg->enviar($chatId, "Decime cuánto querés convertir. Ejemplos:\n<code>/convertir 100</code> (dólares a pesos)\n<code>/convertir 100 mep</code>\n<code>/convertir 150000 pesos</code>");
            return;
        }
        $this->tg->enviar($chatId, $this->msj->conversion($monto, $desdeDolares, $casa));
    }

    private function crearAlerta(int $chatId, string $args): void
    {
        $ejemplo = "Ejemplos:\n<code>/alerta blue &gt; 1700</code>  avisame si supera $1.700\n<code>/alerta mep &lt; 1500</code>  avisame si baja de $1.500\n<code>/alerta blue +2%</code>  avisame si sube 2% en el día\n<code>/alerta blue 3%</code>  avisame si se mueve 3% para cualquier lado";

        $args = str_replace(['$', '&gt;', '&lt;'], ['', '>', '<'], $args);
        if (preg_match('/^([a-záéíóú]+)\s*([+-])?\s*([\d.,]+)\s*%$/iu', $args, $p)) {
            $this->crearAlertaPorcentaje($chatId, $p[1], $p[2], $p[3], $ejemplo);
            return;
        }
        if (!preg_match('/^([a-záéíóú]+)\s*([<>])?\s*([\d.,]+k?)$/iu', $args, $p)) {
            $this->tg->enviar($chatId, "Para crear una alerta decime el dólar y el precio.\n\n$ejemplo");
            return;
        }
        $casa = DolarApi::normalizarCasa($p[1]);
        $valor = F::leerMonto($p[3]);
        if ($casa === null) {
            $this->tg->enviar($chatId, 'No conozco el dólar "' . F::html($p[1]) . '". Opciones: oficial, blue, mep, ccl, cripto, tarjeta, mayorista.');
            return;
        }
        if ($valor === null) {
            $this->tg->enviar($chatId, "El precio no es válido.\n\n$ejemplo");
            return;
        }
        if ($this->repo->contarAlertasActivas($chatId) >= $this->maxAlertas) {
            $this->tg->enviar($chatId, "Ya tenés {$this->maxAlertas} alertas activas. Borrá alguna con /alertas.");
            return;
        }

        $actual = $this->dolar->una($casa);
        $operador = $p[2] !== '' ? $p[2] : ($actual && $valor < $actual['venta'] ? '<' : '>');

        if ($actual) {
            $yaSeCumple = $operador === '>' ? $actual['venta'] >= $valor : $actual['venta'] <= $valor;
            if ($yaSeCumple) {
                $this->tg->enviar($chatId, sprintf('El %s ya está en %s, así que esa alerta se cumpliría ahora mismo. Probá con otro valor.',
                    $actual['nombre'], F::pesos($actual['venta'])));
                return;
            }
        }

        $id = $this->repo->crearAlerta($chatId, $casa, $operador, $valor);
        $texto = '🔔 Listo. Te aviso cuando el <b>' . $this->msj->describirAlerta(['casa' => $casa, 'operador' => $operador, 'valor' => $valor]) . '</b>.';
        if ($actual) {
            $texto .= "\nHoy está en " . F::pesos($actual['venta']) . '.';
        }
        $texto .= "\n<i>Alerta #$id · Ver todas: /alertas</i>";
        $this->tg->enviar($chatId, $texto);
    }

    private function crearAlertaPorcentaje(int $chatId, string $textoCasa, string $signo, string $textoValor, string $ejemplo): void
    {
        $casa = DolarApi::normalizarCasa($textoCasa);
        if ($casa === null) {
            $this->tg->enviar($chatId, 'No conozco el dólar "' . F::html($textoCasa) . '". Opciones: oficial, blue, mep, ccl, cripto, tarjeta, mayorista.');
            return;
        }
        $valor = F::leerMonto($textoValor);
        if ($valor === null || $valor < 0.1 || $valor > 50) {
            $this->tg->enviar($chatId, "El porcentaje tiene que estar entre 0,1% y 50%.\n\n$ejemplo");
            return;
        }
        if ($this->repo->contarAlertasActivas($chatId) >= $this->maxAlertas) {
            $this->tg->enviar($chatId, "Ya tenés {$this->maxAlertas} alertas activas. Borrá alguna con /alertas.");
            return;
        }

        // '>' = sube, '<' = baja, '~' = para cualquier lado
        $operador = match ($signo) { '+' => '>', '-' => '<', default => '~' };
        $alerta = ['casa' => $casa, 'tipo' => 'porcentaje', 'operador' => $operador, 'valor' => $valor];

        // Si hoy ya se movió ese porcentaje, el primer aviso queda para mañana.
        $nota = '';
        $yaAvisadoHoy = false;
        $actual = $this->dolar->una($casa);
        $cierre = $this->repo->cierresAnteriores()[$casa] ?? null;
        if ($actual && $cierre) {
            $variacion = ($actual['venta'] / $cierre - 1) * 100;
            if (Tareas::cumplePorcentaje($operador, $valor, $variacion)) {
                $yaAvisadoHoy = true;
                $nota = "\nHoy ya se movió " . F::variacion($variacion) . ', así que el primer aviso va a ser a partir de mañana.';
            } else {
                $nota = "\nHoy va " . F::variacion($variacion) . ' contra el cierre de ayer (' . F::pesos($cierre) . ').';
            }
        } elseif (!$cierre) {
            $nota = "\nTodavía no tengo el cierre de ayer para comparar: la alerta empieza a funcionar cuando el bot junte un día de historial.";
        }

        $id = $this->repo->crearAlerta($chatId, $casa, $operador, $valor, 'porcentaje', $yaAvisadoHoy ? date('Y-m-d') : null);
        $this->tg->enviar($chatId, '🔔 Listo. Te aviso cuando el <b>' . $this->msj->describirAlerta($alerta) . '</b>.'
            . $nota
            . "\n<i>Avisa como máximo una vez por día y sigue activa. Alerta #$id · Ver todas: /alertas</i>");
    }

    private function semana(int $chatId, string $args): void
    {
        $casa = $args === '' ? 'blue' : DolarApi::normalizarCasa($args);
        if ($casa === null) {
            $this->tg->enviar($chatId, 'No conozco el dólar "' . F::html($args) . '". Opciones: oficial, blue, mep, ccl, cripto, tarjeta, mayorista.');
            return;
        }
        $this->tg->enviar($chatId, $this->msj->semana($casa), $this->botonesSemana($casa));
    }

    private function borrarAlerta(int $chatId, string $args): void
    {
        $id = (int) ltrim($args, '#');
        if ($id <= 0) {
            $this->tg->enviar($chatId, 'Decime qué alerta borrar, por ejemplo <code>/borrar 3</code>. Las ves con /alertas.');
            return;
        }
        $this->tg->enviar($chatId, $this->repo->borrarAlerta($chatId, $id)
            ? "🗑 Alerta #$id borrada."
            : "No encontré la alerta #$id entre las tuyas.");
    }

    private function resumen(int $chatId, string $args): void
    {
        $a = strtolower(trim($args));

        if ($a === '') {
            $hora = $this->repo->horaResumen($chatId);
            $this->tg->enviar($chatId, $hora
                ? "☀️ Te mando el resumen todos los días a las <b>$hora</b>.\nPara cambiarlo: <code>/resumen 18:00</code> · Para apagarlo: <code>/resumen off</code>"
                : "No tenés el resumen diario activado.\nActivalo así: <code>/resumen 9:00</code>");
            return;
        }
        if (in_array($a, ['off', 'no', 'apagar', 'desactivar', 'stop'], true)) {
            $this->repo->configurarResumen($chatId, null);
            $this->tg->enviar($chatId, '🔕 Listo, no te mando más el resumen diario.');
            return;
        }
        if (!preg_match('/^(\d{1,2})(?:[:.](\d{2}))?\s*(?:h|hs)?$/', $a, $p) || (int) $p[1] > 23 || (int) ($p[2] ?? 0) > 59) {
            $this->tg->enviar($chatId, 'No entendí la hora. Probá con <code>/resumen 9:00</code> o <code>/resumen 18:30</code>.');
            return;
        }
        $hora = sprintf('%02d:%02d', (int) $p[1], (int) ($p[2] ?? 0));
        $this->repo->configurarResumen($chatId, $hora);
        $this->tg->enviar($chatId, "☀️ Listo. Todos los días a las <b>$hora</b> te mando las cotizaciones.");
    }

    // ---------- botones (inline keyboard) ----------

    private function manejarBoton(array $cb): void
    {
        $chatId = (int) ($cb['message']['chat']['id'] ?? 0);
        $mensajeId = (int) ($cb['message']['message_id'] ?? 0);
        $data = (string) ($cb['data'] ?? '');

        try {
            if ($data === 'todas') {
                $this->tg->editar($chatId, $mensajeId, $this->msj->todas(), $this->botonesTodas());
                $this->tg->responderBoton($cb['id'], 'Actualizado');
            } elseif (str_starts_with($data, 'cot:') && ($casa = DolarApi::normalizarCasa(substr($data, 4)))) {
                $this->tg->editar($chatId, $mensajeId, $this->msj->una($casa), $this->botonesCotizacion($casa));
                $this->tg->responderBoton($cb['id'], 'Actualizado');
            } elseif (str_starts_with($data, 'sem:') && ($casa = DolarApi::normalizarCasa(substr($data, 4)))) {
                $this->tg->editar($chatId, $mensajeId, $this->msj->semana($casa), $this->botonesSemana($casa));
                $this->tg->responderBoton($cb['id']);
            } elseif (str_starts_with($data, 'del:')) {
                $id = (int) substr($data, 4);
                $ok = $this->repo->borrarAlerta($chatId, $id);
                [$texto, $teclado] = $this->msj->alertas($chatId);
                $this->tg->editar($chatId, $mensajeId, $texto, $teclado ?? ['inline_keyboard' => []]);
                $this->tg->responderBoton($cb['id'], $ok ? "Alerta #$id borrada" : 'Esa alerta ya no existe');
            } else {
                $this->tg->responderBoton($cb['id']);
            }
        } catch (TelegramException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if ($e instanceof \PDOException) {
                Database::reiniciar();
            }
            error_log('[bot] Error en botón ' . $data . ': ' . $e->getMessage());
            $this->tg->responderBoton($cb['id'], 'No pude actualizar, probá en un rato');
        }
    }

    private function tecladoPrincipal(): array
    {
        $botones = array_keys(self::BOTONES);
        return [
            'keyboard'        => [[['text' => $botones[0]], ['text' => $botones[1]]], [['text' => $botones[2]], ['text' => $botones[3]]]],
            'resize_keyboard' => true,
            'is_persistent'   => true,
        ];
    }

    private function botonesTodas(): array
    {
        return ['inline_keyboard' => [
            [['text' => '🔄 Actualizar', 'callback_data' => 'todas']],
        ]];
    }

    private function botonesSemana(string $actual): array
    {
        $botones = [];
        foreach (['blue' => 'Blue', 'oficial' => 'Oficial', 'bolsa' => 'MEP', 'contadoconliqui' => 'CCL'] as $casa => $nombre) {
            $botones[] = ['text' => ($casa === $actual ? '• ' : '') . $nombre, 'callback_data' => 'sem:' . $casa];
        }
        return ['inline_keyboard' => [$botones]];
    }

    private function botonesCotizacion(string $casa): array
    {
        return ['inline_keyboard' => [[
            ['text' => '🔄 Actualizar', 'callback_data' => 'cot:' . $casa],
            ['text' => '💵 Ver todas', 'callback_data' => 'todas'],
        ]]];
    }
}
