<?php

declare(strict_types=1);

namespace Vigilante\Extract;

use InvalidArgumentException;

/**
 * Traduce selectores CSS sencillos a XPath 1.0.
 *
 * Soporta: etiqueta, *, #id, .clase, [attr], [attr=valor], [attr*=valor],
 * [attr^=valor], combinador descendiente (espacio), hijo (>) y grupos (,).
 * Es suficiente para el caso típico ("#convocatorias", "div.precio > span")
 * sin arrastrar una dependencia externa.
 */
final class CssToXPath
{
    private const COMPOUND = '/\G(?<tag>[a-zA-Z][\w-]*|\*)?(?<rest>(?:#[\w-]+|\.[\w-]+|\[[^\]]+\])*)/u';

    public static function convert(string $css): string
    {
        $css = trim($css);
        if ($css === '') {
            throw new InvalidArgumentException('El selector está vacío.');
        }

        $groups = array_map(self::convertGroup(...), self::splitGroups($css));

        return implode(' | ', $groups);
    }

    /** @return list<string> */
    private static function splitGroups(string $css): array
    {
        $groups = [];
        $current = '';
        $depth = 0;
        $quote = null;

        foreach (mb_str_split($css) as $char) {
            if ($quote !== null) {
                $quote = $char === $quote ? null : $quote;
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '[') {
                $depth++;
            } elseif ($char === ']') {
                $depth--;
            } elseif ($char === ',' && $depth === 0) {
                $groups[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $groups[] = trim($current);

        foreach ($groups as $group) {
            if ($group === '') {
                throw new InvalidArgumentException('El selector tiene un grupo vacío (revisa las comas).');
            }
        }

        return $groups;
    }

    private static function convertGroup(string $selector): string
    {
        // Normaliza los espacios alrededor de ">" para que no cuenten como descendiente.
        $selector = preg_replace('/\s*>\s*/', '>', $selector) ?? $selector;
        $length = strlen($selector);
        $offset = 0;
        $xpath = '';
        $axis = '//';

        while ($offset < $length) {
            if (!preg_match(self::COMPOUND, $selector, $m, 0, $offset) || $m[0] === '') {
                throw new InvalidArgumentException(sprintf(
                    'Selector no soportado cerca de "%s". Usa etiquetas, #id, .clase, [atributo], espacios y ">".',
                    substr($selector, $offset, 20)
                ));
            }
            $offset += strlen($m[0]);
            $xpath .= $axis . self::compoundToStep($m['tag'] ?? '', $m['rest'] ?? '');

            if ($offset >= $length) {
                break;
            }

            $combinator = $selector[$offset];
            if ($combinator === '>') {
                $axis = '/';
                $offset++;
            } elseif (ctype_space($combinator)) {
                $axis = '//';
                while ($offset < $length && ctype_space($selector[$offset])) {
                    $offset++;
                }
            } else {
                throw new InvalidArgumentException(sprintf('Combinador "%s" no soportado.', $combinator));
            }
            if ($offset >= $length) {
                throw new InvalidArgumentException('El selector termina en un combinador.');
            }
        }

        return $xpath;
    }

    private static function compoundToStep(string $tag, string $rest): string
    {
        $step = $tag === '' || $tag === '*' ? '*' : strtolower($tag);

        preg_match_all('/#([\w-]+)|\.([\w-]+)|\[([^\]]+)\]/u', $rest, $parts, PREG_SET_ORDER);
        foreach ($parts as $part) {
            if (($part[1] ?? '') !== '') {
                $step .= '[@id=' . self::literal($part[1]) . ']';
            } elseif (($part[2] ?? '') !== '') {
                $step .= "[contains(concat(' ', normalize-space(@class), ' '), " . self::literal(' ' . $part[2] . ' ') . ')]';
            } else {
                $step .= self::attributePredicate($part[3]);
            }
        }

        return $step;
    }

    private static function attributePredicate(string $expr): string
    {
        if (!preg_match('/^\s*([\w-]+)\s*(?:([*^]?=)\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+)))?\s*$/u', $expr, $m)) {
            throw new InvalidArgumentException(sprintf('Atributo no soportado: [%s].', $expr));
        }
        $attr = '@' . strtolower($m[1]);
        $operator = $m[2] ?? '';
        if ($operator === '') {
            return "[$attr]";
        }
        $value = self::literal(($m[3] ?? '') . ($m[4] ?? '') . ($m[5] ?? ''));

        return match ($operator) {
            '=' => "[$attr=$value]",
            '*=' => "[contains($attr, $value)]",
            '^=' => "[starts-with($attr, $value)]",
        };
    }

    /** Literal XPath 1.0 seguro aunque contenga comillas simples y dobles. */
    private static function literal(string $value): string
    {
        if (!str_contains($value, "'")) {
            return "'$value'";
        }
        if (!str_contains($value, '"')) {
            return "\"$value\"";
        }
        $pieces = array_map(static fn (string $p): string => "'$p'", explode("'", $value));

        return 'concat(' . implode(", \"'\", ", $pieces) . ')';
    }
}
