<?php

declare(strict_types=1);

namespace Vigilante\Notify;

/** Envía avisos con la API HTTP de bots de Telegram (sendMessage). */
final class TelegramNotifier implements Notifier
{
    private const MAX_LENGTH = 4000; // Telegram admite 4096 caracteres

    public function __construct(
        private readonly string $botToken,
        private readonly string $apiBase = 'https://api.telegram.org',
    ) {
    }

    public function supports(array $watch): bool
    {
        return $this->botToken !== '' && trim((string) ($watch['telegram_chat_id'] ?? '')) !== '';
    }

    public function send(array $watch, Message $message): void
    {
        $text = $message->subject . "\n\n" . $message->text;
        if (mb_strlen($text) > self::MAX_LENGTH - 200) {
            $text = mb_substr($text, 0, self::MAX_LENGTH - 200) . "\n…";
        }
        $text .= "\n\n" . $message->link;

        $handle = curl_init(sprintf('%s/bot%s/sendMessage', $this->apiBase, $this->botToken));
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'chat_id' => trim((string) $watch['telegram_chat_id']),
                'text' => $text,
                'disable_web_page_preview' => 'true',
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($response === false) {
            throw new NotificationFailed('Telegram: ' . $error);
        }
        $data = json_decode((string) $response, true);
        if ($status !== 200 || !is_array($data) || ($data['ok'] ?? false) !== true) {
            throw new NotificationFailed(sprintf('Telegram: HTTP %d %s', $status, is_array($data) ? ($data['description'] ?? '') : ''));
        }
    }
}
