<?php use Vigilante\Http\Session; ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'Vigilante web') ?> · Vigilante web</title>
    <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="/"><span class="brand-mark" aria-hidden="true">◉</span> Vigilante web</a>
    <?php if (Session::userId() !== null): ?>
        <nav>
            <a href="/vigilancias">Vigilancias</a>
            <a class="button button-small" href="/vigilancias/nueva">+ Nueva</a>
            <form method="post" action="/logout" class="inline"><?= csrf_field() ?><button class="link">Salir</button></form>
        </nav>
    <?php endif; ?>
</header>
<main class="container">
    <?php foreach ($flashes as $flash): ?>
        <p class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></p>
    <?php endforeach; ?>
    <?= $content ?>
</main>
</body>
</html>
