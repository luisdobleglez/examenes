<?php
// Crear (?examen_id=) o editar (?id=) una pregunta
require_once 'inc/App.php';
require_once 'inc/editor.php';

$app = new App();

if (!$app->esta_logueado() || !$app->esAdmin()) {
    header('Location: index.php');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
$pregunta = $id ? $app->obtenerPregunta($id) : null;
$examenId = $pregunta ? (int) $pregunta['examen_id'] : (int) ($_GET['examen_id'] ?? 0);
$examen = $app->obtenerExamen($examenId);

if (!$examen || ($id && !$pregunta)) {
    $_SESSION['mensaje'] = $examen ? 'La pregunta no existe.' : 'El examen no existe.';
    header('Location: ' . ($examen ? 'examen.php?id=' . $examenId : 'examenes.php'));
    exit;
}

if (!$app->preguntasEditables($examen)) {
    $_SESSION['mensaje'] = 'No se pueden modificar las preguntas: hay estudiantes que ya han empezado el examen.';
    header('Location: examen.php?id=' . $examenId);
    exit;
}

$editando = $pregunta !== null;
$urlForm = 'pregunta_form.php?' . ($editando ? 'id=' . $id : 'examen_id=' . $examenId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$ok, $texto] = $app->csrfValido()
        ? $app->guardarPregunta($examenId, $editando ? $id : null, $_POST)
        : [false, 'La sesión del formulario ha caducado. Vuelve a intentarlo.'];

    $_SESSION['mensaje'] = $texto;

    if ($ok) {
        $_SESSION['mensaje_ok'] = true;
        header('Location: examen.php?id=' . $examenId . '#preguntas');
    } else {
        $_SESSION['datos_pregunta'] = $_POST;
        $_SESSION['datos_pregunta']['enunciado'] = Html::limpiar((string) ($_POST['enunciado'] ?? ''));
        $_SESSION['datos_pregunta']['guia'] = Html::limpiar((string) ($_POST['guia'] ?? ''));
        header('Location: ' . $urlForm);
    }
    exit;
}

$mensaje = $_SESSION['mensaje'] ?? '';
$datos = $_SESSION['datos_pregunta'] ?? null;
unset($_SESSION['mensaje'], $_SESSION['datos_pregunta']);

// Valores del formulario: lo reenviado tras un error, la pregunta guardada o los valores por defecto
if ($datos === null) {
    $datos = [
        'tipo' => $pregunta['tipo'] ?? 'test',
        'enunciado' => $pregunta['enunciado'] ?? '',
        'puntuacion' => isset($pregunta['puntuacion']) ? rtrim(rtrim($pregunta['puntuacion'], '0'), '.') : '1',
        'opciones' => [],
        'correcta' => '',
        'respuestas_validas' => ($pregunta['tipo'] ?? '') === 'corta' ? $pregunta['respuesta_esperada'] : '',
        'guia' => ($pregunta['tipo'] ?? '') === 'desarrollo' ? (string) $pregunta['respuesta_esperada'] : '',
        'permite_codigo' => (int) ($pregunta['permite_codigo'] ?? 0),
        'lenguaje_codigo' => $pregunta['lenguaje_codigo'] ?? 'html',
    ];
    foreach ($pregunta['opciones'] ?? [] as $i => $opcion) {
        $datos['opciones'][$i] = $opcion['texto'];
        if ((int) $opcion['es_correcta'] === 1) {
            $datos['correcta'] = (string) $i;
        }
    }
}

$opciones = array_values((array) ($datos['opciones'] ?? []));
$correcta = (string) ($datos['correcta'] ?? '');
while (count($opciones) < 4) {
    $opciones[] = '';
}

$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$tipoSel = $datos['tipo'] ?? 'test';
$titulo = $editando ? 'Editar pregunta ' . (int) $pregunta['orden'] : 'Nueva pregunta';

$app->pintarCabecera($titulo, 'examenes');
?>

<main class="pg password-app">
    <section class="password-panel examen-panel">

        <p class="eyebrow"><a href="examen.php?id=<?php echo $examenId ?>#preguntas">&larr; <?php echo $e($examen['titulo']) ?></a></p>
        <h2><?php echo $e($titulo) ?></h2>

        <?php if (!empty($mensaje)): ?>
            <p class="mensaje error"><?php echo $e($mensaje) ?></p>
        <?php endif; ?>

        <form action="<?php echo $e($urlForm) ?>" method="POST" class="password-form usuario-form" id="form-pregunta">
            <?php echo $app->campoCsrf() ?>

            <fieldset class="usuario-form__ancho tipos-pregunta">
                <legend>Tipo de pregunta</legend>
                <?php foreach (App::TIPOS_PREGUNTA as $clave => $texto): ?>
                    <label class="tipo-pregunta">
                        <input type="radio" name="tipo" value="<?php echo $clave ?>" <?php echo $tipoSel === $clave ? 'checked' : '' ?>>
                        <span><?php echo $texto ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>

            <div class="usuario-form__ancho">
                <?php pintarEditor('enunciado', (string) ($datos['enunciado'] ?? ''), 'Enunciado de la pregunta *', true, null, 260); ?>
            </div>

            <label>
                Puntuaci&oacute;n *
                <input type="text" inputmode="decimal" name="puntuacion" value="<?php echo $e($datos['puntuacion'] ?? '1') ?>" required>
            </label>

            <!-- Tipo test -->
            <fieldset class="usuario-form__ancho bloque-tipo" data-tipo="test">
                <legend>Opciones <span class="leyenda-nota">marca la correcta</span></legend>
                <ol class="lista-opciones" id="lista-opciones">
                    <?php foreach ($opciones as $i => $texto): ?>
                        <li class="opcion-editable">
                            <input type="radio" name="correcta" value="<?php echo $i ?>" <?php echo $correcta === (string) $i ? 'checked' : '' ?> aria-label="Opci&oacute;n <?php echo $i + 1 ?> correcta">
                            <input type="text" name="opciones[<?php echo $i ?>]" value="<?php echo $e($texto) ?>" maxlength="1000" placeholder="Opci&oacute;n <?php echo $i + 1 ?>" aria-label="Texto de la opci&oacute;n <?php echo $i + 1 ?>">
                            <button type="button" class="btn-quitar" data-quitar-opcion title="Quitar opci&oacute;n" aria-label="Quitar opci&oacute;n <?php echo $i + 1 ?>">&times;</button>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <button type="button" class="btn-secundario" id="anadir-opcion">+ A&ntilde;adir opci&oacute;n</button>
            </fieldset>

            <!-- Respuesta corta -->
            <label class="usuario-form__ancho bloque-tipo" data-tipo="corta">
                Respuestas v&aacute;lidas * <span class="leyenda-nota">una por l&iacute;nea; se comparan sin tener en cuenta may&uacute;sculas, tildes ni espacios de m&aacute;s</span>
                <textarea name="respuestas_validas" rows="4"><?php echo $e($datos['respuestas_validas'] ?? '') ?></textarea>
            </label>

            <!-- Desarrollo -->
            <div class="usuario-form__ancho bloque-tipo bloque-desarrollo" data-tipo="desarrollo">
                <div class="opciones-codigo">
                    <label class="check">
                        <input type="checkbox" name="permite_codigo" value="1" <?php echo !empty($datos['permite_codigo']) ? 'checked' : '' ?>>
                        Permitir que el estudiante incluya bloques de c&oacute;digo
                    </label>
                    <label>
                        Lenguaje por defecto
                        <select name="lenguaje_codigo">
                            <?php foreach (Html::LENGUAJES as $clave => $texto): ?>
                                <option value="<?php echo $clave ?>" <?php echo ($datos['lenguaje_codigo'] ?? 'html') === $clave ? 'selected' : '' ?>><?php echo $texto ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>
                <?php pintarEditor('guia', (string) ($datos['guia'] ?? ''), 'Guía de corrección (solo la ve el profesor)', true, null, 220); ?>
            </div>

            <button type="submit" class="usuario-form__ancho">
                <?php echo $editando ? 'Guardar pregunta' : 'Añadir pregunta' ?>
            </button>

        </form>

    </section>
</main>

<?php
$app->pintarPie(array_merge(App::SCRIPTS_EDITOR, ['js/pregunta-form.js']));
