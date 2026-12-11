<?php

declare(strict_types=1);

/*
 * Comprueba las vigilancias pendientes. Pensado para ejecutarse desde cron
 * cada minuto; cada vigilancia decide su propia frecuencia.
 *
 *   php bin/check.php            vigilancias que tocan ahora
 *   php bin/check.php --all      todas las activas, toque o no
 *   php bin/check.php --id=7     solo la vigilancia 7, toque o no
 *
 * Crontab:  * * * * * php /ruta/a/vigilante-web/bin/check.php >> /ruta/a/vigilante-web/var/check.log 2>&1
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Vigilante\App;
use Vigilante\Monitor\CheckResult;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo desde consola.');
}

$options = getopt('', ['all', 'id:', 'limit:']);
$app = App::boot();

// Un cerrojo evita que dos pasadas de cron se pisen si una tarda más de un minuto.
$varDir = $app->config->rootDir . '/var';
if (!is_dir($varDir)) {
    mkdir($varDir, 0775, true);
}
$lock = fopen($varDir . '/check.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, date('[Y-m-d H:i:s] ') . "Ya hay otra comprobación en marcha.\n");
    exit(0);
}

$now = new DateTimeImmutable();
$repo = $app->watches();
if (isset($options['id'])) {
    $watch = $repo->findWithOwner((int) $options['id']);
    $watches = $watch !== null ? [$watch] : [];
} elseif (isset($options['all'])) {
    $watches = $repo->due($now->modify('+100 years'), (int) ($options['limit'] ?? 1000));
} else {
    $watches = $repo->due($now, (int) ($options['limit'] ?? 100));
}

if ($watches === []) {
    exit(0);
}

$checker = $app->checker();
$exitCode = 0;
foreach ($watches as $watch) {
    $result = $checker->check($watch);
    $line = sprintf('%s #%d %s: %s', date('[Y-m-d H:i:s]'), $watch['id'], $watch['name'], $result->status);
    if ($result->detail !== '') {
        $line .= ' (' . $result->detail . ')';
    }
    echo $line, "\n";
    foreach ($result->notifyErrors as $error) {
        echo "    aviso no enviado: $error\n";
    }
    if ($result->status === CheckResult::ERROR) {
        $exitCode = 1;
    }
}

exit($exitCode);
