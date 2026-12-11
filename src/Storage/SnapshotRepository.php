<?php

declare(strict_types=1);

namespace Vigilante\Storage;

use DateTimeImmutable;
use PDO;

final class SnapshotRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function latest(int $watchId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM snapshots WHERE watch_id = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$watchId]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id, int $watchId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM snapshots WHERE id = ? AND watch_id = ?');
        $stmt->execute([$id, $watchId]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function previous(int $id, int $watchId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM snapshots WHERE watch_id = ? AND id < ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$watchId, $id]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Versiones sin el contenido (para listados).
     *
     * @return list<array<string, mixed>>
     */
    public function listForWatch(int $watchId, int $limit = 100): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, watch_id, content_hash, change_percent, lines_added, lines_removed, created_at
             FROM snapshots WHERE watch_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit)
        );
        $stmt->execute([$watchId]);

        return $stmt->fetchAll();
    }

    /**
     * Últimos cambios con contenido, para el feed RSS (excluye la versión inicial).
     *
     * @return list<array<string, mixed>>
     */
    public function recentChanges(int $watchId, int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM snapshots WHERE watch_id = ? AND change_percent IS NOT NULL ORDER BY id DESC LIMIT ' . max(1, $limit)
        );
        $stmt->execute([$watchId]);

        return $stmt->fetchAll();
    }

    public function create(
        int $watchId,
        string $hash,
        string $content,
        ?float $changePercent,
        int $added,
        int $removed,
        DateTimeImmutable $now,
    ): int {
        $this->pdo->prepare(
            'INSERT INTO snapshots (watch_id, content_hash, content, change_percent, lines_added, lines_removed, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$watchId, $hash, $content, $changePercent, $added, $removed, Clock::format($now)]);

        return (int) $this->pdo->lastInsertId();
    }
}
