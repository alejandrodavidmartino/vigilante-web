<?php

declare(strict_types=1);

/** Escapa texto para HTML. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Campo oculto con el token CSRF para formularios POST. */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Vigilante\Http\Session::csrfToken()) . '">';
}

/** Fecha de la base de datos en formato legible. */
function fecha(?string $value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);

    return $date ? $date->format('d/m/Y H:i') : $value;
}

function porcentaje(mixed $value): string
{
    return $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',') . ' %';
}

/** Redirección 303 (tras un POST el navegador hace GET) y fin de la petición. */
function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}
