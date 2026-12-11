<?php

declare(strict_types=1);

namespace Vigilante\Http;

use RuntimeException;

final class HttpError extends RuntimeException
{
    public static function notFound(): self
    {
        return new self('Página no encontrada.', 404);
    }

    public static function forbidden(string $message = 'Petición no permitida.'): self
    {
        return new self($message, 403);
    }
}
