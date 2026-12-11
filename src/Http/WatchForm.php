<?php

declare(strict_types=1);

namespace Vigilante\Http;

use InvalidArgumentException;
use Vigilante\Extract\CssToXPath;
use Vigilante\Extract\NoiseFilter;
use Vigilante\Fetch\FetchException;
use Vigilante\Fetch\UrlGuard;

/** Valida y normaliza los datos del formulario de vigilancia. */
final class WatchForm
{
    /** @var array<string, string> */
    public array $errors = [];

    /** @var array<string, mixed> */
    public array $data = [];

    public function __construct(private readonly int $minFrequency = 5)
    {
    }

    /** @return array<string, mixed> valores por defecto de una vigilancia nueva */
    public static function defaults(): array
    {
        return [
            'name' => '', 'url' => '', 'selector' => '', 'frequency_minutes' => 60, 'threshold_percent' => 0,
            'ignore_noise' => 1, 'ignore_patterns' => '', 'notify_email' => 1, 'telegram_chat_id' => '', 'active' => 1,
        ];
    }

    /** @param array<string, mixed> $input normalmente $_POST */
    public function validate(array $input): bool
    {
        $this->errors = [];
        $str = static fn (string $key): string => trim((string) ($input[$key] ?? ''));

        $url = $str('url');
        try {
            UrlGuard::assertHttpUrl($url);
        } catch (FetchException $e) {
            $this->errors['url'] = $e->getMessage();
        }

        $name = $str('name');
        if ($name === '') {
            $name = (string) (parse_url($url, PHP_URL_HOST) ?: 'Vigilancia');
        }
        if (mb_strlen($name) > 120) {
            $this->errors['name'] = 'El nombre no puede pasar de 120 caracteres.';
        }

        $selector = $str('selector');
        if ($selector !== '') {
            try {
                CssToXPath::convert($selector);
            } catch (InvalidArgumentException $e) {
                $this->errors['selector'] = $e->getMessage();
            }
        }

        $frequency = filter_var($input['frequency_minutes'] ?? null, FILTER_VALIDATE_INT);
        if ($frequency === false || $frequency < $this->minFrequency || $frequency > 43200) {
            $this->errors['frequency_minutes'] = sprintf('La frecuencia debe estar entre %d minutos y 30 días (43200).', $this->minFrequency);
        }

        $threshold = filter_var(str_replace(',', '.', $str('threshold_percent') ?: '0'), FILTER_VALIDATE_FLOAT);
        if ($threshold === false || $threshold < 0 || $threshold > 100) {
            $this->errors['threshold_percent'] = 'El umbral es un porcentaje entre 0 y 100.';
        }

        $patterns = (string) ($input['ignore_patterns'] ?? '');
        foreach (NoiseFilter::splitLines($patterns) as $rule) {
            try {
                NoiseFilter::validateRule($rule);
            } catch (InvalidArgumentException $e) {
                $this->errors['ignore_patterns'] = $e->getMessage();
                break;
            }
        }

        $chat = $str('telegram_chat_id');
        if ($chat !== '' && !preg_match('/^(-?\d{1,20}|@[A-Za-z0-9_]{5,64})$/', $chat)) {
            $this->errors['telegram_chat_id'] = 'El chat de Telegram es un número (p. ej. 123456789) o un @canal.';
        }

        $this->data = [
            'name' => $name,
            'url' => $url,
            'selector' => $selector !== '' ? $selector : null,
            'frequency_minutes' => $frequency === false ? ($input['frequency_minutes'] ?? '') : $frequency,
            'threshold_percent' => $threshold === false ? $str('threshold_percent') : $threshold,
            'ignore_noise' => isset($input['ignore_noise']) ? 1 : 0,
            'ignore_patterns' => trim($patterns) !== '' ? trim($patterns) : null,
            'notify_email' => isset($input['notify_email']) ? 1 : 0,
            'telegram_chat_id' => $chat !== '' ? $chat : null,
            'active' => isset($input['active']) ? 1 : 0,
        ];

        return $this->errors === [];
    }
}
