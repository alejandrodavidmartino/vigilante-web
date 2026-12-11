<?php
$action = $watch === null ? '/vigilancias/nueva' : '/vigilancias/' . (int) $watch['id'] . '/editar';
$err = static fn (string $field): string => isset($errors[$field]) ? '<span class="error">' . e($errors[$field]) . '</span>' : '';
?>
<h1><?= e($title) ?></h1>

<form method="post" action="<?= e($action) ?>" class="card stack">
    <?= csrf_field() ?>
    <label>URL de la página
        <input type="url" name="url" value="<?= e($values['url']) ?>" required placeholder="https://ejemplo.com/convocatorias">
        <?= $err('url') ?>
    </label>
    <label>Nombre <small class="muted">(opcional; si lo dejas vacío se usa el dominio)</small>
        <input type="text" name="name" value="<?= e($values['name']) ?>" maxlength="120" placeholder="Convocatorias del ayuntamiento">
        <?= $err('name') ?>
    </label>
    <label>Selector CSS <small class="muted">(opcional: vigila solo esa parte)</small>
        <input type="text" name="selector" value="<?= e($values['selector'] ?? '') ?>" placeholder=".precio, #convocatorias, main article h2">
        <?= $err('selector') ?>
    </label>
    <div class="row">
        <label>Comprobar cada (minutos)
            <input type="number" name="frequency_minutes" value="<?= e($values['frequency_minutes']) ?>" min="<?= (int) $minFrequency ?>" max="43200" required>
            <?= $err('frequency_minutes') ?>
        </label>
        <label>Avisar si cambia al menos (%)
            <input type="text" inputmode="decimal" name="threshold_percent" value="<?= e($values['threshold_percent']) ?>">
            <?= $err('threshold_percent') ?>
        </label>
    </div>

    <fieldset>
        <legend>Ruido</legend>
        <label class="check"><input type="checkbox" name="ignore_noise" value="1" <?= $values['ignore_noise'] ? 'checked' : '' ?>>
            Ignorar fechas, horas, «hace 5 minutos», contadores de visitas y tokens aleatorios</label>
        <label>Ignorar además <small class="muted">(una regla por línea: texto literal o <code>/expresión regular/</code>)</small>
            <textarea name="ignore_patterns" rows="3" placeholder="/Visitantes: \d+/"><?= e($values['ignore_patterns'] ?? '') ?></textarea>
            <?= $err('ignore_patterns') ?>
        </label>
    </fieldset>

    <fieldset>
        <legend>Avisos</legend>
        <label class="check"><input type="checkbox" name="notify_email" value="1" <?= $values['notify_email'] ? 'checked' : '' ?>> Por email a mi cuenta</label>
        <label>Chat de Telegram <small class="muted">(opcional: id numérico o @canal donde esté el bot)</small>
            <input type="text" name="telegram_chat_id" value="<?= e($values['telegram_chat_id'] ?? '') ?>" placeholder="123456789">
            <?= $err('telegram_chat_id') ?>
        </label>
        <label class="check"><input type="checkbox" name="active" value="1" <?= $values['active'] ? 'checked' : '' ?>> Activa</label>
    </fieldset>

    <div class="actions">
        <button class="button"><?= $watch === null ? 'Crear vigilancia' : 'Guardar cambios' ?></button>
        <button class="button button-secondary" name="preview" value="1">Previsualizar el texto</button>
        <a href="<?= $watch === null ? '/vigilancias' : '/vigilancias/' . (int) $watch['id'] ?>">Cancelar</a>
    </div>
</form>

<?php if ($previewError !== null): ?>
    <section class="card"><h2>Previsualización</h2><p class="flash flash-error"><?= e($previewError) ?></p></section>
<?php elseif ($previewText !== null): ?>
    <section class="card">
        <h2>Previsualización <small class="muted"><?= count(explode("\n", $previewText)) ?> líneas</small></h2>
        <p class="muted small">Este es el texto que se compara en cada comprobación. Todavía no se ha guardado nada.</p>
        <pre class="preview"><?= e(mb_substr($previewText, 0, 20000)) ?></pre>
    </section>
<?php endif; ?>
