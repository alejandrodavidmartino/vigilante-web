<section class="card narrow">
    <h1>Crear cuenta</h1>
    <form method="post" action="/registro" class="stack">
        <?= csrf_field() ?>
        <label>Email
            <input type="email" name="email" value="<?= e($email) ?>" required autofocus autocomplete="username">
            <?php if (isset($errors['email'])): ?><span class="error"><?= e($errors['email']) ?></span><?php endif; ?>
        </label>
        <label>Contraseña <small class="muted">(mínimo 10 caracteres)</small>
            <input type="password" name="password" required minlength="10" autocomplete="new-password">
            <?php if (isset($errors['password'])): ?><span class="error"><?= e($errors['password']) ?></span><?php endif; ?>
        </label>
        <label>Repite la contraseña
            <input type="password" name="password_confirm" required minlength="10" autocomplete="new-password">
            <?php if (isset($errors['password_confirm'])): ?><span class="error"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
        </label>
        <button class="button">Crear cuenta</button>
    </form>
    <p class="muted">¿Ya tienes cuenta? <a href="/login">Entrar</a></p>
</section>
