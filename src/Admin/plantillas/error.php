<?php
/** @var callable $e */
/** @var string $mensaje */
?>
<h1><?= $e($titulo) ?></h1>
<section>
    <div class="error"><?= $e($mensaje) ?></div>
    <a class="boton" href="/admin">Volver al inicio</a>
</section>
