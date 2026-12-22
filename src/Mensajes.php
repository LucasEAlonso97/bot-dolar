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
        $l[] = '<i>Las alertas de precio avisan una vez y se borran. Las de porcentaje avisan como máximo una vez por día y siguen activas.</i>';
        return [implode("\n", $l), ['inline_keyboard' => $botones]];
    }

    public function describirAlerta(array $a): string
    {
        $nombre = DolarApi::CASAS[$a['casa']] ?? $a['casa'];
        if (($a['tipo'] ?? 'precio') === 'porcentaje') {
            $pct = F::porcentaje((float) $a['valor']);
            return match ($a['operador']) {
                '>'     => "$nombre suba $pct en el día",
                '<'     => "$nombre baje $pct en el día",
                default => "$nombre se mueva $pct en el día",
            };
        }
        $verbo = $a['operador'] === '>' ? 'supere' : 'baje de';
        return "$nombre $verbo " . F::pesos((float) $a['valor']);
    }

    /** Últimos 7 días de un dólar, con un minigráfico. */
    public function semana(string $casa): string
    {
        $nombre = DolarApi::CASAS[$casa] ?? $casa;
        $dias = $this->repo->cierresDiarios($casa, 7);

        // El valor de hoy siempre es el de ahora mismo.
        if ($d = $this->dolar->una($casa)) {
            $dias[date('Y-m-d')] = $d['venta'];
        }
        ksort($dias);

        if (count($dias) < 2) {
            return "📈 <b>Dólar $nombre · últimos 7 días</b>\n\n"
                 . "Todavía no tengo suficiente historial. El bot guarda las cotizaciones mientras está prendido, así que en unos días vas a ver acá cómo se movió.";
        }

        $valores = array_values($dias);
        $min = min($valores);
        $max = max($valores);
        $l = ["📈 <b>Dólar $nombre · últimos 7 días</b>", '', '<code>' . self::minigrafico($valores) . '</code>', ''];

        $anterior = null;
        foreach ($dias as $fecha => $venta) {
            $etiqueta = $fecha === date('Y-m-d') ? 'Hoy   ' : self::diaCorto($fecha);
            $linea = "<code>$etiqueta</code>  " . F::pesos($venta);
            if ($anterior !== null) {
                $linea .= '  ' . F::variacion(($venta / $anterior - 1) * 100);
            }
            $l[] = $linea;
            $anterior = $venta;
        }

        $fechaMin = array_search($min, $dias, true);
        $fechaMax = array_search($max, $dias, true);
        $l[] = '';
        $cuando = fn($f) => $f === date('Y-m-d') ? 'hoy' : trim(self::diaCorto((string) $f));
        $l[] = 'Mínimo ' . F::pesos($min) . ' (' . $cuando($fechaMin) . ') · Máximo ' . F::pesos($max) . ' (' . $cuando($fechaMax) . ')';
        $l[] = 'En el período: ' . F::variacion((end($valores) / reset($valores) - 1) * 100);
        if (count($dias) < 7) {
            $l[] = '<i>Faltan días en los que el bot estuvo apagado.</i>';
        }
        return implode("\n", $l);
    }

    /** [1640, 1650, 1700] -> "▁▂█" */
    public static function minigrafico(array $valores): string
    {
        $barras = ['▁', '▂', '▃', '▄', '▅', '▆', '▇', '█'];
        $min = min($valores);
        $rango = max($valores) - $min;
        $s = '';
        foreach ($valores as $v) {
            $s .= $rango > 0 ? $barras[(int) round(($v - $min) / $rango * 7)] : $barras[3];
        }
        return $s;
    }

    /** "2026-12-16" -> "Mié 16" */
    private static function diaCorto(string $fecha): string
    {
        $nombres = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
        $t = strtotime($fecha);
        return str_pad($nombres[(int) date('w', $t)] . ' ' . date('d', $t), 6);
    }

    public function ayuda(): string
    {
        return <<<TXT
        🤖 <b>Bot del Dólar</b>

        <b>Cotizaciones</b>
        /dolar — todas las cotizaciones
        /blue /oficial /mep /ccl /cripto /tarjeta /mayorista
        /brecha — diferencia con el oficial
        /semana — cómo se movió en los últimos 7 días (/semana mep)

        <b>Conversor</b>
        /convertir 100 — US$ 100 a pesos (blue)
        /convertir 100 mep — con otro dólar
        /convertir 150000 pesos — cuántos dólares comprás

        <b>Alertas</b>
        /alerta blue &gt; 1700 — avisame si supera $1.700
        /alerta mep &lt; 1500 — avisame si baja de $1.500
        /alerta blue +2% — avisame si sube 2% en el día
        /alerta blue 3% — avisame si se mueve 3% (para arriba o abajo)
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
