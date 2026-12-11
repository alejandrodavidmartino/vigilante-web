<?php

declare(strict_types=1);

namespace Vigilante\Notify;

final class Message
{
    public function __construct(
        public readonly string $subject,
        public readonly string $text,
        public readonly string $link,
    ) {
    }
}
