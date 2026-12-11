<?php

declare(strict_types=1);

namespace Vigilante\Storage;

use DateTimeImmutable;
use PDO;

final class WatchRepository
{
    private const FIELDS = [
        'name', 'url', 'selector', 'frequency_minutes', 'threshold_percent', 'ignore_noise',
        'ignore_patterns', 'notify_email', 'telegram_chat_id', 'active',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function allForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT w.*, (SELECT COUNT(*) FROM snapshots s WHERE s.watch_id = w.id) - 1 AS changes
             FROM watches w WHERE w.user_id = ? ORDER BY w.name'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findForUser(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM watches WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM watches WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findByFeedToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM watches WHERE feed_token = ?');
        $stmt->execute([$token]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Vigilancias activas cuya próxima comprobación ya ha llegado, con el email del dueño.
     *
     * @return list<array<string, mixed>>
     */
    public function due(DateTimeImmutable $now, int $limit = 100): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT w.*, u.email AS user_email FROM watches w JOIN users u ON u.id = w.user_id
             WHERE w.active = 1 AND (w.next_check_at IS NULL OR w.next_check_at <= ?)
             ORDER BY w.next_check_at LIMIT ' . max(1, $limit)
        );
        $stmt->execute([Clock::format($now)]);

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findWithOwner(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT w.*, u.email AS user_email FROM watches w JOIN users u ON u.id = w.user_id WHERE w.id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    /** @param array<string, mixed> $data */
    public function create(int $userId, array $data): int
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));
        $data['user_id'] = $userId;
        $data['feed_token'] = bin2hex(random_bytes(16));
        $data['created_at'] = Clock::format(new DateTimeImmutable());
        $columns = array_keys($data);

        $stmt = $this->pdo->prepare(sprintf(
            'INSERT INTO watches (%s) VALUES (%s)',
            implode(', ', $columns),
            implode(', ', array_fill(0, count($columns), '?'))
        ));
        $stmt->execute(array_values($data));

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, int $userId, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));
        $sets = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($data)));
        // Al editar se comprueba en la siguiente pasada del cron.
        $stmt = $this->pdo->prepare("UPDATE watches SET $sets, next_check_at = NULL WHERE id = ? AND user_id = ?");
        $stmt->execute([...array_values($data), $id, $userId]);
    }

    public function delete(int $id, int $userId): void
    {
        $this->pdo->prepare('DELETE FROM watches WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    }

    public function markChecked(int $id, DateTimeImmutable $now, int $frequencyMinutes, bool $changed): void
    {
        $sql = 'UPDATE watches SET last_checked_at = ?, next_check_at = ?, last_error = NULL, error_count = 0'
            . ($changed ? ', last_changed_at = ?' : '') . ' WHERE id = ?';
        $params = [Clock::format($now), Clock::format($now->modify("+$frequencyMinutes minutes"))];
        if ($changed) {
            $params[] = Clock::format($now);
        }
        $params[] = $id;
        $this->pdo->prepare($sql)->execute($params);
    }

    /** @return int número de errores seguidos tras registrar este */
    public function markFailed(int $id, DateTimeImmutable $now, int $frequencyMinutes, string $error): int
    {
        $this->pdo->prepare(
            'UPDATE watches SET last_checked_at = ?, next_check_at = ?, last_error = ?, error_count = error_count + 1 WHERE id = ?'
        )->execute([
            Clock::format($now),
            Clock::format($now->modify("+$frequencyMinutes minutes")),
            mb_substr($error, 0, 500),
            $id,
        ]);
        $stmt = $this->pdo->prepare('SELECT error_count FROM watches WHERE id = ?');
        $stmt->execute([$id]);

        return (int) $stmt->fetchColumn();
    }
}
