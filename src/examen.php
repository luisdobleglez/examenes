<?php
// Ficha de un examen
require_once 'inc/App.php';

$app = new App();

if (!$app->esta_logueado() || !$app->esAdmin()) {
    header('Location: index.php');
    exit;
}

$examen = $app->obtenerExamen((int) ($_GET['id'] ?? 0));

if (!$examen) {
    $_SESSION['mensaje'] = 'El examen no existe.';
    header('Location: examenes.php');
    exit;
}

$id = (int) $examen['id'];

// Acciones sobre las preguntas y las entregas
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $preguntaId = (int) ($_POST['pregunta_id'] ?? 0);
    $pregunta = $app->obtenerPregunta($preguntaId);
    $ancla = '#preguntas';

    if (!$app->csrfValido()) {
        [$ok, $texto] = [false, 'La sesión del formulario ha caducado. Vuelve a intentarlo.'];
    } elseif ($accion === 'reabrir') {
        [$ok, $texto] = $app->reabrirIntento((int) ($_POST['intento_id'] ?? 0), $id);
        $ancla = '#entregas';
    } elseif (!$pregunta || (int) $pregunta['examen_id'] !== $id) {
        [$ok, $texto] = [false, 'La pregunta no existe.'];
    } elseif (($_POST['accion'] ?? '') === 'eliminar_pregunta') {
        [$ok, $texto] = $app->eliminarPregunta($preguntaId);
    } elseif (in_array($_POST['accion'] ?? '', ['subir', 'bajar'], true)) {
        [$ok, $texto] = $app->moverPregunta($preguntaId, $_POST['accion']);
    } else {
        [$ok, $texto] = [false, 'Acción no reconocida.'];
    }

    if ($texto !== '') {
        $_SESSION['mensaje'] = $texto;
        $_SESSION['mensaje_ok'] = $ok;
    }
    header('Location: examen.php?id=' . $id . $ancla);
    exit;
}

$mensaje = $_SESSION['mensaje'] ?? '';
$mensajeOk = $_SESSION['mensaje_ok'] ?? false;
unset($_SESSION['mensaje'], $_SESSION['mensaje_ok']);

$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$preguntas = $app->obtenerPreguntas($id);
$editables = $app->preguntasEditables($examen);
$intentos = $app->obtenerIntentosExamen($id);
$soloGrupos = (int) $examen['solo_grupos'] === 1;
$gruposExamen = $app->obtenerGruposExamen($id);
$destinatarios = $app->obtenerDestinatariosExamen($id);
$conIntento = array_map('intval', array_column($intentos, 'usuario_id'));
$sinEmpezar = array_values(array_filter($destinatarios, fn($d) => !in_array((int) $d['id'], $conIntento, true)));
$puntuacionTotal = $app->puntuacionTotal($preguntas);
$numero = fn($n) => rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');

$app->pintarCabecera($examen['titulo'], 'examenes', App::ESTILOS_CODIGO);
?>

<main class="pg examenes-app">

    <section class="examenes-cabecera">
        <div>
            <p class="eyebrow"><a href="examenes.php">&larr; Ex&aacute;menes</a></p>
            <h2><?php echo $e($examen['titulo']) ?></h2>
        </div>
        <div class="acciones acciones--iconos-grandes">
            <a href="examen_form.php?id=<?php echo $id ?>" class="btn-ico" title="Editar" aria-label="Editar el examen"><?php echo App::icono('editar') ?></a>
            <?php include 'inc/form-eliminar-examen.php'; ?>
        </div>
    </section>

    <?php if (!empty($mensaje)): ?>
        <p class="mensaje<?php echo $mensajeOk ? ' ok' : ' error' ?>"><?php echo $e($mensaje) ?></p>
    <?php endif; ?>

    <?php if ($soloGrupos && !$destinatarios): ?>
        <p class="mensaje aviso">
            <?php echo $gruposExamen ? 'Los grupos asignados no tienen estudiantes' : 'Este examen no tiene ningún grupo asignado' ?>:
            <?php echo $intentos ? 'nadie m&aacute;s puede empezarlo (quien ya lo empez&oacute; conserva el acceso).' : 'ning&uacute;n estudiante puede verlo.' ?> <a href="examen_form.php?id=<?php echo $id ?>#destinatarios">Cambiar destinatarios</a>
        </p>
    <?php endif; ?>

    <dl class="examen-datos">
        <div>
            <dt>Estado</dt>
            <dd><span class="estado estado--<?php echo $e($examen['estado']) ?>"><?php echo $e(App::ESTADOS_EXAMEN[$examen['estado']] ?? $examen['estado']) ?></span></dd>
        </div>
        <div>
            <dt>Grado</dt>
            <dd><?php echo $e($examen['grado']) ?></dd>
        </div>
        <div class="examen-datos__ancho">
            <dt>M&oacute;dulo</dt>
            <dd><?php echo $e($examen['modulo']) ?></dd>
        </div>
        <div class="examen-datos__ancho">
            <dt>Para</dt>
            <dd>
                <?php if (!$soloGrupos): ?>
                    Todos los estudiantes
                <?php elseif ($gruposExamen): ?>
                    <ul class="chips">
                        <?php foreach ($gruposExamen as $grupoId => $grupoNombre): ?>
                            <li><a href="usuarios.php?grupo=<?php echo $grupoId ?>"><?php echo $e($grupoNombre) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <span class="texto-peligro">Ning&uacute;n grupo</span>
                <?php endif; ?>
                <span class="examen-datos__sub"><?php echo count($destinatarios) ?> estudiante<?php echo count($destinatarios) === 1 ? '' : 's' ?></span>
            </dd>
        </div>
        <div>
            <dt>Duraci&oacute;n</dt>
            <dd><?php echo $examen['duracion_minutos'] ? (int) $examen['duracion_minutos'] . ' min' : 'Sin l&iacute;mite' ?></dd>
        </div>
        <div>
            <dt>Preguntas</dt>
            <dd><?php echo (int) $examen['num_preguntas'] ?></dd>
        </div>
        <div>
            <dt>Realizado por</dt>
            <dd><?php echo (int) $examen['num_intentos'] ?> estudiante<?php echo (int) $examen['num_intentos'] === 1 ? '' : 's' ?></dd>
        </div>
        <div>
            <dt>Creado</dt>
            <dd>
                <?php echo $e(date('d/m/Y H:i', strtotime($examen['creado']))) ?>
                <?php if (trim($examen['creador'] ?? '') !== ''): ?>
                    <span class="examen-datos__sub">por <?php echo $e($examen['creador']) ?></span>
                <?php endif; ?>
            </dd>
        </div>
        <?php if (!empty($examen['actualizado'])): ?>
            <div>
                <dt>Modificado</dt>
                <dd><?php echo $e(date('d/m/Y H:i', strtotime($examen['actualizado']))) ?></dd>
            </div>
        <?php endif; ?>
    </dl>

    <section class="examen-enunciado">
        <h3 class="eyebrow">Enunciado</h3>
        <?php if (!empty($examen['enunciado'])): ?>
            <div class="contenido-rico">
                <?php // Ya saneado al guardar; se vuelve a sanear por si se editó la BD a mano
                echo Html::limpiar($examen['enunciado']); ?>
            </div>
        <?php else: ?>
            <p class="texto-muted">Este examen no tiene enunciado.</p>
        <?php endif; ?>
    </section>

    <section class="examen-enunciado examen-chuleta">
        <div class="examen-chuleta__cabecera">
            <h3 class="eyebrow">Chuleta</h3>
            <?php if (!empty($examen['chuleta'])): ?>
                <a href="examen_form.php?id=<?php echo $id ?>#chuleta" class="btn-ico" title="Editar chuleta" aria-label="Editar chuleta"><?php echo App::icono('editar') ?></a>
            <?php endif; ?>
        </div>
        <?php if (!empty($examen['chuleta'])): ?>
            <p class="texto-muted examen-chuleta__nota">Los estudiantes la ven en una pesta&ntilde;a lateral mientras hacen el examen.</p>
            <div class="contenido-rico"><?php echo Html::limpiar($examen['chuleta']) ?></div>
        <?php else: ?>
            <p class="texto-muted">
                Este examen no tiene chuleta.
                <a href="examen_form.php?id=<?php echo $id ?>#chuleta">A&ntilde;adir una</a>
            </p>
        <?php endif; ?>
    </section>

    <section class="preguntas" id="preguntas">
        <div class="preguntas-cabecera">
            <div>
                <h3>Preguntas</h3>
                <p class="texto-muted">
                    <?php echo count($preguntas) ?> pregunta<?php echo count($preguntas) === 1 ? '' : 's' ?>
                    &middot; <?php echo $numero($puntuacionTotal) ?> puntos en total
                </p>
            </div>
            <?php if ($editables): ?>
                <a href="pregunta_form.php?examen_id=<?php echo $id ?>" class="btn-enlace">+ A&ntilde;adir pregunta</a>
            <?php endif; ?>
        </div>

        <?php if (!$editables): ?>
            <p class="mensaje aviso">
                Hay estudiantes que ya han empezado este examen: las preguntas no se pueden a&ntilde;adir, modificar ni eliminar.
            </p>
        <?php endif; ?>

        <?php if (!$preguntas): ?>
            <div class="examenes-vacio">
                <p>Este examen todav&iacute;a no tiene preguntas.</p>
            </div>
        <?php endif; ?>

        <ol class="lista-preguntas">
            <?php foreach ($preguntas as $i => $pregunta): ?>
                <?php $pid = (int) $pregunta['id']; ?>
                <li class="pregunta-tarjeta">
                    <div class="pregunta-tarjeta__cabecera">
                        <span class="pregunta-numero"><?php echo $i + 1 ?></span>
                        <span class="tipo tipo--<?php echo $e($pregunta['tipo']) ?>"><?php echo $e(App::TIPOS_PREGUNTA[$pregunta['tipo']]) ?></span>
                        <span class="pregunta-puntos"><?php echo $numero($pregunta['puntuacion']) ?> pt<?php echo (float) $pregunta['puntuacion'] == 1 ? '' : 's' ?></span>

                        <div class="acciones acciones--tabla">
                            <?php foreach (['subir' => ['&uarr;', 'Subir', $i === 0], 'bajar' => ['&darr;', 'Bajar', $i === count($preguntas) - 1]] as $accion => [$icono, $texto, $desactivado]): ?>
                                <form action="examen.php?id=<?php echo $id ?>" method="POST">
                                    <?php echo $app->campoCsrf() ?>
                                    <input type="hidden" name="accion" value="<?php echo $accion ?>">
                                    <input type="hidden" name="pregunta_id" value="<?php echo $pid ?>">
                                    <button type="submit" class="btn-icono" title="<?php echo $texto ?>" aria-label="<?php echo $texto ?> pregunta <?php echo $i + 1 ?>" <?php echo $desactivado ? 'disabled' : '' ?>><?php echo $icono ?></button>
                                </form>
                            <?php endforeach; ?>
                            <?php if ($editables): ?>
                                <a href="pregunta_form.php?id=<?php echo $pid ?>" class="btn-ico" title="Editar" aria-label="Editar pregunta <?php echo $i + 1 ?>"><?php echo App::icono('editar') ?></a>
                                <form action="examen.php?id=<?php echo $id ?>" method="POST" data-confirmar-titulo="Eliminar pregunta" data-confirmar-boton="Eliminar" data-confirmar-peligro data-confirmar="Se eliminará la pregunta <?php echo $i + 1 ?>. ¿Continuar?">
                                    <?php echo $app->campoCsrf() ?>
                                    <input type="hidden" name="accion" value="eliminar_pregunta">
                                    <input type="hidden" name="pregunta_id" value="<?php echo $pid ?>">
                                    <button type="submit" class="btn-ico btn-ico--peligro" title="Eliminar" aria-label="Eliminar pregunta <?php echo $i + 1 ?>"><?php echo App::icono('eliminar') ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="contenido-rico"><?php echo Html::limpiar($pregunta['enunciado']) ?></div>

                    <?php if ($pregunta['tipo'] === 'test'): ?>
                        <ul class="opciones-solucion">
                            <?php foreach ($pregunta['opciones'] as $opcion): ?>
                                <li class="<?php echo (int) $opcion['es_correcta'] === 1 ? 'correcta' : '' ?>">
                                    <?php echo $e($opcion['texto']) ?>
                                    <?php if ((int) $opcion['es_correcta'] === 1): ?><span class="visualmente-oculto">(correcta)</span><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php elseif ($pregunta['tipo'] === 'corta'): ?>
                        <p class="solucion"><strong>Respuestas v&aacute;lidas:</strong>
                            <?php echo implode(' &middot; ', array_map($e, preg_split('/\R/u', (string) $pregunta['respuesta_esperada']))) ?>
                        </p>
                    <?php else: ?>
                        <p class="solucion">
                            <?php echo (int) $pregunta['permite_codigo'] === 1
                                ? 'Admite bloques de código (' . $e(Html::LENGUAJES[$pregunta['lenguaje_codigo']] ?? $pregunta['lenguaje_codigo']) . ' por defecto).'
                                : 'Solo texto, sin bloques de código.' ?>
                        </p>
                        <?php if (!empty($pregunta['respuesta_esperada'])): ?>
                            <details class="guia">
                                <summary>Gu&iacute;a de correcci&oacute;n</summary>
                                <div class="contenido-rico"><?php echo Html::limpiar($pregunta['respuesta_esperada']) ?></div>
                            </details>
                        <?php endif; ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section class="preguntas entregas" id="entregas">
        <div class="preguntas-cabecera">
            <div>
                <h3>Entregas</h3>
                <?php $entregados = count(array_filter($intentos, fn($i) => $i['entregado'] !== null)); ?>
                <p class="texto-muted">
                    <?php echo count($intentos) ?> empezado<?php echo count($intentos) === 1 ? '' : 's' ?>
                    &middot; <?php echo $entregados ?> entregado<?php echo $entregados === 1 ? '' : 's' ?>
                    &middot; <?php echo count($sinEmpezar) ?> sin empezar
                    (de <?php echo count($destinatarios) ?> estudiante<?php echo count($destinatarios) === 1 ? '' : 's' ?> asignado<?php echo count($destinatarios) === 1 ? '' : 's' ?>)
                </p>
            </div>
        </div>

        <?php if (!$intentos): ?>
            <div class="examenes-vacio">
                <p>Todav&iacute;a no ha empezado nadie este examen.</p>
            </div>
        <?php else: ?>
            <div class="tabla-examenes-wrap">
                <table class="tabla-examenes">
                    <thead>
                        <tr>
                            <th scope="col">Estudiante</th>
                            <th scope="col">Empezado</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="num">Nota</th>
                            <th scope="col">Actividad</th>
                            <th scope="col"><span class="visualmente-oculto">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($intentos as $intento): ?>
                            <?php
                            $alumno = trim($intento['apellidos'] . ', ' . $intento['nombre'], ', ');
                            $entregado = $intento['entregado'] !== null;
                            ?>
                            <tr>
                                <td class="tabla-examenes__titulo">
                                    <div class="celda-usuario">
                                        <?php echo App::avatar((int) $intento['usuario_id'], $intento['imagen_perfil'], trim($intento['nombre'] . ' ' . $intento['apellidos']), 'avatar--fila') ?>
                                        <div>
                                            <?php echo $e($alumno) ?>
                                            <span class="examen-datos__sub"><?php echo $e($intento['email']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo $e(date('d/m/Y H:i', strtotime($intento['iniciado']))) ?></td>
                                <td>
                                    <?php if ($entregado): ?>
                                        <span class="estado estado--publicado">Entregado</span>
                                        <span class="examen-datos__sub"><?php echo $e(date('d/m/Y H:i', strtotime($intento['entregado']))) ?></span>
                                    <?php else: ?>
                                        <span class="estado estado--curso"><?php echo $intento['reabierto'] !== null ? 'Reabierto' : 'En curso' ?></span>
                                        <?php if ($intento['reabierto'] !== null): ?>
                                            <span class="examen-datos__sub">desde <?php echo $e(date('d/m/Y H:i', strtotime($intento['reabierto']))) ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="num">
                                    <?php if (!$entregado): ?>
                                        &mdash;
                                    <?php elseif ($intento['nota'] === null): ?>
                                        <span class="texto-muted">Pendiente</span>
                                    <?php else: ?>
                                        <?php echo $numero($intento['nota']) ?> / <?php echo $numero($puntuacionTotal) ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $incidencias = (int) $intento['incidencias'];
                                    $fuera = (int) $intento['segundos_fuera'];
                                    ?>
                                    <a href="actividad.php?intento=<?php echo (int) $intento['id'] ?>"
                                        class="actividad-resumen<?php echo $incidencias > 0 ? ' actividad-resumen--alerta' : '' ?>"
                                        title="Ver la actividad del navegador de <?php echo $e($alumno) ?>">
                                        <?php if ($incidencias === 0): ?>
                                            Sin incidencias
                                        <?php else: ?>
                                            <?php echo $incidencias ?> incidencia<?php echo $incidencias === 1 ? '' : 's' ?>
                                        <?php endif; ?>
                                    </a>
                                    <?php if ($fuera > 0): ?>
                                        <span class="examen-datos__sub"><?php echo $e(App::duracion($fuera)) ?> fuera</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="acciones acciones--tabla">
                                        <a href="realizar_pdf.php?id=<?php echo $id ?>&amp;usuario_id=<?php echo (int) $intento['usuario_id'] ?>">PDF</a>
                                        <?php if ($entregado): ?>
                                            <form action="examen.php?id=<?php echo $id ?>" method="POST"
                                                data-confirmar-titulo="Reabrir examen" data-confirmar-boton="Reabrir" data-confirmar="Se reabrirá el examen de <?php echo $e($alumno) ?>: podrá cambiar sus respuestas y tendrá que volver a entregarlo. Su nota actual se borrará hasta la nueva entrega. ¿Continuar?">
                                                <?php echo $app->campoCsrf() ?>
                                                <input type="hidden" name="accion" value="reabrir">
                                                <input type="hidden" name="intento_id" value="<?php echo (int) $intento['id'] ?>">
                                                <button type="submit" class="btn-secundario">Reabrir</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($sinEmpezar): ?>
            <details class="sin-empezar">
                <summary>
                    Sin empezar <span class="texto-muted">(<?php echo count($sinEmpezar) ?>)</span>
                </summary>
                <ul>
                    <?php foreach ($sinEmpezar as $estudiante): ?>
                        <li>
                            <?php echo $e(trim($estudiante['apellidos'] . ', ' . $estudiante['nombre'], ', ')) ?>
                            <?php if (!empty($estudiante['email'])): ?>
                                <span class="texto-muted"><?php echo $e($estudiante['email']) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
    </section>

</main>

<?php
$app->pintarPie(App::SCRIPTS_CODIGO);
