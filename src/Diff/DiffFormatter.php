<?php

declare(strict_types=1);

namespace Vigilante\Diff;

/**
 * Presenta un DiffResult como HTML (página de historial) o como texto
 * unificado (+/-) para los avisos por email y Telegram.
 */
final class DiffFormatter
{
    /** Bloques de cambios con $context líneas iguales alrededor; el resto se pliega. */
    public static function toHtml(DiffResult $diff, int $context = 3): string
    {
        $html = '<table class="diff"><tbody>';
        foreach (self::hunks($diff, $context) as $hunk) {
            if ($hunk === null) {
                $html .= '<tr class="diff-skip"><td colspan="3">⋯</td></tr>';
                continue;
            }
            foreach ($hunk as $line) {
                [$class, $sign] = match ($line->type) {
                    DiffLine::ADDED => ['diff-added', '+'],
                    DiffLine::REMOVED => ['diff-removed', '−'],
                    default => ['diff-equal', ' '],
                };
                $html .= sprintf(
                    '<tr class="%s"><td class="diff-num">%s</td><td class="diff-num">%s</td><td class="diff-text"><span class="diff-sign" aria-hidden="true">%s</span>%s</td></tr>',
                    $class,
                    $line->oldNumber ?? '',
                    $line->newNumber ?? '',
                    $sign,
                    htmlspecialchars($line->text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                );
            }
        }

        return $html . '</tbody></table>';
    }

    public static function toText(DiffResult $diff, int $context = 1, int $maxLines = 40): string
    {
        $out = [];
        foreach (self::hunks($diff, $context) as $hunk) {
            if ($hunk === null) {
                $out[] = '…';
                continue;
            }
            foreach ($hunk as $line) {
                $out[] = match ($line->type) {
                    DiffLine::ADDED => '+ ' . $line->text,
                    DiffLine::REMOVED => '- ' . $line->text,
                    default => '  ' . $line->text,
                };
            }
        }
        if (count($out) > $maxLines) {
            $hidden = count($out) - $maxLines;
            $out = array_slice($out, 0, $maxLines);
            $out[] = sprintf('… (%d líneas más en el historial)', $hidden);
        }

        return implode("\n", $out);
    }

    /**
     * Agrupa las líneas en bloques con contexto; null marca un tramo plegado.
     *
     * @return list<list<DiffLine>|null>
     */
    public static function hunks(DiffResult $diff, int $context): array
    {
        $lines = $diff->lines;
        $count = count($lines);
        $keep = array_fill(0, $count, false);
        foreach ($lines as $index => $line) {
            if ($line->type !== DiffLine::EQUAL) {
                for ($k = max(0, $index - $context); $k <= min($count - 1, $index + $context); $k++) {
                    $keep[$k] = true;
                }
            }
        }

        $hunks = [];
        $current = [];
        foreach ($lines as $index => $line) {
            if ($keep[$index]) {
                $current[] = $line;
            } elseif ($current !== []) {
                $hunks[] = $current;
                $current = [];
                $hunks[] = null;
            } elseif ($hunks === [] || end($hunks) !== null) {
                $hunks[] = null;
            }
        }
        if ($current !== []) {
            $hunks[] = $current;
        }

        return $hunks;
    }
}
