<?php

declare(strict_types=1);

namespace Vigilante\Storage;

use DateTimeImmutable;
use PDO;

final class UserRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([mb_strtolower($email)]);

        return $stmt->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, email, created_at FROM users WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public function create(string $email, string $password): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO users (email, password_hash, created_at) VALUES (?, ?, ?)');
        $stmt->execute([mb_strtolower($email), password_hash($password, PASSWORD_DEFAULT), Clock::format(new DateTimeImmutable())]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $id]);
    }

    public function countRecentFailures(string $ip, DateTimeImmutable $since): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at >= ?');
        $stmt->execute([$ip, Clock::format($since)]);

        return (int) $stmt->fetchColumn();
    }

    public function recordFailure(string $ip, DateTimeImmutable $now): void
    {
        $this->pdo->prepare('INSERT INTO login_attempts (ip, attempted_at) VALUES (?, ?)')->execute([$ip, Clock::format($now)]);
        // Limpieza oportunista de intentos viejos.
        $this->pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([Clock::format($now->modify('-1 day'))]);
    }

    public function clearFailures(string $ip): void
    {
        $this->pdo->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
    }
}
