<?php
declare(strict_types=1);

namespace BotDolar;

/** Funciones para mostrar números y fechas al estilo argentino. */
final class Formato
{
    /** 1695 -> "$1.695" · 1661.9 -> "$1.661,90" */
    public static function pesos(float $v): string
    {
        return '$' . self::numero($v);
    }

    public static function numero(float $v): string
    {
        $decimales = abs($v - round($v)) < 0.005 ? 0 : 2;
        return number_format($v, $decimales, ',', '.');
    }

    /** 2.5 -> "2,5%" · 3 -> "3%" · 0.25 -> "0,25%" */
    public static function porcentaje(float $v): string
    {
        $t = rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
        return $t . '%';
    }

    /** +1.234 -> "▲ 1,2%" */
    public static function variacion(float $porcentaje): string
    {
        if (abs($porcentaje) < 0.05) {
            return '＝ 0%';
        }
        $flecha = $porcentaje > 0 ? '▲' : '▼';
        return $flecha . ' ' . number_format(abs($porcentaje), 1, ',', '.') . '%';
    }

    /** "2026-11-28T12:00:00.000Z" -> "28/11 09:00" en hora local */
    public static function fecha(string $iso): string
    {
        if ($iso === '') {
            return '';
        }
        try {
            $d = new \DateTimeImmutable($iso);
            return $d->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('d/m H:i');
        } catch (\Exception) {
            return '';
        }
    }

    /**
     * Interpreta montos escritos a la argentina o a la inglesa:
     * "1700", "1.700", "1700,50", "1.700,50", "1700.5", "150k" -> float
     */
    public static function leerMonto(string $texto): ?float
    {
        $t = strtolower(str_replace([' ', '$'], '', trim($texto)));
        $multiplicador = 1;
        if (str_ends_with($t, 'k')) {
            $multiplicador = 1000;
            $t = substr($t, 0, -1);
        }
        if (str_contains($t, ',')) {
            $t = str_replace(['.', ','], ['', '.'], $t);           // 1.700,50 -> 1700.50
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $t)) {
            $t = str_replace('.', '', $t);                         // 1.700 -> 1700
        }
        if (!preg_match('/^\d+(\.\d+)?$/', $t)) {
            return null;
        }
        $v = (float) $t * $multiplicador;
        return $v > 0 ? $v : null;
    }

    public static function html(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
