<?php

declare(strict_types=1);

namespace Vigilante\Storage;

use DateTimeImmutable;

/** Fechas siempre como texto 'Y-m-d H:i:s' para que el SQL sirva en MySQL y SQLite. */
final class Clock
{
    public static function format(DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}
