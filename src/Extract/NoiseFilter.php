<?php

declare(strict_types=1);

namespace Vigilante\Extract;

use InvalidArgumentException;

/**
 * Sustituye por marcadores fijos las partes de una página que cambian en
 * cada visita sin que el contenido cambie de verdad: fechas, horas,
 * «hace 5 minutos», contadores de visitas o tokens aleatorios.
 */
final class NoiseFilter
{
    private const MONTHS = 'enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre'
        . '|january|february|march|april|may|june|july|august|september|october|november|december';

    /** @var array<string, string> patrón => reemplazo */
    private array $rules = [];

    /**
     * @param bool $defaults        aplica las reglas predefinidas de ruido
     * @param list<string> $custom  una regla por elemento: "/regex/flags" o texto literal a ignorar
     */
    public function __construct(bool $defaults = true, array $custom = [])
    {
        if ($defaults) {
            $this->rules = self::defaultRules();
        }
        foreach ($custom as $rule) {
            $rule = trim($rule);
            if ($rule === '') {
                continue;
            }
            $pattern = self::isRegex($rule) ? $rule : '/' . preg_quote($rule, '/') . '/u';
            self::assertValid($pattern);
            $this->rules[$pattern] = '{ignorado}';
        }
    }

    /** Crea el filtro a partir del texto del formulario (una regla por línea). */
    public static function fromText(bool $defaults, ?string $customText): self
    {
        return new self($defaults, self::splitLines($customText));
    }

    /** @return list<string> */
    public static function splitLines(?string $text): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R/u', (string) $text) ?: []),
            static fn (string $line): bool => $line !== ''
        ));
    }

    public function apply(string $text): string
    {
        foreach ($this->rules as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }

    /** @throws InvalidArgumentException si la regla es una expresión regular mal formada */
    public static function validateRule(string $rule): void
    {
        $rule = trim($rule);
        if ($rule !== '' && self::isRegex($rule)) {
            self::assertValid($rule);
        }
    }

    private static function isRegex(string $rule): bool
    {
        return (bool) preg_match('#^/.+/[imsuxU]*$#s', $rule);
    }

    private static function assertValid(string $pattern): void
    {
        set_error_handler(static fn (): bool => true);
        try {
            $ok = preg_match($pattern, '') !== false;
        } finally {
            restore_error_handler();
        }
        if (!$ok) {
            throw new InvalidArgumentException(sprintf('Expresión regular no válida: %s', $pattern));
        }
    }

    /** @return array<string, string> */
    private static function defaultRules(): array
    {
        $months = self::MONTHS;

        return [
            // 2026-12-11, 2026-12-11T10:15:00+01:00
            '/\b\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)?\b/u' => '{fecha}',
            // 11/12/2026, 11-12-26, 11.12.2026
            '/\b\d{1,2}[\/.-]\d{1,2}[\/.-]\d{2,4}\b/u' => '{fecha}',
            // 11 de diciembre de 2026, 11 diciembre 2026, December 11, 2026
            "/\\b\\d{1,2}\\s+(?:de\\s+)?(?:$months)(?:\\s+(?:de\\s+)?\\d{4})?\\b/iu" => '{fecha}',
            "/\\b(?:$months)\\s+\\d{1,2}(?:,?\\s+\\d{4})?\\b/iu" => '{fecha}',
            // 10:15, 10:15:30, 10:15 pm
            '/\b\d{1,2}:\d{2}(?::\d{2})?(?:\s?[ap]\.?\s?m\.?)?(?=\W|$)/iu' => '{hora}',
            // hace 5 minutos, 3 hours ago
            '/\bhace\s+(?:\d+|un|una|unos|unas)\s+(?:segundos?|minutos?|horas?|d[ií]as?|semanas?|mes(?:es)?|años?)\b/iu' => '{hace}',
            '/\b\d+\s+(?:seconds?|minutes?|hours?|days?|weeks?|months?|years?)\s+ago\b/iu' => '{hace}',
            // 1.234 visitas, 87 comentarios, 12 likes
            '/\b\d[\d.,]*\s*(visitas|vistas|lecturas|comentarios|me gusta|seguidores|views|comments|likes|followers|shares)\b/iu' => '{n} $1',
            // tokens: cadenas largas que mezclan letras y números (CSRF, nonces, ids de sesión)
            '/\b(?=[A-Za-z0-9_-]*\d)(?=[A-Za-z0-9_-]*[A-Za-z])[A-Za-z0-9_-]{24,}\b/u' => '{token}',
        ];
    }
}
