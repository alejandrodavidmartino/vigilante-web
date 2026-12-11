<?php

declare(strict_types=1);

namespace Vigilante\Fetch;

interface PageFetcher
{
    /** @throws FetchException si no se pudo obtener la página tras los reintentos */
    public function fetch(string $url): FetchResult;
}
