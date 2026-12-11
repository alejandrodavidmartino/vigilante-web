<?php

declare(strict_types=1);

namespace Vigilante\Monitor;

final class CheckResult
{
    public const BASELINE = 'baseline';
    public const UNCHANGED = 'unchanged';
    public const BELOW_THRESHOLD = 'below_threshold';
    public const CHANGED = 'changed';
    public const ERROR = 'error';

    /** @param list<string> $notifyErrors */
    public function __construct(
        public readonly string $status,
        public readonly string $detail = '',
        public readonly ?float $changePercent = null,
        public readonly array $notifyErrors = [],
    ) {
    }
}
