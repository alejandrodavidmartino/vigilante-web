<div class="page-head">
    <h1>Mis vigilancias</h1>
    <a class="button" href="/vigilancias/nueva">+ Nueva vigilancia</a>
</div>

<?php if ($watches === []): ?>
    <section class="card empty">
        <p><strong>Aún no vigilas ninguna página.</strong></p>
        <p class="muted">Añade una URL y, si quieres, un selector CSS como <code>.precio</code> o <code>#convocatorias</code> para fijarte solo en esa parte.</p>
        <a class="button" href="/vigilancias/nueva">Añadir la primera</a>
    </section>
<?php else: ?>
    <table class="list">
        <thead><tr><th>Vigilancia</th><th>Cada</th><th>Último cambio</th><th>Última comprobación</th><th>Cambios</th></tr></thead>
        <tbody>
        <?php foreach ($watches as $w): ?>
            <tr class="<?= $w['active'] ? '' : 'inactive' ?>">
                <td>
                    <a href="/vigilancias/<?= (int) $w['id'] ?>"><strong><?= e($w['name']) ?></strong></a>
                    <?php if (!$w['active']): ?><span class="badge">pausada</span><?php endif; ?>
                    <?php if ($w['last_error']): ?><span class="badge badge-error" title="<?= e($w['last_error']) ?>">error</span><?php endif; ?>
                    <div class="muted small truncate"><?= e($w['url']) ?><?= $w['selector'] ? ' · <code>' . e($w['selector']) . '</code>' : '' ?></div>
                </td>
                <td><?= (int) $w['frequency_minutes'] ?> min</td>
                <td><?= fecha($w['last_changed_at']) ?></td>
                <td><?= fecha($w['last_checked_at']) ?></td>
                <td><?= max(0, (int) $w['changes']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
