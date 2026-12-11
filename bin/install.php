<?php

declare(strict_types=1);

// Crea las tablas en la base de datos configurada en .env (idempotente).

require dirname(__DIR__) . '/vendor/autoload.php';

use Vigilante\App;
use Vigilante\Storage\Database;

$app = App::boot();
Database::migrate($app->pdo(), $app->config->rootDir);
echo "Tablas creadas o ya existentes.\n";
