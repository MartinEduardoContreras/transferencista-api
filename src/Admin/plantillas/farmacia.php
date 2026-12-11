<?php
/** @var callable $e */
/** @var string $csrf */
/** @var ?string $error */
/** @var array<string, string> $valores */
?>
<h1><?= $e($titulo) ?></h1>
<section>
    <?php if ($error !== null): ?>
        <div class="error"><?= $e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="/admin/farmacias">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="id" value="<?= $e($valores['id'] ?? '') ?>">
        <label for="name">Nombre</label>
        <input id="name" name="name" required maxlength="500" value="<?= $e($valores['name'] ?? '') ?>">
        <label for="chain">Cadena</label>
        <input id="chain" name="chain" required maxlength="500" value="<?= $e($valores['chain'] ?? '') ?>">
        <label for="zone">Zona</label>
        <input id="zone" name="zone" required maxlength="500" value="<?= $e($valores['zone'] ?? '') ?>">
        <label for="address">Dirección</label>
        <input id="address" name="address" maxlength="500" value="<?= $e($valores['address'] ?? '') ?>">
        <label for="manager">Responsable</label>
        <input id="manager" name="manager" maxlength="500" value="<?= $e($valores['manager'] ?? '') ?>">
        <label for="priority">Prioridad (0 a 1000)</label>
        <input id="priority" name="priority" inputmode="numeric" required value="<?= $e($valores['priority'] ?? '1') ?>">
        <button type="submit">Guardar</button>
        <a class="boton secundario" href="/admin/farmacias">Cancelar</a>
    </form>
</section>
