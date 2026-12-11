<?php

declare(strict_types=1);

namespace Vigilante\Extract;

use RuntimeException;

final class SelectorNotFound extends RuntimeException
{
    public static function for(string $selector): self
    {
        return new self(sprintf('El selector "%s" no encuentra nada en la página.', $selector));
    }
}
