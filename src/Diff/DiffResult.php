<?php

declare(strict_types=1);

namespace Vigilante\Diff;

final class DiffResult
{
    /** @param list<DiffLine> $lines */
    public function __construct(
        public readonly array $lines,
        public readonly int $added,
        public readonly int $removed,
        public readonly int $oldCount,
        public readonly int $newCount,
    ) {
    }

    public function hasChanges(): bool
    {
        return $this->added > 0 || $this->removed > 0;
    }

    /**
     * Porcentaje de líneas cambiadas sobre el total de ambas versiones.
     * Cambiar una línea de diez da un 10 %: una quitada y una añadida de veinte.
     */
    public function changePercent(): float
    {
        $total = $this->oldCount + $this->newCount;
        if ($total === 0) {
            return 0.0;
        }

        return round(($this->added + $this->removed) * 100 / $total, 2);
    }
}
