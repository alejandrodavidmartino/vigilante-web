<?php

declare(strict_types=1);

namespace Vigilante;

/**
 * Configuración desde variables de entorno, con un archivo .env opcional
 * en la raíz del proyecto (las variables reales tienen prioridad).
 */
final class Config
{
    /** @param array<string, string> $values */
    private function __construct(private readonly array $values, public readonly string $rootDir)
    {
    }

    public static function load(string $rootDir): self
    {
        $values = [];
        $file = $rootDir . '/.env';
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = array_map('trim', explode('=', $line, 2));
                $values[$key] = trim($value, "\"'");
            }
        }
        foreach (array_merge($_ENV, getenv()) as $key => $value) {
            if (is_string($value) && (str_starts_with($key, 'APP_') || str_starts_with($key, 'DB_')
                || str_starts_with($key, 'MAIL_') || str_starts_with($key, 'TELEGRAM_') || str_starts_with($key, 'FETCH_')
                || str_starts_with($key, 'WATCH_'))) {
                $values[$key] = $value;
            }
        }

        return new self($values, $rootDir);
    }

    /** @param array<string, string> $values */
    public static function fromArray(array $values, string $rootDir): self
    {
        return new self($values, $rootDir);
    }

    public function get(string $key, string $default = ''): string
    {
        return $this->values[$key] ?? $default;
    }

    public function int(string $key, int $default): int
    {
        return isset($this->values[$key]) && is_numeric($this->values[$key]) ? (int) $this->values[$key] : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        if (!isset($this->values[$key])) {
            return $default;
        }

        return in_array(strtolower($this->values[$key]), ['1', 'true', 'yes', 'on', 'si', 'sí'], true);
    }

    public function appUrl(): string
    {
        return rtrim($this->get('APP_URL', 'http://localhost:8080'), '/');
    }
}
