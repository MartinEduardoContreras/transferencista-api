<?php
/** @var callable $e */
/** @var string $titulo */
/** @var string $contenido */
/** @var string $csrf */
/** @var ?\App\Models\Usuario $admin */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= $e($titulo) ?> · Administración transferencista</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 0; background: #f4f5f7; color: #1d2330; }
        header { background: #1d2330; color: #fff; padding: 12px 20px; display: flex; align-items: center; gap: 20px; flex-wrap: wrap; }
        header strong { margin-right: auto; }
        header a { color: #cfe3ff; text-decoration: none; }
        header form { margin: 0; }
        header button { background: transparent; border: 1px solid #cfe3ff; color: #cfe3ff; border-radius: 4px; padding: 4px 10px; cursor: pointer; }
        main { max-width: 960px; margin: 24px auto; padding: 0 16px; }
        h1 { font-size: 1.5rem; margin: 0 0 16px; }
        section { background: #fff; border-radius: 8px; padding: 16px; margin-bottom: 16px; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 8px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        label { display: block; margin: 10px 0 4px; font-weight: 600; }
        input, select { width: 100%; box-sizing: border-box; padding: 8px; border: 1px solid #c4c9d2; border-radius: 4px; font: inherit; }
        button, .boton { background: #1d4ed8; color: #fff; border: 0; border-radius: 4px; padding: 8px 14px; font: inherit; cursor: pointer; text-decoration: none; display: inline-block; margin-top: 12px; }
        .secundario { background: #6b7280; }
        .error { background: #fde8e8; color: #9b1c1c; padding: 10px; border-radius: 4px; margin-bottom: 12px; }
        .aviso { background: #e7f7ed; color: #0f5132; padding: 10px; border-radius: 4px; margin-bottom: 12px; }
        code { background: #f1f3f6; padding: 2px 6px; border-radius: 4px; font-size: 1.05em; }
        .acciones form { display: inline; }
    </style>
</head>
<body>
<header>
    <strong>Transferencista · Administración</strong>
    <?php if ($admin !== null): ?>
        <a href="/admin">Inicio</a>
        <a href="/admin/usuarios">Usuarios</a>
        <a href="/admin/farmacias">Farmacias</a>
        <form method="post" action="/admin/salir">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
            <button type="submit">Salir</button>
        </form>
    <?php endif; ?>
</header>
<main>
    <?= $contenido ?>
</main>
</body>
</html>
