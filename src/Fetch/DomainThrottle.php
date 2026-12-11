<?php

declare(strict_types=1);

namespace Vigilante\Fetch;

/**
 * Respeta un intervalo mínimo entre peticiones al mismo dominio para no
 * cargar los servidores vigilados cuando varias vigilancias comparten host.
 */
final class DomainThrottle
{
    /** @var array<string, float> */
    private array $lastRequest = [];

    /** @var callable(float): void */
    private $sleeper;

    /** @var callable(): float */
    private $clock;

    public function __construct(
        private readonly float $minIntervalSeconds = 5.0,
        ?callable $sleeper = null,
        ?callable $clock = null,
    ) {
        $this->sleeper = $sleeper ?? static fn (float $s) => usleep((int) ($s * 1_000_000));
        $this->clock = $clock ?? static fn (): float => microtime(true);
    }

    public function wait(string $host): void
    {
        $host = self::key($host);
        $now = ($this->clock)();
        if (isset($this->lastRequest[$host])) {
            $pending = $this->lastRequest[$host] + $this->minIntervalSeconds - $now;
            if ($pending > 0) {
                ($this->sleeper)($pending);
                $now += $pending;
            }
        }
        $this->lastRequest[$host] = $now;
    }

    /** Agrupa www.ejemplo.com y ejemplo.com como el mismo dominio. */
    private static function key(string $host): string
    {
        $host = strtolower($host);

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}
