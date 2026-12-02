<?php
require __DIR__ . '/api.php';

function h(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

$error = null;

// Guardar superpoderes (POST del modal)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_poderes'])) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $powerIds = [];
    foreach ((array) ($_POST['poderes'] ?? []) as $pid) {
        $pid = (int) $pid;
        if ($pid > 0) {
            $powerIds[] = $pid;
        }
    }
    $powerIds = array_values(array_unique($powerIds));

    if ($id === false || $id === null) {
        $error = 'ID de superhéroe inválido.';
    } else {
        try {
            api_request('PUT', '/superheros/' . $id . '/poderes', ['power_ids' => $powerIds]);
            header('Location: superhero.php?id=' . $id . '&guardado=1');
            exit;
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}

// Eliminar un superpoder (botón x de la lista desplegada)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_poder'])) {
    $id      = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $powerId = filter_input(INPUT_POST, 'power_id', FILTER_VALIDATE_INT);

    if ($id === false || $id === null || $powerId === false || $powerId === null) {
        $error = 'Datos inválidos.';
    } else {
        try {
            api_request('DELETE', '/superheros/' . $id . '/poderes/' . $powerId);
            header('Location: superhero.php?id=' . $id . '&eliminado=1');
            exit;
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}

$guardado  = isset($_GET['guardado']);
$eliminado = isset($_GET['eliminado']);
$id   = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$hero = null;
$todosPoderes = [];

if ($id === false || $id === null) {
    $error = $error ?? 'ID de superhéroe inválido.';
} else {
    try {
        $hero        = api_get('/superheros/detalle/' . $id);
        $todosPoderes = api_get('/superpoderes');
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$poderesHeroe = $hero === null ? [] : array_column($hero['powers'], 'id');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $hero ? h($hero['superhero_name']) . ' — Superhéroe' : 'Superhéroe' ?></title>
    <link rel="stylesheet" href="assets/bootstrap/css/bootstrap.min.css">
</head>
<body class="bg-body-tertiary">
<div class="container py-4">

    <a href="index.php" class="btn btn-outline-secondary mb-4">&larr; Volver al buscador</a>

    <?php if ($guardado): ?>
        <div class="alert alert-success">Superpoderes actualizados correctamente.</div>
    <?php endif; ?>

    <?php if ($eliminado): ?>
        <div class="alert alert-success">Superpoder eliminado.</div>
    <?php endif; ?>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger"><?= h($error) ?></div>
    <?php else: ?>
        <div class="card shadow-sm mb-4">
            <div class="card-body">
                <h1 class="mb-0"><?= h($hero['superhero_name']) ?></h1>
                <p class="text-muted mb-0"><?= h($hero['full_name']) ?></p>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header fw-bold">Datos</div>
                    <div class="table-responsive">
                        <table class="table table-striped mb-0">
                            <tbody>
                                <tr><th class="w-50">id</th><td><?= (int) $hero['id'] ?></td></tr>
                                <tr><th>superhero_name</th><td><?= h($hero['superhero_name']) ?></td></tr>
                                <tr><th>full_name</th><td><?= h($hero['full_name']) ?></td></tr>
                                <tr><th>publisher_name</th><td><?= h($hero['publisher_name']) ?></td></tr>
                                <tr><th>gender</th><td><?= h($hero['gender']) ?></td></tr>
                                <tr><th>race</th><td><?= h($hero['race']) ?></td></tr>
                                <tr><th>alignment</th><td><?= h($hero['alignment']) ?></td></tr>
                                <tr><th>eye_colour</th><td><?= h($hero['eye_colour']) ?></td></tr>
                                <tr><th>hair_colour</th><td><?= h($hero['hair_colour']) ?></td></tr>
                                <tr><th>skin_colour</th><td><?= h($hero['skin_colour']) ?></td></tr>
                                <tr><th>height_cm</th><td><?= (int) $hero['height_cm'] ?> cm</td></tr>
                                <tr><th>weight_kg</th><td><?= (int) $hero['weight_kg'] ?> kg</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card mb-4">
                    <div class="card-header fw-bold">Atributos</div>
                    <div class="card-body">
                        <?php if ($hero['attributes'] === []): ?>
                            <p class="text-muted mb-0">Sin atributos registrados.</p>
                        <?php else: ?>
                            <?php foreach ($hero['attributes'] as $att): ?>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between">
                                        <span><?= h($att['attribute_name']) ?></span>
                                        <span class="fw-bold"><?= (int) $att['attribute_value'] ?></span>
                                    </div>
                                    <div class="progress" role="progressbar"
                                         aria-label="<?= h($att['attribute_name']) ?>"
                                         aria-valuenow="<?= min(100, (int) $att['attribute_value']) ?>" aria-valuemin="0" aria-valuemax="100">
                                        <div class="progress-bar" style="width: <?= min(100, (int) $att['attribute_value']) ?>%"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span class="fw-bold">Superpoderes</span>
                        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modalPoderes">
                            Editar superpoderes
                        </button>
                    </div>
                    <div class="card-body">
                        <?php if ($hero['powers'] === []): ?>
                            <p class="text-muted mb-0">Sin superpoderes registrados.</p>
                        <?php else: ?>
                            <?php foreach ($hero['powers'] as $p): ?>
                                <form method="post" action="superhero.php" class="d-inline me-1 mb-1">
                                    <input type="hidden" name="id" value="<?= (int) $hero['id'] ?>">
                                    <input type="hidden" name="eliminar_poder" value="1">
                                    <input type="hidden" name="power_id" value="<?= (int) $p['id'] ?>">
                                    <span class="badge text-bg-primary d-inline-flex align-items-center gap-1">
                                        <?= h($p['power_name']) ?>
                                        <button type="submit" class="btn-close btn-close-white" style="font-size: .55rem"
                                                aria-label="Quitar <?= h($p['power_name']) ?>" title="Quitar <?= h($p['power_name']) ?>"></button>
                                    </span>
                                </form>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal: lista de todos los superpoderes, marcados los del superhéroe -->
        <div class="modal fade" id="modalPoderes" tabindex="-1" aria-labelledby="modalPoderesLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-scrollable">
                <form method="post" action="superhero.php" class="modal-content">
                    <input type="hidden" name="id" value="<?= (int) $hero['id'] ?>">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalPoderesLabel">Superpoderes de <?= h($hero['superhero_name']) ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <?php foreach ($todosPoderes as $p): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="poderes[]"
                                       id="poder<?= (int) $p['id'] ?>" value="<?= (int) $p['id'] ?>"
                                       <?= in_array((int) $p['id'], $poderesHeroe, true) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="poder<?= (int) $p['id'] ?>"><?= h($p['power_name']) ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" name="guardar_poderes" value="1" class="btn btn-primary">Guardar cambios</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

</div>
<script src="assets/bootstrap/js/bootstrap.bundle.min.js"></script>
</body>
</html>
