<?php

declare(strict_types=1);

namespace Vigilante\Http;

/** Router mínimo: método + patrón con {id} (número) o {token:hex} (hexadecimal). */
final class Router
{
    /** @var list<array{string, string, callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->routes[] = ['GET', self::compile($pattern), $handler];
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->routes[] = ['POST', self::compile($pattern), $handler];
    }

    public function dispatch(string $method, string $path): mixed
    {
        $path = '/' . trim($path, '/');
        $methodMismatch = false;
        foreach ($this->routes as [$routeMethod, $regex, $handler]) {
            if (!preg_match($regex, $path, $m)) {
                continue;
            }
            if ($routeMethod !== $method) {
                $methodMismatch = true;
                continue;
            }

            return $handler(...array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));
        }

        throw $methodMismatch ? new HttpError('Método no permitido.', 405) : HttpError::notFound();
    }

    private static function compile(string $pattern): string
    {
        $regex = preg_replace_callback(
            '#\{(\w+)(?::(hex))?\}#',
            static fn (array $m): string => sprintf('(?P<%s>%s)', $m[1], ($m[2] ?? '') === 'hex' ? '[a-f0-9]+' : '\d+'),
            $pattern
        );

        return '#^' . $regex . '$#';
    }
}
