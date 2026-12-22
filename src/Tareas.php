<?php
declare(strict_types=1);

namespace BotDolar;

use BotDolar\Formato as F;

/** Lo que el bot hace solo cada cierto tiempo: revisar alertas y mandar resúmenes. */
final class Tareas
{
    public function __construct(
        private Telegram $tg,
        private DolarApi $dolar,
        private Repositorio $repo,
        private Mensajes $msj,
    ) {}

    public function ejecutar(): void
    {
        $cot = $this->dolar->todas(forzar: true);
        $this->repo->guardarCotizaciones($cot);
        $this->revisarAlertas($cot);
        $this->enviarResumenes();
    }

    /** ¿Una variación del día cumple una alerta por porcentaje? '>' sube, '<' baja, '~' cualquiera. */
    public static function cumplePorcentaje(string $operador, float $porcentaje, float $variacion): bool
    {
        return match ($operador) {
            '>'     => $variacion >= $porcentaje,
            '<'     => $variacion <= -$porcentaje,
            default => abs($variacion) >= $porcentaje,
        };
    }

    private function revisarAlertas(array $cot): void
    {
        $cierres = null; // se calculan solo si hay alertas por porcentaje
        $hoy = date('Y-m-d');

        foreach ($this->repo->alertasActivas() as $a) {
            $actual = $cot[$a['casa']]['venta'] ?? null;
            if ($actual === null) {
                continue;
            }
            $nombre = $cot[$a['casa']]['nombre'];
            $valor = (float) $a['valor'];

            if (($a['tipo'] ?? 'precio') === 'porcentaje') {
                if ($a['ultimo_aviso'] === $hoy) {
                    continue; // hoy ya avisó
                }
                $cierres ??= $this->repo->cierresAnteriores();
                $cierre = $cierres[$a['casa']] ?? null;
                if (!$cierre) {
                    continue; // todavía no hay cierre de ayer para comparar
                }
                $variacion = ($actual / $cierre - 1) * 100;
                if (!self::cumplePorcentaje($a['operador'], $valor, $variacion)) {
                    continue;
                }
                $emoji = $variacion >= 0 ? '📈' : '📉';
                $verbo = $variacion >= 0 ? 'subió' : 'bajó';
                $texto = "$emoji <b>¡Alerta!</b>\nEl dólar <b>$nombre</b> $verbo <b>"
                       . number_format(abs($variacion), 1, ',', '.') . '%</b> hoy.'
                       . "\nPasó de " . F::pesos($cierre) . ' (cierre de ayer) a <b>' . F::pesos($actual) . '</b>.'
                       . "\n\n<i>Esta alerta sigue activa: te vuelve a avisar otro día si pasa lo mismo.</i>";
                $this->repo->marcarAvisoDiario((int) $a['id']);
                $this->enviarSeguro((int) $a['chat_id'], $texto);
                continue;
            }

            // Alerta de precio: avisa una vez y se desactiva
            $cumple = $a['operador'] === '>' ? $actual >= $valor : $actual <= $valor;
            if (!$cumple) {
                continue;
            }
            $verbo = $a['operador'] === '>' ? 'superó' : 'bajó de';
            $texto = "🚨 <b>¡Alerta!</b>\nEl dólar <b>$nombre</b> $verbo " . F::pesos($valor)
                   . ".\nAhora está en <b>" . F::pesos($actual) . '</b>.'
                   . "\n\n<i>Esta alerta ya se cumplió y se desactivó. Creá otra con /alerta.</i>";

            // Se marca antes de enviar: si el envío falla, no se repite cada 2 minutos.
            $this->repo->marcarAlertaDisparada((int) $a['id']);
            $this->enviarSeguro((int) $a['chat_id'], $texto);
        }
    }

    private function enviarResumenes(): void
    {
        $pendientes = $this->repo->resumenesPendientes();
        if (!$pendientes) {
            return;
        }
        $texto = $this->msj->todas('☀️ <b>Resumen del dólar · ' . date('d/m') . '</b>');
        foreach ($pendientes as $chatId) {
            $this->repo->marcarResumenEnviado($chatId);
            $this->enviarSeguro($chatId, $texto);
        }
    }

    private function enviarSeguro(int $chatId, string $texto): void
    {
        try {
            $this->tg->enviar($chatId, $texto);
        } catch (TelegramException $e) {
            // 403: el usuario bloqueó al bot o lo sacaron del grupo
            if ($e->getCode() === 403) {
                $this->repo->desactivarUsuario($chatId);
            }
            error_log("[tareas] No se pudo enviar a $chatId: " . $e->getMessage());
        }
    }
}
