<?php

declare(strict_types=1);

namespace Vigilante\Fetch;

use RuntimeException;

/** Error de red que merece reintento (timeout, conexión rechazada…). */
final class TransientFetchError extends RuntimeException
{
}
