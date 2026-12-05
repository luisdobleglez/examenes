<?php
// Grupos de alumnos: crear, renombrar y eliminar
require_once 'inc/App.php';

$app = new App();

if (!$app->esta_logueado() || !$app->esAdmin()) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $grupoId = (int) ($_POST['grupo_id'] ?? 0);

    if (!$app->csrfValido()) {
        [$ok, $texto] = [false, 'La sesión del formulario ha caducado. Vuelve a intentarlo.'];
    } elseif ($accion === 'crear') {
        [$ok, $texto] = $app->guardarGrupo(null, (string) ($_POST['nombre'] ?? ''));
        if (!$ok) {
            $_SESSION['nombre_grupo'] = (string) ($_POST['nombre'] ?? '');
        }
    } elseif ($accion === 'renombrar') {
        [$ok, $texto] = $app->guardarGrupo($grupoId, (string) ($_POST['nombre'] ?? ''));
    } elseif ($accion === 'eliminar') {
        [$ok, $texto] = $app->eliminarGrupo($grupoId);
    } else {
        [$ok, $texto] = [false, 'Acción no reconocida.'];
    }

    $_SESSION['mensaje'] = $texto;
    $_SESSION['mensaje_ok'] = $ok;
    header('Location: grupos.php');
    exit;
}

$mensaje = $_SESSION['mensaje'] ?? '';
$mensajeOk = $_SESSION['mensaje_ok'] ?? false;
$nombreNuevo = $_SESSION['nombre_grupo'] ?? '';
unset($_SESSION['mensaje'], $_SESSION['mensaje_ok'], $_SESSION['nombre_grupo']);

$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$grupos = $app->obtenerGrupos();

$app->pintarCabecera('Grupos', 'grupos');
?>

<main class="pg examenes-app grupos-app">

    <section class="examenes-cabecera">
        <div>
            <p class="eyebrow"><a href="usuarios.php">&larr; Usuarios</a></p>
            <h2>Grupos</h2>
        </div>
    </section>

    <?php if (!empty($mensaje)): ?>
        <p class="mensaje<?php echo $mensajeOk ? ' ok' : ' error' ?>"><?php echo $e($mensaje) ?></p>
    <?php endif; ?>

    <form action="grupos.php" method="POST" class="grupo-nuevo">
        <?php echo $app->campoCsrf() ?>
        <input type="hidden" name="accion" value="crear">
        <label>
            Nuevo grupo
            <input type="text" name="nombre" maxlength="100" required value="<?php echo $e($nombreNuevo) ?>"
                placeholder="Por ejemplo: 1.º DAW – mañana" autocomplete="off">
        </label>
        <button type="submit">Crear grupo</button>
    </form>

    <?php if (!$grupos): ?>
        <div class="examenes-vacio">
            <p>Todav&iacute;a no hay grupos. Crea el primero con el formulario de arriba.</p>
        </div>
    <?php else: ?>
        <div class="tabla-examenes-wrap">
            <table class="tabla-examenes">
                <thead>
                    <tr>
                        <th scope="col">Nombre</th>
                        <th scope="col" class="num">Estudiantes</th>
                        <th scope="col" class="num">Ex&aacute;menes</th>
                        <th scope="col">Creado</th>
                        <th scope="col"><span class="visualmente-oculto">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($grupos as $grupo): ?>
                        <?php
                        $gid = (int) $grupo['id'];
                        $n = (int) $grupo['num_alumnos'];
                        $nExamenes = (int) $grupo['num_examenes'];
                        $avisos = [];
                        if ($n > 0) {
                            $avisos[] = 'sus ' . $n . ' estudiante' . ($n === 1 ? '' : 's') . ' quedarán sin ese grupo (los usuarios no se borran)';
                        }
                        if ($nExamenes > 0) {
                            $avisos[] = ($nExamenes === 1 ? 'el examen asignado dejará' : 'los ' . $nExamenes . ' exámenes asignados dejarán') . ' de estar disponible' . ($nExamenes === 1 ? '' : 's') . ' para este grupo';
                        }
                        $confirmacion = 'Se eliminará el grupo «' . $grupo['nombre'] . '»' . ($avisos ? '. Además, ' . implode(' y ', $avisos) : '') . '. ¿Continuar?';
                        ?>
                        <tr>
                            <td class="tabla-examenes__titulo">
                                <a href="usuarios.php?grupo=<?php echo $gid ?>"><?php echo $e($grupo['nombre']) ?></a>
                            </td>
                            <td class="num"><?php echo $n ?></td>
                            <td class="num"><?php echo $nExamenes ?></td>
                            <td><?php echo $e(date('d/m/Y', strtotime($grupo['creado']))) ?></td>
                            <td>
                                <div class="acciones acciones--tabla">
                                    <a href="usuarios.php?grupo=<?php echo $gid ?>" class="btn-ico" title="Ver estudiantes" aria-label="Ver estudiantes de <?php echo $e($grupo['nombre']) ?>"><?php echo App::icono('ver') ?></a>
                                    <details class="renombrar">
                                        <summary title="Renombrar">
                                            <span class="abrir btn-ico"><?php echo App::icono('editar') ?><span class="visualmente-oculto">Renombrar <?php echo $e($grupo['nombre']) ?></span></span>
                                            <span class="cerrar">Cancelar</span>
                                        </summary>
                                        <form action="grupos.php" method="POST">
                                            <?php echo $app->campoCsrf() ?>
                                            <input type="hidden" name="accion" value="renombrar">
                                            <input type="hidden" name="grupo_id" value="<?php echo $gid ?>">
                                            <label>
                                                <span class="visualmente-oculto">Nuevo nombre de <?php echo $e($grupo['nombre']) ?></span>
                                                <input type="text" name="nombre" maxlength="100" required value="<?php echo $e($grupo['nombre']) ?>">
                                            </label>
                                            <button type="submit">Guardar</button>
                                        </form>
                                    </details>
                                    <form action="grupos.php" method="POST"
                                        data-confirmar-titulo="Eliminar grupo" data-confirmar-boton="Eliminar" data-confirmar-peligro
                                        data-confirmar="<?php echo $e($confirmacion) ?>">
                                        <?php echo $app->campoCsrf() ?>
                                        <input type="hidden" name="accion" value="eliminar">
                                        <input type="hidden" name="grupo_id" value="<?php echo $gid ?>">
                                        <button type="submit" class="btn-ico btn-ico--peligro" title="Eliminar" aria-label="Eliminar el grupo <?php echo $e($grupo['nombre']) ?>"><?php echo App::icono('eliminar') ?></button>
                                    </form>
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
