<?php

declare(strict_types=1);

namespace Vigilante\Monitor;

use DateTimeImmutable;
use Throwable;
use Vigilante\Diff\DiffFormatter;
use Vigilante\Diff\LineDiff;
use Vigilante\Extract\Extractor;
use Vigilante\Extract\NoiseFilter;
use Vigilante\Fetch\PageFetcher;
use Vigilante\Notify\Dispatcher;
use Vigilante\Notify\Message;
use Vigilante\Storage\SnapshotRepository;
use Vigilante\Storage\WatchRepository;

/**
 * Una comprobación: descargar, extraer, quitar ruido, comparar con la
 * última versión guardada y, si el cambio supera el umbral, guardarlo y avisar.
 */
final class Checker
{
    /** Errores seguidos tras los que se avisa de que la vigilancia está fallando. */
    public const ERROR_ALERT_AFTER = 3;

    public function __construct(
        private readonly WatchRepository $watches,
        private readonly SnapshotRepository $snapshots,
        private readonly PageFetcher $fetcher,
        private readonly Extractor $extractor,
        private readonly LineDiff $differ,
        private readonly Dispatcher $dispatcher,
        private readonly string $appUrl,
    ) {
    }

    /** @param array<string, mixed> $watch fila de watches con user_email */
    public function check(array $watch, ?DateTimeImmutable $now = null): CheckResult
    {
        $now ??= new DateTimeImmutable();
        $id = (int) $watch['id'];
        $frequency = (int) $watch['frequency_minutes'];

        try {
            $page = $this->fetcher->fetch((string) $watch['url']);
            if (!$page->isSuccess()) {
                throw new \RuntimeException('La página respondió HTTP ' . $page->status);
            }
            $text = $this->extractor->extract($page->body, $watch['selector'] ?? null);
            $filter = NoiseFilter::fromText((bool) $watch['ignore_noise'], $watch['ignore_patterns'] ?? null);
            $content = $filter->apply($text);
        } catch (Throwable $e) {
            return $this->fail($watch, $now, $e->getMessage());
        }

        $hash = hash('sha256', $content);
        $latest = $this->snapshots->latest($id);

        if ($latest === null) {
            $this->snapshots->create($id, $hash, $content, null, 0, 0, $now);
            $this->watches->markChecked($id, $now, $frequency, false);

            return new CheckResult(CheckResult::BASELINE, 'versión inicial guardada');
        }

        if (hash_equals((string) $latest['content_hash'], $hash)) {
            $this->watches->markChecked($id, $now, $frequency, false);

            return new CheckResult(CheckResult::UNCHANGED);
        }

        $diff = $this->differ->compare((string) $latest['content'], $content);
        $percent = $diff->changePercent();
        $threshold = (float) $watch['threshold_percent'];

        if ($percent < $threshold || !$diff->hasChanges()) {
            // No se guarda: los cambios pequeños se acumulan hasta superar el umbral.
            $this->watches->markChecked($id, $now, $frequency, false);

            return new CheckResult(CheckResult::BELOW_THRESHOLD, sprintf('%.2f %% < %.2f %%', $percent, $threshold), $percent);
        }

        $snapshotId = $this->snapshots->create($id, $hash, $content, $percent, $diff->added, $diff->removed, $now);
        $this->watches->markChecked($id, $now, $frequency, true);

        $message = new Message(
            sprintf('Cambio en «%s» (%s %%)', $watch['name'], self::number($percent)),
            sprintf("%s\n+%d líneas, -%d líneas\n\n%s", $watch['url'], $diff->added, $diff->removed, DiffFormatter::toText($diff)),
            sprintf('%s/vigilancias/%d/cambios/%d', $this->appUrl, $id, $snapshotId),
        );
        $errors = $this->dispatcher->dispatch($watch, $message);

        return new CheckResult(CheckResult::CHANGED, sprintf('+%d -%d', $diff->added, $diff->removed), $percent, $errors);
    }

    /** @param array<string, mixed> $watch */
    private function fail(array $watch, DateTimeImmutable $now, string $error): CheckResult
    {
        $id = (int) $watch['id'];
        $count = $this->watches->markFailed($id, $now, (int) $watch['frequency_minutes'], $error);
        $errors = [];

        if ($count === self::ERROR_ALERT_AFTER) {
            $errors = $this->dispatcher->dispatch($watch, new Message(
                sprintf('La vigilancia «%s» está fallando', $watch['name']),
                sprintf("%s\n\n%d comprobaciones seguidas con error. Último error:\n%s", $watch['url'], $count, $error),
                sprintf('%s/vigilancias/%d', $this->appUrl, $id),
            ));
        }

        return new CheckResult(CheckResult::ERROR, $error, null, $errors);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}
