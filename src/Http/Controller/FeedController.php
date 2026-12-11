<?php

declare(strict_types=1);

namespace Vigilante\Http\Controller;

use Vigilante\Diff\DiffFormatter;
use Vigilante\Diff\LineDiff;
use Vigilante\Feed\RssFeed;
use Vigilante\Http\HttpError;
use Vigilante\Storage\SnapshotRepository;
use Vigilante\Storage\WatchRepository;

/** RSS público por vigilancia; el token largo del enlace hace de contraseña. */
final class FeedController
{
    public function __construct(
        private readonly WatchRepository $watches,
        private readonly SnapshotRepository $snapshots,
        private readonly string $appUrl,
    ) {
    }

    public function show(string $token): string
    {
        $watch = strlen($token) === 32 ? $this->watches->findByFeedToken($token) : null;
        if ($watch === null) {
            throw HttpError::notFound();
        }

        $differ = new LineDiff();
        $items = [];
        foreach ($this->snapshots->recentChanges((int) $watch['id']) as $snapshot) {
            $previous = $this->snapshots->previous((int) $snapshot['id'], (int) $watch['id']);
            $diff = $differ->compare((string) ($previous['content'] ?? ''), (string) $snapshot['content']);
            $items[] = $snapshot + ['diff_html' => DiffFormatter::toHtml($diff, 1)];
        }

        header('Content-Type: application/rss+xml; charset=UTF-8');

        return RssFeed::build($watch, $items, $this->appUrl);
    }
}
