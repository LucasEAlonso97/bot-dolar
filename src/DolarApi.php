<?php
declare(strict_types=1);

namespace BotDolar;

/** Obtiene las cotizaciones desde dolarapi.com (gratis, sin registro). */
final class DolarApi
{
    /** Nombre corto para mostrar, en el orden en que se listan. */
    public const CASAS = [
        'oficial'         => 'Oficial',
        'blue'            => 'Blue',
        'bolsa'           => 'MEP',
        'contadoconliqui' => 'CCL',
        'cripto'          => 'Cripto',
        'tarjeta'         => 'Tarjeta',
        'mayorista'       => 'Mayorista',
    ];

    /** Formas en que el usuario puede escribir cada tipo de dólar. */
    private const ALIAS = [
        'oficial' => 'oficial', 'bna' => 'oficial', 'nacion' => 'oficial',
        'blue' => 'blue', 'informal' => 'blue',
        'mep' => 'bolsa', 'bolsa' => 'bolsa',
        'ccl' => 'contadoconliqui', 'contadoconliqui' => 'contadoconliqui', 'liqui' => 'contadoconliqui',
        'cripto' => 'cripto', 'usdt' => 'cripto', 'crypto' => 'cripto',
        'tarjeta' => 'tarjeta', 'turista' => 'tarjeta',
        'mayorista' => 'mayorista',
    ];

    private ?array $cache = null;
    private int $cacheHasta = 0;

    public function __construct(
        private string $baseUrl = 'https://dolarapi.com/v1',
        private int $segundosCache = 60,
    ) {}

    public static function normalizarCasa(string $texto): ?string
    {
        $t = strtolower(trim($texto));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
        return self::ALIAS[$t] ?? null;
    }

    /**
     * Devuelve todas las cotizaciones indexadas por casa.
     * @return array<string, array{casa:string, nombre:string, compra:?float, venta:float, fecha:string}>
     */
    public function todas(bool $forzar = false): array
    {
        if (!$forzar && $this->cache !== null && time() < $this->cacheHasta) {
            return $this->cache;
        }

        $ch = curl_init(rtrim($this->baseUrl, '/') . '/dolares');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        Curl::usarCertificadosDeWindows($ch);
        $crudo = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $datos = is_string($crudo) ? json_decode($crudo, true) : null;
        if ($status !== 200 || !is_array($datos)) {
            if ($this->cache !== null) {
                return $this->cache; // mejor un dato de hace un rato que nada
            }
            throw new \RuntimeException('No se pudo obtener la cotización del dólar');
        }

        $resultado = [];
        foreach ($datos as $d) {
            $casa = $d['casa'] ?? null;
            if (!isset(self::CASAS[$casa]) || !isset($d['venta'])) {
                continue;
            }
            $resultado[$casa] = [
                'casa'   => $casa,
                'nombre' => self::CASAS[$casa],
                'compra' => isset($d['compra']) ? (float) $d['compra'] : null,
                'venta'  => (float) $d['venta'],
                'fecha'  => (string) ($d['fechaActualizacion'] ?? ''),
            ];
        }
        // Mantener el orden de CASAS
        $ordenado = array_filter(array_replace(array_fill_keys(array_keys(self::CASAS), null), $resultado));

        $this->cache = $ordenado;
        $this->cacheHasta = time() + $this->segundosCache;
        return $ordenado;
    }

    public function una(string $casa): ?array
    {
        return $this->todas()[$casa] ?? null;
    }
}
