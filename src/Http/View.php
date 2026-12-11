<?php

declare(strict_types=1);

namespace Vigilante\Http;

final class View
{
    public function __construct(private readonly string $templateDir)
    {
    }

    /** @param array<string, mixed> $vars */
    public function render(string $template, array $vars = [], int $status = 200): string
    {
        http_response_code($status);
        $content = $this->partial($template, $vars);

        return $this->partial('layout', $vars + ['content' => $content, 'flashes' => Session::takeFlashes()]);
    }

    /** @param array<string, mixed> $vars */
    public function partial(string $template, array $vars = []): string
    {
        $file = $this->templateDir . '/' . $template . '.php';
        extract($vars, EXTR_SKIP);
        ob_start();
        require $file;

        return (string) ob_get_clean();
    }
}
