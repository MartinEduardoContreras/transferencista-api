<?php
/** @var callable $e */
/** @var string $csrf */
/** @var \App\Models\Usuario[] $usuarios */
/** @var string[] $roles */
/** @var ?array{correo: string, contrasena: string} $generada */
/** @var ?string $error */
/** @var array<string, string> $valores */
/** @var \App\Models\Usuario $admin */
?>
<h1>Usuarios</h1>

<?php if ($generada !== null): ?>
    <section>
        <div class="aviso">
            Usuario creado: <strong><?= $e($generada['correo']) ?></strong>.<br>
            Contraseña temporal (cópiala ahora, no se vuelve a mostrar): <code><?= $e($generada['contrasena']) ?></code>
        </div>
    </section>
<?php endif; ?>

<section>
    <table>
        <thead>
            <tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Zona</th><th>Estado</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($usuarios as $u): ?>
            <tr>
                <td><?= $e($u->nombre) ?></td>
                <td><?= $e($u->email) ?></td>
                <td><?= $e($u->rol) ?></td>
                <td><?= $e($u->zona ?? '—') ?></td>
                <td><?= $u->activo ? 'Activo' : 'Desactivado' ?></td>
                <td class="acciones">
                    <?php if ($u->id !== $admin->id): ?>
                        <form method="post" action="/admin/usuarios/<?= $e($u->id) ?>/activo">
                            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
                            <input type="hidden" name="activo" value="<?= $u->activo ? '0' : '1' ?>">
                            <button class="secundario" type="submit"><?= $u->activo ? 'Desactivar' : 'Activar' ?></button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<section>
    <h2>Nuevo usuario</h2>
    <?php if ($error !== null): ?>
        <div class="error"><?= $e($error) ?></div>
    <?php endif; ?>
    <form method="post" action="/admin/usuarios">
        <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
        <label for="nombre">Nombre</label>
        <input id="nombre" name="nombre" required maxlength="120" value="<?= $e($valores['nombre'] ?? '') ?>">
        <label for="email">Correo</label>
        <input id="email" name="email" type="email" required value="<?= $e($valores['email'] ?? '') ?>">
        <label for="rol">Rol</label>
        <select id="rol" name="rol" required>
            <?php foreach ($roles as $rol): ?>
                <option value="<?= $e($rol) ?>" <?= ($valores['rol'] ?? '') === $rol ? 'selected' : '' ?>><?= $e($rol) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="zona">Zona (obligatoria salvo administrador)</label>
        <input id="zona" name="zona" maxlength="60" value="<?= $e($valores['zona'] ?? '') ?>">
        <button type="submit">Crear usuario</button>
    </form>
</section>
