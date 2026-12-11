<?php
/** @var callable $e */
/** @var \App\Models\Pharmacy[] $farmacias */
?>
<h1>Farmacias</h1>
<section>
    <p><a class="boton" href="/admin/farmacias/nueva">Nueva farmacia</a></p>
    <table>
        <thead>
            <tr><th>Nombre</th><th>Cadena</th><th>Zona</th><th>Prioridad</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($farmacias as $f): ?>
            <tr>
                <td><?= $e($f->name) ?></td>
                <td><?= $e($f->chain) ?></td>
                <td><?= $e($f->zone) ?></td>
                <td><?= $e($f->priority) ?></td>
                <td><a href="/admin/farmacias/<?= $e($f->id) ?>">Editar</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
