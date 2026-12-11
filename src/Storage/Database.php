<?php

declare(strict_types=1);

namespace Vigilante\Storage;

use PDO;
use Vigilante\Config;

final class Database
{
    public static function connect(Config $config): PDO
    {
        $dsn = $config->get('DB_DSN', 'sqlite:var/vigilante.sqlite');
        if (str_starts_with($dsn, 'sqlite:') && !str_starts_with($dsn, 'sqlite::memory:')) {
            $path = substr($dsn, 7);
            if (!preg_match('#^([a-zA-Z]:)?[/\\\\]#', $path)) {
                $path = $config->rootDir . '/' . $path;
            }
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0775, true);
            }
            $dsn = 'sqlite:' . $path;
        }

        return self::fromDsn($dsn, $config->get('DB_USER') ?: null, $config->get('DB_PASS') ?: null);
    }

    public static function fromDsn(string $dsn, ?string $user = null, ?string $password = null): PDO
    {
        $pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        if (self::isSqlite($pdo)) {
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        }

        return $pdo;
    }

    public static function isSqlite(PDO $pdo): bool
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }

    /** Crea las tablas si no existen (schema distinto para MySQL y SQLite). */
    public static function migrate(PDO $pdo, string $rootDir): void
    {
        $file = $rootDir . '/database/' . (self::isSqlite($pdo) ? 'schema.sqlite.sql' : 'schema.mysql.sql');
        $sql = (string) file_get_contents($file);
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }
    }
}
