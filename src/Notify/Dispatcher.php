<?php

declare(strict_types=1);

namespace Vigilante\Notify;

/** Reparte un aviso entre los canales que tenga activos la vigilancia. */
final class Dispatcher
{
    /** @param list<Notifier> $notifiers */
    public function __construct(private readonly array $notifiers)
    {
    }

    /**
     * @param array<string, mixed> $watch
     * @return list<string> errores de envío (vacío si todo fue bien)
     */
    public function dispatch(array $watch, Message $message): array
    {
        $errors = [];
        foreach ($this->notifiers as $notifier) {
            if (!$notifier->supports($watch)) {
                continue;
            }
            try {
                $notifier->send($watch, $message);
            } catch (NotificationFailed $e) {
                $errors[] = $e->getMessage();
            }
        }

        return $errors;
    }
}
