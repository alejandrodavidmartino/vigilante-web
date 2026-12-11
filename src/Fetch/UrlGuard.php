<?php

declare(strict_types=1);

namespace Vigilante\Fetch;

/**
 * Evita que la herramienta se use para leer la red interna (SSRF):
 * solo http/https y solo hosts que resuelven a IP públicas.
 */
final class UrlGuard
{
    public function __construct(
        private readonly bool $allowPrivate = false,
        /** @var callable(string): list<string> */
        private $resolver = null,
    ) {
        $this->resolver ??= self::dnsResolve(...);
    }

    public static function assertHttpUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host']) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new FetchException('La URL debe empezar por http:// o https:// y tener un dominio válido.');
        }
    }

    /**
     * Comprueba la URL y devuelve la IP a la que hay que conectar, para fijarla
     * en cURL y que un cambio de DNS entre la comprobación y la descarga no la burle.
     */
    public function check(string $url): string
    {
        self::assertHttpUrl($url);
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolver)($host);
        if ($ips === []) {
            throw new FetchException(sprintf('No se pudo resolver el dominio %s.', $host));
        }
        if (!$this->allowPrivate) {
            foreach ($ips as $ip) {
                if (!self::isPublicIp($ip)) {
                    throw new FetchException(sprintf('%s apunta a una dirección privada o reservada (%s).', $host, $ip));
                }
            }
        }

        return $ips[0];
    }

    public static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /** @return list<string> */
    private static function dnsResolve(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        $records = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($records as $record) {
            if (!empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }
}
