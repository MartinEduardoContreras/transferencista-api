<?php
/** @var callable $e */
/** @var ?string $error */
?>
<section style="max-width:380px;margin:40px auto;">
    <h1>Entrar</h1>
    <?php if ($error !== null): ?>
        <div class="error"><?= $e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="/admin/login">
        <label for="email">Correo</label>
        <input id="email" name="email" type="email" required autocomplete="username">
        <label for="password">Contraseña</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <button type="submit">Entrar</button>
    </form>
</section>
