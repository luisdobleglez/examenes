<?php
// Crear (sin id) o editar (con ?id=) un examen
require_once 'inc/App.php';
require_once 'inc/editor.php';

$app = new App();

if (!$app->esta_logueado() || !$app->esAdmin()) {
    header('Location: index.php');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
$examen = $id ? $app->obtenerExamen($id) : null;

if ($id && !$examen) {
    $_SESSION['mensaje'] = 'El examen no existe.';
    header('Location: examenes.php');
    exit;
}

$editando = $examen !== null;
$urlForm = 'examen_form.php' . ($editando ? '?id=' . $id : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$app->csrfValido()) {
        [$ok, $texto, $nuevoId] = [false, 'La sesión del formulario ha caducado. Vuelve a intentarlo.', null];
    } elseif ($editando) {
        [$ok, $texto] = $app->actualizarExamen($id, $_POST);
        $nuevoId = $id;
    } else {
        [$ok, $texto, $nuevoId] = $app->crearExamen($_POST);
    }

    $_SESSION['mensaje'] = $texto;

    if ($ok) {
        $_SESSION['mensaje_ok'] = true;
        header('Location: examen.php?id=' . $nuevoId);
    } else {
        // Conservar lo escrito para no tener que repetirlo
        $_SESSION['datos_examen'] = $_POST;
        $_SESSION['datos_examen']['enunciado'] = Html::limpiar((string) ($_POST['enunciado'] ?? ''));
        $_SESSION['datos_examen']['chuleta'] = Html::limpiar((string) ($_POST['chuleta'] ?? ''));
        header('Location: ' . $urlForm);
    }
    exit;
}

$mensaje = $_SESSION['mensaje'] ?? '';
$datos = $_SESSION['datos_examen'] ?? ($examen ?? []);
unset($_SESSION['mensaje'], $_SESSION['datos_examen']);

$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$modulos = $app->obtenerModulos();
$gradoSel = $datos['grado'] ?? '';
$moduloSel = (int) ($datos['modulo_id'] ?? 0);
$estadoSel = $datos['estado'] ?? 'borrador';
$grupos = $app->obtenerGrupos();
$destinatarios = $datos['destinatarios'] ?? ((int) ($datos['solo_grupos'] ?? 0) === 1 ? 'grupos' : 'todos');
$gruposSel = isset($datos['grupos'])
    ? array_map('intval', (array) $datos['grupos'])
    : ($editando ? array_keys($app->obtenerGruposExamen($id)) : []);
$titulo = $editando ? 'Editar examen' : 'Nuevo examen';

$app->pintarCabecera($titulo, 'examenes');
?>

<main class="pg password-app">
    <section class="password-panel examen-panel">

        <p class="eyebrow">
            <a href="<?php echo $editando ? 'examen.php?id=' . $id : 'examenes.php' ?>">
                &larr; <?php echo $editando ? $e($examen['titulo']) : 'Ex&aacute;menes' ?>
            </a>
        </p>
        <h2><?php echo $titulo ?></h2>

        <?php if (!empty($mensaje)): ?>
            <p class="mensaje error"><?php echo $e($mensaje) ?></p>
        <?php endif; ?>

        <form action="<?php echo $e($urlForm) ?>" method="POST" class="password-form usuario-form">
            <?php echo $app->campoCsrf() ?>

            <label class="usuario-form__ancho">
                T&iacute;tulo *
                <input type="text" name="titulo" maxlength="200" value="<?php echo $e($datos['titulo'] ?? '') ?>" required>
            </label>

            <label>
                Grado *
                <select name="grado" required>
                    <option value="" disabled <?php echo $gradoSel === '' ? 'selected' : '' ?>>Elige un grado</option>
                    <?php foreach (App::GRADOS as $grado): ?>
                        <option value="<?php echo $e($grado) ?>" <?php echo $gradoSel === $grado ? 'selected' : '' ?>><?php echo $e($grado) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>
                Duraci&oacute;n (minutos)
                <input type="number" name="duracion_minutos" min="1" max="600" step="1" value="<?php echo $e($datos['duracion_minutos'] ?? '') ?>" placeholder="Sin l&iacute;mite">
            </label>

            <label class="<?php echo $editando ? '' : 'usuario-form__ancho' ?>">
                M&oacute;dulo formativo *
                <select name="modulo_id" required>
                    <option value="" disabled <?php echo $moduloSel === 0 ? 'selected' : '' ?>>Elige un m&oacute;dulo</option>
                    <?php foreach ($modulos as $modulo): ?>
                        <option value="<?php echo (int) $modulo['id'] ?>" <?php echo $moduloSel === (int) $modulo['id'] ? 'selected' : '' ?>><?php echo $e($modulo['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <?php if ($editando): ?>
                <label>
                    Estado
                    <select name="estado">
                        <?php foreach (App::ESTADOS_EXAMEN as $clave => $texto): ?>
                            <option value="<?php echo $clave ?>" <?php echo $estadoSel === $clave ? 'selected' : '' ?>><?php echo $texto ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>

            <fieldset class="usuario-form__ancho destinatarios" id="destinatarios">
                <legend>&iquest;Para qui&eacute;n es el examen?</legend>

                <label class="destinatarios__opcion">
                    <input type="radio" name="destinatarios" value="todos" <?php echo $destinatarios === 'todos' ? 'checked' : '' ?>>
                    <span>
                        <strong>Todos los estudiantes</strong>
                        <small>Cualquier estudiante podr&aacute; verlo cuando est&eacute; publicado.</small>
                    </span>
                </label>

                <label class="destinatarios__opcion">
                    <input type="radio" name="destinatarios" value="grupos" <?php echo $destinatarios === 'grupos' ? 'checked' : '' ?> <?php echo $grupos ? '' : 'disabled' ?>>
                    <span>
                        <strong>Solo algunos grupos</strong>
                        <small>
                            <?php if ($grupos): ?>
                                Solo lo ver&aacute;n los estudiantes de los grupos que marques.
                            <?php else: ?>
                                Todav&iacute;a no hay grupos: <a href="grupos.php">cr&eacute;alos aqu&iacute;</a>.
                            <?php endif; ?>
                        </small>
                    </span>
                </label>

                <?php if ($grupos): ?>
                    <div class="destinatarios__grupos">
                        <?php foreach ($grupos as $grupo): ?>
                            <?php $n = (int) $grupo['num_alumnos']; ?>
                            <label>
                                <input type="checkbox" name="grupos[]" value="<?php echo (int) $grupo['id'] ?>"
                                    <?php echo in_array((int) $grupo['id'], $gruposSel, true) ? 'checked' : '' ?>>
                                <span><?php echo $e($grupo['nombre']) ?></span>
                                <small><?php echo $n ?> estudiante<?php echo $n === 1 ? '' : 's' ?></small>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </fieldset>

            <div class="usuario-form__ancho">
                <?php pintarEditor('enunciado', $datos['enunciado'] ?? '', 'Enunciado'); ?>
            </div>

            <div class="usuario-form__ancho campo-chuleta" id="chuleta">
                <?php pintarEditor('chuleta', $datos['chuleta'] ?? '', 'Chuleta (opcional)', true, null, 300); ?>
                <p class="usuario-form__nota">
                    Ayuda que los estudiantes podr&aacute;n consultar <strong>mientras hacen el examen</strong>
                    (sintaxis, f&oacute;rmulas, ejemplos de c&oacute;digo&hellip;). Les aparecer&aacute; en una pesta&ntilde;a azul a la derecha.
                    D&eacute;jala vac&iacute;a si el examen no tiene chuleta.
                </p>
            </div>

            <?php if (!$editando): ?>
                <p class="usuario-form__ancho usuario-form__nota">
                    El examen se crea como <strong>borrador</strong>. Despu&eacute;s podr&aacute;s a&ntilde;adirle preguntas y publicarlo.
                </p>
            <?php elseif ((int) $examen['num_preguntas'] === 0): ?>
                <p class="usuario-form__ancho usuario-form__nota">
                    Para publicarlo necesita al menos una pregunta.
                </p>
            <?php endif; ?>

            <button type="submit" class="usuario-form__ancho">
                <?php echo $editando ? 'Guardar cambios' : 'Crear examen' ?>
            </button>

        </form>

    </section>
</main>

<?php
$app->pintarPie([...App::SCRIPTS_EDITOR, 'js/examen-form.js']);
