<?php

declare(strict_types=1);

namespace Vigilante\Fetch;

/**
 * Descarga páginas con cURL: timeouts, user-agent propio, reintentos con
 * espera creciente, límite de tamaño, intervalo mínimo por dominio y
 * redirecciones seguidas a mano para validar cada salto contra SSRF.
 */
final class CurlFetcher implements PageFetcher
{
    private const MAX_REDIRECTS = 5;

    /** @var callable(float): void */
    private $sleeper;

    public function __construct(
        private readonly UrlGuard $guard,
        private readonly DomainThrottle $throttle,
        private readonly string $userAgent = 'VigilanteWeb/1.0 (+https://github.com/alejandrodavidmartino/vigilante-web)',
        private readonly int $timeout = 30,
        private readonly int $retries = 2,
        private readonly int $maxBytes = 5 * 1024 * 1024,
        ?callable $sleeper = null,
    ) {
        $this->sleeper = $sleeper ?? static fn (float $s) => usleep((int) ($s * 1_000_000));
    }

    public function fetch(string $url): FetchResult
    {
        $lastError = 'error desconocido';
        for ($attempt = 0; $attempt <= $this->retries; $attempt++) {
            if ($attempt > 0) {
                ($this->sleeper)(2 ** $attempt); // 2 s, 4 s, 8 s…
            }
            try {
                $result = $this->followRedirects($url);
            } catch (TransientFetchError $e) {
                $lastError = $e->getMessage();
                continue;
            }
            // 429 y 5xx suelen ser pasajeros: merece la pena reintentar.
            if ($result->status === 429 || $result->status >= 500) {
                $lastError = 'HTTP ' . $result->status;
                continue;
            }

            return $result;
        }

        throw new FetchException(sprintf('No se pudo descargar %s tras %d intentos: %s', $url, $this->retries + 1, $lastError));
    }

    private function followRedirects(string $url): FetchResult
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$status, $headers, $body] = $this->request($url);
            $location = $headers['location'] ?? null;
            if ($status >= 300 && $status < 400 && $location !== null) {
                $url = self::resolveUrl($url, $location);
                continue;
            }

            $contentType = $headers['content-type'] ?? '';

            return new FetchResult($status, Encoding::toUtf8($body, $contentType), $url, $contentType);
        }

        throw new FetchException('Demasiadas redirecciones.');
    }

    /** @return array{int, array<string, string>, string} */
    private function request(string $url): array
    {
        $ip = $this->guard->check($url); // lanza FetchException (no se reintenta)
        $parts = parse_url($url);
        $host = $parts['host'];
        $port = $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80);
        $this->throttle->wait($host);

        $headers = [];
        $body = '';
        $tooBig = false;
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_ENCODING => '', // acepta gzip/deflate/br y los descomprime
            CURLOPT_RESOLVE => [sprintf('%s:%d:%s', $host, $port, str_contains($ip, ':') ? "[$ip]" : $ip)],
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                'Accept-Language: es-ES,es;q=0.9,en;q=0.7',
            ],
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    $headers = []; // nueva respuesta (p. ej. tras un 100 Continue)
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$body, &$tooBig): int {
                $body .= $chunk;
                if (strlen($body) > $this->maxBytes) {
                    $tooBig = true;

                    return 0; // aborta la transferencia
                }

                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($tooBig) {
            throw new FetchException(sprintf('La página supera el límite de %d KB.', intdiv($this->maxBytes, 1024)));
        }
        if ($ok === false) {
            throw new TransientFetchError($error !== '' ? $error : 'fallo de red');
        }

        return [$status, $headers, $body];
    }

    private static function resolveUrl(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($location, '//')) {
            return $parts['scheme'] . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/');

        return $origin . $dir . $location;
    }
}
