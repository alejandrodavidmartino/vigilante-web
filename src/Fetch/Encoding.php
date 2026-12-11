<?php

declare(strict_types=1);

namespace Vigilante\Fetch;

use ValueError;

final class Encoding
{
    /** Convierte el HTML a UTF-8 según la cabecera Content-Type o la etiqueta <meta charset>. */
    public static function toUtf8(string $body, string $contentType = ''): string
    {
        $charset = self::charsetFrom($contentType) ?? self::charsetFrom(substr($body, 0, 4096));
        if ($charset !== null && !in_array($charset, ['utf-8', 'utf8'], true)) {
            try {
                return mb_convert_encoding($body, 'UTF-8', $charset);
            } catch (ValueError) {
                // Charset desconocido: se intenta lo mismo que sin declaración.
            }
        }
        if (!mb_check_encoding($body, 'UTF-8')) {
            return mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
        }

        return $body;
    }

    private static function charsetFrom(string $text): ?string
    {
        if (preg_match('/charset\s*=\s*["\']?([\w.:-]+)/i', $text, $m)) {
            return strtolower($m[1]);
        }

        return null;
    }
}
