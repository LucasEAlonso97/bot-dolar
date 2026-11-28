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

    private function revisarAlertas(array $cot): void
    {
        foreach ($this->repo->alertasActivas() as $a) {
            $actual = $cot[$a['casa']]['venta'] ?? null;
            if ($actual === null) {
                continue;
            }
            $valor = (float) $a['valor'];
            $cumple = $a['operador'] === '>' ? $actual >= $valor : $actual <= $valor;
            if (!$cumple) {
                continue;
            }

            $nombre = $cot[$a['casa']]['nombre'];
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
