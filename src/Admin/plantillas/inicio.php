<?php
/** @var callable $e */
/** @var int $farmacias */
/** @var int $usuarios_activos */
?>
<h1>Inicio</h1>
<section>
    <p>Farmacias registradas: <strong><?= $e($farmacias) ?></strong></p>
    <p>Usuarios activos: <strong><?= $e($usuarios_activos) ?></strong></p>
    <p><a class="boton" href="/admin/usuarios">Gestionar usuarios</a>
       <a class="boton secundario" href="/admin/farmacias">Gestionar farmacias</a></p>
</section>
