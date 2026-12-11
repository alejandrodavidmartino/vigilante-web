<?php

declare(strict_types=1);

namespace Vigilante\Diff;

/**
 * Diff línea a línea basado en la subsecuencia común más larga (LCS).
 *
 * Antes de la tabla LCS recorta el prefijo y el sufijo comunes, que en
 * páginas vigiladas suelen ser casi todo el texto, así que la parte
 * cuadrática trabaja con muy pocas líneas. Si aun así el hueco es enorme
 * se marca el bloque entero como sustituido en vez de agotar la memoria.
 */
final class LineDiff
{
    public function __construct(private readonly int $maxCells = 4_000_000)
    {
    }

    public function compare(string $old, string $new): DiffResult
    {
        $a = self::lines($old);
        $b = self::lines($new);
        $n = count($a);
        $m = count($b);

        $start = 0;
        while ($start < $n && $start < $m && $a[$start] === $b[$start]) {
            $start++;
        }
        $endA = $n;
        $endB = $m;
        while ($endA > $start && $endB > $start && $a[$endA - 1] === $b[$endB - 1]) {
            $endA--;
            $endB--;
        }

        $ops = [];
        for ($i = 0; $i < $start; $i++) {
            $ops[] = [DiffLine::EQUAL, $i, $i];
        }
        array_push($ops, ...$this->middle($a, $b, $start, $endA, $start, $endB));
        for ($i = $endA, $j = $endB; $i < $n; $i++, $j++) {
            $ops[] = [DiffLine::EQUAL, $i, $j];
        }

        $lines = [];
        $added = $removed = 0;
        foreach ($ops as [$type, $i, $j]) {
            if ($type === DiffLine::EQUAL) {
                $lines[] = new DiffLine($type, $a[$i], $i + 1, $j + 1);
            } elseif ($type === DiffLine::REMOVED) {
                $lines[] = new DiffLine($type, $a[$i], $i + 1, null);
                $removed++;
            } else {
                $lines[] = new DiffLine($type, $b[$j], null, $j + 1);
                $added++;
            }
        }

        return new DiffResult($lines, $added, $removed, $n, $m);
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     * @return list<array{string, ?int, ?int}>
     */
    private function middle(array $a, array $b, int $a0, int $a1, int $b0, int $b1): array
    {
        $rows = $a1 - $a0;
        $cols = $b1 - $b0;
        $ops = [];

        if ($rows === 0 || $cols === 0 || $rows * $cols > $this->maxCells) {
            for ($i = $a0; $i < $a1; $i++) {
                $ops[] = [DiffLine::REMOVED, $i, null];
            }
            for ($j = $b0; $j < $b1; $j++) {
                $ops[] = [DiffLine::ADDED, null, $j];
            }

            return $ops;
        }

        // $len[i][j] = LCS de a[a0+i..a1) y b[b0+j..b1)
        $len = array_fill(0, $rows + 1, array_fill(0, $cols + 1, 0));
        for ($i = $rows - 1; $i >= 0; $i--) {
            $rowA = $a[$a0 + $i];
            for ($j = $cols - 1; $j >= 0; $j--) {
                $len[$i][$j] = $rowA === $b[$b0 + $j]
                    ? $len[$i + 1][$j + 1] + 1
                    : max($len[$i + 1][$j], $len[$i][$j + 1]);
            }
        }

        $i = $j = 0;
        while ($i < $rows && $j < $cols) {
            if ($a[$a0 + $i] === $b[$b0 + $j]) {
                $ops[] = [DiffLine::EQUAL, $a0 + $i, $b0 + $j];
                $i++;
                $j++;
            } elseif ($len[$i + 1][$j] >= $len[$i][$j + 1]) {
                $ops[] = [DiffLine::REMOVED, $a0 + $i, null];
                $i++;
            } else {
                $ops[] = [DiffLine::ADDED, null, $b0 + $j];
                $j++;
            }
        }
        for (; $i < $rows; $i++) {
            $ops[] = [DiffLine::REMOVED, $a0 + $i, null];
        }
        for (; $j < $cols; $j++) {
            $ops[] = [DiffLine::ADDED, null, $b0 + $j];
        }

        return $ops;
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        return $text === '' ? [] : (preg_split('/\R/u', $text) ?: []);
    }
}
