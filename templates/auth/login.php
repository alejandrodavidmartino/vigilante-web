<section class="card narrow">
    <h1>Entrar</h1>
    <?php if (!empty($error)): ?><p class="flash flash-error"><?= e($error) ?></p><?php endif; ?>
    <form method="post" action="/login" class="stack">
        <?= csrf_field() ?>
        <label>Email <input type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username"></label>
        <label>Contraseña <input type="password" name="password" required autocomplete="current-password"></label>
        <button class="button">Entrar</button>
    </form>
    <p class="muted">¿No tienes cuenta? <a href="/registro">Crear una</a></p>
</section>
