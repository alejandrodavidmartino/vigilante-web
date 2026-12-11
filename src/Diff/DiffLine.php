<?php

declare(strict_types=1);

namespace Vigilante\Diff;

final class DiffLine
{
    public const EQUAL = 'equal';
    public const ADDED = 'added';
    public const REMOVED = 'removed';

    public function __construct(
        public readonly string $type,
        public readonly string $text,
        public readonly ?int $oldNumber,
        public readonly ?int $newNumber,
    ) {
    }
}
