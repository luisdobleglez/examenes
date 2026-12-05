<?php
require_once 'inc/App.php';

$app = new App();

$mensaje = $_SESSION['mensaje'] ?? '';
unset($_SESSION['mensaje']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $accion = $_POST['accion'] ?? '';

    /* LOGIN */
    if ($accion === 'login') {

        $usuario = trim($_POST['usuario'] ?? '');
        $contrasena = trim($_POST['contrasena'] ?? '');

        if (!$app->login($usuario, $contrasena)) {
            $mensaje = 'Usuario o contraseña incorrectos.';
        } else {
            header('Location: ' . ($app->debeCambiarPassword() ? 'cambiar_password.php' : 'index.php'));
            exit;
        }
    }

    /* LOGOUT */
    if ($accion === 'logout') {
        $app->logout();
        header('Location: index.php');
        exit;
    }

    /* CAMBIO PASSWORD */
    if ($app->esta_logueado() && $accion === 'guardar_password') {

        [$ok, $texto] = $app->guardarPasswordInicial(
            $_POST['pass1'] ?? '',
            $_POST['pass2'] ?? ''
        );

        $_SESSION['mensaje'] = $texto;

        header('Location: ' . ($ok ? 'index.php' : 'cambiar_password.php'));
        exit;
    }
}

if (!$app->esta_logueado()) {
    $app->pintarCabecera('Login', 'login');
    include 'inc/form.php';
    $app->pintarPie();
    exit;
}

if ($app->debeCambiarPassword()) {
    header('Location: cambiar_password.php');
    exit;
}

if ($app->esAdmin()) {
    $app->pintarCabecera('Inicio', 'inicio');
?>

<main class="pg password-app">
    <section class="password-panel">

        <p class="eyebrow"><?php echo htmlspecialchars(App::ROLES[$_SESSION['rol']] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
        <h2>Hola, <?php echo htmlspecialchars($app->toma_usuario() ?? '', ENT_QUOTES, 'UTF-8') ?></h2>

        <?php if (!empty($mensaje)): ?>
            <p class="mensaje"><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <nav class="accesos" aria-label="Secciones">
            <a href="examenes.php" class="acceso acceso--principal">
                <?php echo App::icono('examen', 'acceso__icono') ?>
                <span class="acceso__titulo">Ex&aacute;menes</span>
                <span class="acceso__texto">Crear, publicar y corregir</span>
            </a>
            <a href="usuarios.php" class="acceso">
                <?php echo App::icono('usuario', 'acceso__icono') ?>
                <span class="acceso__titulo">Usuarios</span>
                <span class="acceso__texto">Estudiantes y administradores</span>
            </a>
            <a href="grupos.php" class="acceso">
                <?php echo App::icono('grupo', 'acceso__icono') ?>
                <span class="acceso__titulo">Grupos</span>
                <span class="acceso__texto">Organizar a los estudiantes</span>
            </a>
            <a href="perfil.php" class="acceso">
                <?php echo App::icono('usuario', 'acceso__icono') ?>
                <span class="acceso__titulo">Mi perfil</span>
                <span class="acceso__texto">Tus datos y tu foto</span>
            </a>
        </nav>

    </section>
</main>

<?php
    $app->pintarPie();
    exit;
}

// ── Alumno: sus exámenes ──────────────────────────────────────────────────────

$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$numero = fn($n) => rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');
$examenes = $app->obtenerExamenesAlumno();

$app->pintarCabecera('Mis exámenes', 'inicio');
?>

<main class="pg examenes-app">

    <section class="examenes-cabecera">
        <div>
            <p class="eyebrow">Hola, <?php echo $e($app->toma_usuario()) ?></p>
            <h2>Mis ex&aacute;menes</h2>
        </div>
    </section>

    <?php if (!empty($mensaje)): ?>
        <p class="mensaje"><?php echo $e($mensaje) ?></p>
    <?php endif; ?>

    <?php if (!$examenes): ?>
        <section class="examenes-vacio">
            <p>No tienes ex&aacute;menes disponibles por ahora.</p>
        </section>
    <?php else: ?>
        <ul class="tarjetas-examen">
            <?php foreach ($examenes as $examen): ?>
                <?php
                if ($examen['entregado'] !== null) {
                    [$estado, $clase, $boton] = ['Entregado', 'publicado', 'Ver mis respuestas'];
                } elseif ($examen['intento_id'] !== null) {
                    [$estado, $clase, $boton] = ['En curso', 'curso', 'Continuar'];
                } else {
                    [$estado, $clase, $boton] = ['Pendiente', 'borrador', 'Empezar'];
                }
                ?>
                <li class="tarjeta-examen">
                    <div>
                        <p class="eyebrow"><?php echo $e($examen['modulo']) ?> &middot; <?php echo $e($examen['grado']) ?></p>
                        <h3><?php echo $e($examen['titulo']) ?></h3>
                        <p class="texto-muted">
                            <?php echo (int) $examen['num_preguntas'] ?> pregunta<?php echo (int) $examen['num_preguntas'] === 1 ? '' : 's' ?>
                            &middot; <?php echo $examen['duracion_minutos'] ? (int) $examen['duracion_minutos'] . ' minutos' : 'sin l&iacute;mite de tiempo' ?>
                        </p>
                    </div>
                    <div class="tarjeta-examen__pie">
                        <span class="estado estado--<?php echo $clase ?>"><?php echo $estado ?></span>
                        <?php if ($examen['entregado'] !== null): ?>
                            <span class="nota">
                                <?php echo $examen['nota'] !== null
                                    ? 'Nota: <strong>' . $numero($examen['nota']) . '</strong> / ' . $numero($examen['puntuacion_total'])
                                    : 'Pendiente de correcci&oacute;n' ?>
                            </span>
                        <?php endif; ?>
                        <a href="realizar.php?id=<?php echo (int) $examen['id'] ?>" class="btn-enlace"><?php echo $boton ?></a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

</main>

<?php
$app->pintarPie();
