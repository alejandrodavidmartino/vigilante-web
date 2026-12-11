<?php

declare(strict_types=1);

namespace Vigilante\Notify;

interface Notifier
{
    /** @param array<string, mixed> $watch fila de la vigilancia con user_email */
    public function supports(array $watch): bool;

    /**
     * @param array<string, mixed> $watch
     * @throws NotificationFailed
     */
    public function send(array $watch, Message $message): void;
}
