<?php

declare(strict_types=1);

namespace Vigilante\Fetch;

final class FetchResult
{
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly string $finalUrl,
        public readonly string $contentType = '',
    ) {
    }

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}
