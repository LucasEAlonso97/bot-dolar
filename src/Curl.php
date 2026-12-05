<?php
declare(strict_types=1);

namespace BotDolar;

final class Curl
{
    /**
     * En Windows, además de los certificados de PHP, confía en los que tiene instalados Windows.
     *
     * Hace falta cuando un antivirus (Avast, AVG, ESET, Kaspersky...) revisa las conexiones HTTPS
     * con su propio certificado: Windows lo conoce, pero el PHP de XAMPP no, y curl falla con
     * "SSL certificate problem: unable to get local issuer certificate".
     * La verificación de certificados sigue activa; solo se suma la lista de Windows.
     */
    public static function usarCertificadosDeWindows(\CurlHandle $ch): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return;
        }
        $nativo = defined('CURLSSLOPT_NATIVE_CA') ? CURLSSLOPT_NATIVE_CA : 16;   // 16 = valor en libcurl 7.71+
        if ((curl_version()['version_number'] ?? 0) >= 0x074700) {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, $nativo);
        }
    }
}
