<?php
declare(strict_types=1);

namespace BotDolar;

use BotDolar\Formato as F;

/** Arma los textos que manda el bot. */
final class Mensajes
{
    public function __construct(
        private DolarApi $dolar,
        private Repositorio $repo,
    ) {}

    public function todas(string $titulo = '💵 <b>Dólar hoy</b>'): string
    {
        $cot = $this->dolar->todas();
        $cierres = $this->cierres();
        $lineas = [$titulo, ''];

        foreach ($cot as $casa => $d) {
            $linea = '<b>' . $d['nombre'] . '</b>  ';
            $linea .= $d['compra'] !== null ? F::pesos($d['compra']) . ' / ' : '';
            $linea .= '<b>' . F::pesos($d['venta']) . '</b>';
            if (isset($cierres[$casa]) && $cierres[$casa] > 0) {
                $linea .= '  ' . F::variacion(($d['venta'] / $cierres[$casa] - 1) * 100);
            }
            $lineas[] = $linea;
        }

        $lineas[] = '';
        $lineas[] = '<i>Compra / Venta' . ($cierres ? ' · variación contra ayer' : '') . '</i>';
        $lineas[] = '<i>Actualizado ' . $this->ultimaActualizacion($cot) . ' · dolarapi.com</i>';
        return implode("\n", $lineas);
    }

    public function una(string $casa): string
    {
        $d = $this->dolar->una($casa);
        if ($d === null) {
            return 'No encontré la cotización de ese dólar ahora mismo.';
        }
        $l = ['💵 <b>Dólar ' . $d['nombre'] . '</b>', ''];
        if ($d['compra'] !== null) {
            $l[] = 'Compra: ' . F::pesos($d['compra']);
        }
        $l[] = 'Venta: <b>' . F::pesos($d['venta']) . '</b>';

        $cierre = $this->cierres()[$casa] ?? null;
        if ($cierre) {
            $l[] = 'Contra ayer: ' . F::variacion(($d['venta'] / $cierre - 1) * 100) . ' (era ' . F::pesos($cierre) . ')';
        }
        if ($casa !== 'oficial' && ($of = $this->dolar->una('oficial'))) {
            $l[] = 'Brecha con el oficial: ' . number_format(($d['venta'] / $of['venta'] - 1) * 100, 1, ',', '.') . '%';
        }
        $l[] = '';
        $l[] = '<i>Actualizado ' . F::fecha($d['fecha']) . '</i>';
        return implode("\n", $l);
    }

    public function brecha(): string
    {
        $cot = $this->dolar->todas();
        $oficial = $cot['oficial']['venta'] ?? null;
        if (!$oficial) {
            return 'No tengo la cotización oficial ahora para calcular la brecha.';
        }
        $l = ['📊 <b>Brecha con el oficial</b> (' . F::pesos($oficial) . ')', ''];
        foreach (['blue', 'bolsa', 'contadoconliqui', 'cripto', 'tarjeta'] as $casa) {
            if (!isset($cot[$casa])) {
                continue;
            }
            $p = ($cot[$casa]['venta'] / $oficial - 1) * 100;
            $l[] = sprintf('<b>%s</b>  %s  →  %s%%', $cot[$casa]['nombre'], F::pesos($cot[$casa]['venta']),
                ($p >= 0 ? '+' : '') . number_format($p, 1, ',', '.'));
        }
        return implode("\n", $l);
    }

    public function conversion(float $monto, bool $desdeDolares, string $casa): string
    {
        $d = $this->dolar->una($casa);
        if ($d === null) {
            return 'No encontré la cotización de ese dólar ahora mismo.';
        }
        if ($desdeDolares) {
            $l = ['💱 <b>US$ ' . F::numero($monto) . '</b> al dólar ' . $d['nombre'], ''];
            if ($d['compra'] !== null) {
                $l[] = 'Si los vendés: <b>' . F::pesos($monto * $d['compra']) . '</b>  (a ' . F::pesos($d['compra']) . ')';
            }
            $l[] = 'Si los comprás: <b>' . F::pesos($monto * $d['venta']) . '</b>  (a ' . F::pesos($d['venta']) . ')';
        } else {
            $l = ['💱 <b>' . F::pesos($monto) . '</b> al dólar ' . $d['nombre'], ''];
            $l[] = 'Te alcanza para <b>US$ ' . number_format($monto / $d['venta'], 2, ',', '.') . '</b>  (a ' . F::pesos($d['venta']) . ')';
        }
        return implode("\n", $l);
    }

    public function alertas(int $chatId): array
    {
        $alertas = $this->repo->alertasDe($chatId);
        if (!$alertas) {
            return ["🔕 No tenés alertas activas.\n\nCreá una así:\n<code>/alerta blue &gt; 1700</code>", null];
        }
        $l = ['🔔 <b>Tus alertas</b>', ''];
        $botones = [];
        foreach ($alertas as $a) {
            $l[] = '#' . $a['id'] . '  ' . $this->describirAlerta($a);
            $botones[] = [['text' => '❌ Borrar #' . $a['id'], 'callback_data' => 'del:' . $a['id']]];
        }
        $l[] = '';
        $l[] = '<i>Cada alerta avisa una sola vez y después se borra.</i>';
        return [implode("\n", $l), ['inline_keyboard' => $botones]];
    }

    public function describirAlerta(array $a): string
    {
        $nombre = DolarApi::CASAS[$a['casa']] ?? $a['casa'];
        $verbo = $a['operador'] === '>' ? 'supere' : 'baje de';
        return "$nombre $verbo " . F::pesos((float) $a['valor']);
    }

    public function ayuda(): string
    {
        return <<<TXT
        🤖 <b>Bot del Dólar</b>

        <b>Cotizaciones</b>
        /dolar — todas las cotizaciones
        /blue /oficial /mep /ccl /cripto /tarjeta /mayorista
        /brecha — diferencia con el oficial

        <b>Conversor</b>
        /convertir 100 — US$ 100 a pesos (blue)
        /convertir 100 mep — con otro dólar
        /convertir 150000 pesos — cuántos dólares comprás

        <b>Alertas</b>
        /alerta blue &gt; 1700 — avisame si supera $1.700
        /alerta mep &lt; 1500 — avisame si baja de $1.500
        /alertas — ver y borrar tus alertas

        <b>Resumen diario</b>
        /resumen 9:00 — te mando las cotizaciones todos los días
        /resumen off — desactivarlo
        TXT;
    }

    private function cierres(): array
    {
        try {
            return $this->repo->cierresAnteriores();
        } catch (\Throwable) {
            return []; // la variación es un extra: si falla, se muestra igual lo demás
        }
    }

    private function ultimaActualizacion(array $cot): string
    {
        $fechas = array_filter(array_column($cot, 'fecha'));
        if (!$fechas) {
            return 'recién';
        }
        usort($fechas, fn($a, $b) => strcmp($b, $a));
        return F::fecha($fechas[0]);
    }
}
