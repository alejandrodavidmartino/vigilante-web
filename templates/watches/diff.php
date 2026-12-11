<p class="small"><a href="/vigilancias/<?= (int) $watch['id'] ?>">← <?= e($watch['name']) ?></a></p>
<div class="page-head">
    <div>
        <h1>Cambio del <?= fecha($snapshot['created_at']) ?></h1>
        <p class="muted small">
            Comparado con la versión del <?= fecha($previous['created_at'] ?? null) ?> ·
            <span class="plus">+<?= (int) $snapshot['lines_added'] ?></span>
            <span class="minus">−<?= (int) $snapshot['lines_removed'] ?></span>
            · <?= porcentaje($snapshot['change_percent']) ?>
        </p>
    </div>
    <a class="button button-secondary" href="?<?= $full ? '' : 'completo=1' ?>"><?= $full ? 'Solo los cambios' : 'Ver texto completo' ?></a>
</div>
<div class="card flush"><?= $diffHtml ?></div>
