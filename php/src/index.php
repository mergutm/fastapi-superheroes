<?php
require __DIR__ . '/api.php';

$resultados = null;
$error      = null;
$campo      = null; // 'nombre' | 'superheroe'
$valor      = '';

if (isset($_GET['nombre']) || isset($_GET['superheroe'])) {
    $campo = isset($_GET['nombre']) ? 'nombre' : 'superheroe';
    $valor = trim((string) $_GET[$campo]);
    if ($valor === '') {
        $error = 'Escribe un texto para buscar.';
    } else {
        try {
            $resultados = api_get('/superheros/buscar?' . $campo . '=' . urlencode($valor));
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Buscador de Superhéroes</title>
    <link rel="stylesheet" href="assets/bootstrap/css/bootstrap.min.css">
</head>
<body class="bg-body-tertiary">
<div class="container py-4">

    <h1 class="mb-4">Buscador de Superhéroes</h1>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <form method="get" action="index.php" class="card card-body h-100">
                <label for="nombre" class="form-label fw-bold">Buscar por nombre</label>
                <div class="input-group">
                    <input type="text" class="form-control" id="nombre" name="nombre"
                           placeholder="Ej. Bruce Wayne"
                           value="<?= htmlspecialchars($campo === 'nombre' ? $valor : '', ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-primary">Enviar</button>
                </div>
                <div class="form-text">Coincidencias parciales del nombre real (full_name).</div>
            </form>
        </div>
        <div class="col-md-6">
            <form method="get" action="index.php" class="card card-body h-100">
                <label for="superheroe" class="form-label fw-bold">Buscar por nombre de superhéroe</label>
                <div class="input-group">
                    <input type="text" class="form-control" id="superheroe" name="superheroe"
                           placeholder="Ej. Batman"
                           value="<?= htmlspecialchars($campo === 'superheroe' ? $valor : '', ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-primary">Enviar</button>
                </div>
                <div class="form-text">Coincidencias parciales del alias (superhero_name).</div>
            </form>
        </div>
    </div>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if (is_array($resultados)): ?>
        <div class="card shadow-sm">
            <div class="card-header fw-bold">
                <?= count($resultados) ?> coincidencia(s)
                <?= $campo === 'nombre' ? 'por nombre' : 'por nombre de superhéroe' ?>:
                "<?= htmlspecialchars($valor, ENT_QUOTES, 'UTF-8') ?>"
            </div>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>id</th>
                            <th>superhero_name</th>
                            <th>publisher_name</th>
                            <th class="text-end">total_attributes</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($resultados as $r): ?>
                            <tr>
                                <td><?= (int) $r['id'] ?></td>
                                <td><?= htmlspecialchars((string) $r['superhero_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) $r['publisher_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-end"><?= (int) $r['total_attributes'] ?></td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-success" href="superhero.php?id=<?= (int) $r['id'] ?>">Ver</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

</div>
<script src="assets/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
