<?php
require_once 'inc/App.php';

$app = new App();

if (!$app->esta_logueado() || !$app->esAdmin()) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar') {
    [$ok, $texto] = $app->csrfValido()
        ? $app->eliminarExamen((int) ($_POST['id'] ?? 0))
        : [false, 'La sesión del formulario ha caducado. Vuelve a intentarlo.'];

    $_SESSION['mensaje'] = $texto;
    $_SESSION['mensaje_ok'] = $ok;
    header('Location: examenes.php');
    exit;
}

$mensaje = $_SESSION['mensaje'] ?? '';
$mensajeOk = $_SESSION['mensaje_ok'] ?? false;
unset($_SESSION['mensaje'], $_SESSION['mensaje_ok']);

$examenes = $app->obtenerExamenes();
$gruposPorExamen = $app->obtenerGruposPorExamen();
$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');

$app->pintarCabecera('Exámenes', 'examenes');
?>

<main class="pg examenes-app">

    <section class="examenes-cabecera">
        <div>
            <p class="eyebrow">Administraci&oacute;n</p>
            <h2>Ex&aacute;menes</h2>
        </div>
        <a href="examen_form.php" class="btn-enlace">+ Nuevo examen</a>
    </section>

    <?php if (!empty($mensaje)): ?>
        <p class="mensaje<?php echo $mensajeOk ? ' ok' : ' error' ?>"><?php echo $e($mensaje) ?></p>
    <?php endif; ?>

    <?php if (empty($examenes)): ?>
        <section class="examenes-vacio">
            <p>Todav&iacute;a no hay ex&aacute;menes creados.</p>
            <a href="examen_form.php" class="btn-enlace">Crear el primero</a>
        </section>
    <?php else: ?>
        <div class="tabla-examenes-wrap">
            <table class="tabla-examenes tabla-examenes--listado">
                <thead>
                    <tr>
                        <th scope="col">Examen</th>
                        <th scope="col">Preguntas</th>
                        <th scope="col">Para</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Creado</th>
                        <th scope="col"><span class="visualmente-oculto">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($examenes as $examen): ?>
                        <?php $id = (int) $examen['id']; ?>
                        <tr>
                            <td class="tabla-examenes__titulo" data-etiqueta="Examen">
                                <a href="examen.php?id=<?php echo $id ?>"><?php echo $e($examen['titulo']) ?></a>
                                <span class="tabla-examenes__sub"><?php echo $e($examen['grado']) ?> &middot; <?php echo $e($examen['modulo']) ?></span>
                            </td>
                            <td data-etiqueta="Preguntas">
                                <?php echo (int) $examen['num_preguntas'] ?>
                                <span class="tabla-examenes__sub"><?php echo $examen['duracion_minutos'] ? (int) $examen['duracion_minutos'] . ' min' : 'Sin l&iacute;mite' ?></span>
                            </td>
                            <td data-etiqueta="Para">
                                <?php $susGrupos = $gruposPorExamen[$id] ?? []; ?>
                                <?php if ((int) $examen['solo_grupos'] !== 1): ?>
                                    <span class="texto-muted">Todos</span>
                                <?php elseif ($susGrupos): ?>
                                    <ul class="chips">
                                        <?php foreach ($susGrupos as $grupoId => $grupoNombre): ?>
                                            <li><a href="usuarios.php?grupo=<?php echo $grupoId ?>"><?php echo $e($grupoNombre) ?></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span class="texto-peligro">Ning&uacute;n grupo</span>
                                <?php endif; ?>
                            </td>
                            <td data-etiqueta="Estado">
                                <span class="estado estado--<?php echo $e($examen['estado']) ?>">
                                    <?php echo $e(App::ESTADOS_EXAMEN[$examen['estado']] ?? $examen['estado']) ?>
                                </span>
                            </td>
                            <td data-etiqueta="Creado"><?php echo $e(date('d/m/Y', strtotime($examen['creado']))) ?></td>
                            <td class="tabla-examenes__acciones">
                                <div class="acciones acciones--tabla">
                                    <a href="examen.php?id=<?php echo $id ?>" class="btn-ico" title="Ver" aria-label="Ver «<?php echo $e($examen['titulo']) ?>»"><?php echo App::icono('ver') ?></a>
                                    <a href="examen_form.php?id=<?php echo $id ?>" class="btn-ico" title="Editar" aria-label="Editar «<?php echo $e($examen['titulo']) ?>»"><?php echo App::icono('editar') ?></a>
                                    <?php include 'inc/form-eliminar-examen.php'; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

</main>

<?php
$app->pintarPie();
