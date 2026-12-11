<div class="page-head">
    <div>
        <h1><?= e($watch['name']) ?></h1>
        <p class="muted small"><a href="<?= e($watch['url']) ?>" rel="noopener noreferrer" target="_blank"><?= e($watch['url']) ?></a>
            <?= $watch['selector'] ? ' · <code>' . e($watch['selector']) . '</code>' : '' ?></p>
    </div>
    <div class="actions">
        <form method="post" action="/vigilancias/<?= (int) $watch['id'] ?>/comprobar" class="inline"><?= csrf_field() ?><button class="button">Comprobar ahora</button></form>
        <a class="button button-secondary" href="/vigilancias/<?= (int) $watch['id'] ?>/editar">Editar</a>
    </div>
</div>

<dl class="facts">
    <div><dt>Frecuencia</dt><dd>cada <?= (int) $watch['frequency_minutes'] ?> min</dd></div>
    <div><dt>Umbral</dt><dd><?= porcentaje($watch['threshold_percent']) ?></dd></div>
    <div><dt>Última comprobación</dt><dd><?= fecha($watch['last_checked_at']) ?></dd></div>
    <div><dt>Próxima</dt><dd><?= $watch['active'] ? fecha($watch['next_check_at']) : 'pausada' ?></dd></div>
    <div><dt>RSS</dt><dd><a href="<?= e($feedUrl) ?>">feed de cambios</a></dd></div>
</dl>

<?php if ($watch['last_error']): ?>
    <p class="flash flash-error">Último error (<?= (int) $watch['error_count'] ?> seguidos): <?= e($watch['last_error']) ?></p>
<?php endif; ?>

<h2>Historial</h2>
<?php if ($snapshots === []): ?>
    <p class="muted">Todavía no hay versiones. Pulsa «Comprobar ahora» o espera a la próxima pasada del cron.</p>
<?php else: ?>
    <ol class="timeline">
        <?php foreach ($snapshots as $s): ?>
            <li>
                <?php if ($s['change_percent'] === null): ?>
                    <span class="dot"></span><span><?= fecha($s['created_at']) ?></span> <span class="muted">· versión inicial</span>
                <?php else: ?>
                    <span class="dot dot-change"></span>
                    <a href="/vigilancias/<?= (int) $watch['id'] ?>/cambios/<?= (int) $s['id'] ?>"><?= fecha($s['created_at']) ?></a>
                    <span class="plus">+<?= (int) $s['lines_added'] ?></span>
                    <span class="minus">−<?= (int) $s['lines_removed'] ?></span>
                    <span class="muted">· <?= porcentaje($s['change_percent']) ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>

<form method="post" action="/vigilancias/<?= (int) $watch['id'] ?>/borrar" class="danger-zone">
    <?= csrf_field() ?>
    <label class="check small"><input type="checkbox" name="confirm" required> Sí, quiero borrarla</label>
    <button class="link danger">Borrar esta vigilancia y su historial</button>
</form>
