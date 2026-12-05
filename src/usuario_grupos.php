<?php
// Asignación individual: grupos a los que pertenece un alumno
require_once 'inc/App.php';

$app = new App();

if (!$app->esta_logueado() || !$app->esAdmin()) {
    header('Location: index.php');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
$alumno = $app->obtenerDatosUsuario($id);

if (!$alumno || $alumno['rol'] !== 'student') {
    $_SESSION['mensaje'] = 'Solo se pueden asignar grupos a estudiantes.';
    $_SESSION['mensaje_ok'] = false;
    header('Location: usuarios.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$ok, $texto] = $app->csrfValido()
        ? $app->guardarGruposUsuario($id, (array) ($_POST['grupos'] ?? []))
        : [false, 'La sesión del formulario ha caducado. Vuelve a intentarlo.'];

    $_SESSION['mensaje'] = $texto;
    $_SESSION['mensaje_ok'] = $ok;
    header('Location: ' . ($ok ? 'usuarios.php#listado' : 'usuario_grupos.php?id=' . $id));
    exit;
}

$mensaje = $_SESSION['mensaje'] ?? '';
$mensajeOk = $_SESSION['mensaje_ok'] ?? false;
unset($_SESSION['mensaje'], $_SESSION['mensaje_ok']);

$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$grupos = $app->obtenerGrupos();
$suyos = $app->obtenerGruposPorUsuario()[$id] ?? [];
$nombre = trim($alumno['nombre'] . ' ' . $alumno['apellidos']);

$app->pintarCabecera('Grupos de ' . $nombre, 'usuarios');
?>

<main class="pg password-app">
    <section class="password-panel">
        <p class="eyebrow"><a href="usuarios.php">&larr; Usuarios</a></p>
        <h2><?php echo $e($nombre) ?></h2>
        <?php if (!empty($alumno['email'])): ?>
            <p class="texto-muted"><?php echo $e($alumno['email']) ?></p>
        <?php endif; ?>

        <?php if (!empty($mensaje)): ?>
            <p class="mensaje<?php echo $mensajeOk ? ' ok' : ' error' ?>"><?php echo $e($mensaje) ?></p>
        <?php endif; ?>

        <?php if (!$grupos): ?>
            <div class="examenes-vacio">
                <p>Todav&iacute;a no hay grupos.</p>
                <a href="grupos.php" class="btn-enlace">Crear un grupo</a>
            </div>
        <?php else: ?>
            <form action="usuario_grupos.php?id=<?php echo $id ?>" method="POST" class="password-form">
                <?php echo $app->campoCsrf() ?>
                <fieldset class="lista-grupos">
                    <legend>Grupos a los que pertenece</legend>
                    <?php foreach ($grupos as $grupo): ?>
                        <label>
                            <input type="checkbox" name="grupos[]" value="<?php echo (int) $grupo['id'] ?>"
                                <?php echo isset($suyos[(int) $grupo['id']]) ? 'checked' : '' ?>>
                            <span><?php echo $e($grupo['nombre']) ?></span>
                            <small><?php echo (int) $grupo['num_alumnos'] ?> estudiante<?php echo (int) $grupo['num_alumnos'] === 1 ? '' : 's' ?></small>
                        </label>
                    <?php endforeach; ?>
                </fieldset>

                <div class="acciones">
                    <button type="submit">Guardar grupos</button>
                    <a href="usuarios.php" class="btn-enlace btn-enlace--secundario">Cancelar</a>
                </div>
            </form>
        <?php endif; ?>
    </section>
</main>

<?php
$app->pintarPie();
