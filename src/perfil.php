<?php
// Mi perfil: datos personales y foto (para estudiantes y administradores)
require_once 'inc/App.php';

$app = new App();

if (!$app->esta_logueado()) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        // El envío superó post_max_size: PHP descarta todo el formulario
        [$ok, $texto] = [false, 'La imagen es demasiado grande: el máximo son 5 MB.'];
    } elseif (!$app->csrfValido()) {
        [$ok, $texto] = [false, 'La sesión del formulario ha caducado. Vuelve a intentarlo.'];
    } elseif ($accion === 'datos') {
        [$ok, $texto] = $app->actualizarPerfil($_POST);
        if (!$ok) {
            $_SESSION['datos_perfil'] = array_diff_key($_POST, ['csrf' => 1, 'accion' => 1]);
        }
    } elseif ($accion === 'foto') {
        [$ok, $texto] = $app->cambiarFotoPerfil($_FILES['foto'] ?? []);
    } elseif ($accion === 'quitar_foto') {
        [$ok, $texto] = $app->quitarFotoPerfil();
    } else {
        [$ok, $texto] = [false, 'Acción no reconocida.'];
    }

    $_SESSION['mensaje'] = $texto;
    $_SESSION['mensaje_ok'] = $ok;
    header('Location: perfil.php');
    exit;
}

$perfil = $app->obtenerPerfil();
if (!$perfil) {
    $app->logout();
    header('Location: index.php');
    exit;
}

$mensaje = $_SESSION['mensaje'] ?? '';
$mensajeOk = $_SESSION['mensaje_ok'] ?? false;
$datos = array_merge($perfil, $_SESSION['datos_perfil'] ?? []);
unset($_SESSION['mensaje'], $_SESSION['mensaje_ok'], $_SESSION['datos_perfil']);

$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$nombreCompleto = trim($perfil['nombre'] . ' ' . $perfil['apellidos']);
$tieneFoto = FotoPerfil::ruta($perfil['imagen_perfil']) !== null;

$app->pintarCabecera('Mi perfil', 'perfil');
?>

<main class="pg perfil-app">

    <section class="examenes-cabecera">
        <div>
            <p class="eyebrow">Tu cuenta</p>
            <h2>Mi perfil</h2>
        </div>
    </section>

    <?php if (!empty($mensaje)): ?>
        <p class="mensaje<?php echo $mensajeOk ? ' ok' : ' error' ?>"><?php echo $e($mensaje) ?></p>
    <?php endif; ?>

    <div class="perfil-paneles">

        <!-- ── Foto ──────────────────────────────────────────────────────────── -->
        <section class="password-panel perfil-foto">
            <div class="perfil-foto__imagen" id="vista-previa">
                <?php echo App::avatar((int) $perfil['id'], $perfil['imagen_perfil'], $nombreCompleto, 'avatar--grande') ?>
            </div>
            <p class="perfil-foto__nombre"><?php echo $e($nombreCompleto) ?></p>
            <p class="texto-muted"><?php echo $e(App::ROLES[$perfil['rol']] ?? $perfil['rol']) ?></p>

            <form action="perfil.php" method="POST" enctype="multipart/form-data" class="perfil-foto__form" id="form-foto">
                <?php echo $app->campoCsrf() ?>
                <input type="hidden" name="accion" value="foto">
                <input type="hidden" name="MAX_FILE_SIZE" value="<?php echo FotoPerfil::MAX_BYTES ?>">

                <label class="btn-enlace btn-enlace--secundario perfil-foto__elegir">
                    <?php echo $tieneFoto ? 'Cambiar foto' : 'Elegir foto' ?>
                    <input type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/gif" required
                        class="visualmente-oculto" data-max="<?php echo FotoPerfil::MAX_BYTES ?>">
                </label>
                <p class="perfil-foto__nombre-archivo texto-muted" id="nombre-archivo" aria-live="polite"></p>
                <button type="submit" id="guardar-foto" hidden>Guardar foto</button>
            </form>

            <?php if ($tieneFoto): ?>
                <form action="perfil.php" method="POST" data-confirmar-titulo="Eliminar foto" data-confirmar-boton="Eliminar" data-confirmar-peligro data-confirmar="Se eliminará tu foto de perfil. ¿Continuar?">
                    <?php echo $app->campoCsrf() ?>
                    <input type="hidden" name="accion" value="quitar_foto">
                    <button type="submit" class="btn-peligro perfil-foto__quitar">Quitar foto</button>
                </form>
            <?php endif; ?>

            <p class="perfil-foto__nota">
                JPG, PNG, WebP o GIF de hasta 5&nbsp;MB. Se recorta en cuadrado y se eliminan sus datos ocultos
                (como la ubicaci&oacute;n). Solo la ven los usuarios de la plataforma.
            </p>
        </section>

        <!-- ── Datos ─────────────────────────────────────────────────────────── -->
        <section class="password-panel">
            <h3>Datos personales</h3>

            <form action="perfil.php" method="POST" class="password-form usuario-form perfil-datos">
                <?php echo $app->campoCsrf() ?>
                <input type="hidden" name="accion" value="datos">

                <label>
                    Nombre *
                    <input type="text" name="nombre" maxlength="100" required autocomplete="given-name" value="<?php echo $e($datos['nombre']) ?>">
                </label>

                <label>
                    Apellidos
                    <input type="text" name="apellidos" maxlength="150" autocomplete="family-name" value="<?php echo $e($datos['apellidos']) ?>">
                </label>

                <label>
                    Email
                    <input type="email" name="email" maxlength="100" autocomplete="email" value="<?php echo $e($datos['email']) ?>">
                </label>

                <label>
                    Tel&eacute;fono
                    <input type="tel" name="telefono" maxlength="20" autocomplete="tel" value="<?php echo $e($datos['telefono']) ?>">
                </label>

                <?php if ($app->esAdmin()): ?>
                    <label>
                        DNI
                        <input type="text" name="dni" maxlength="30" value="<?php echo $e($datos['dni']) ?>">
                    </label>
                <?php else: ?>
                    <div class="perfil-solo-lectura">
                        <span>DNI</span>
                        <strong><?php echo $perfil['dni'] ? $e($perfil['dni']) : '&mdash;' ?></strong>
                        <small>Si no es correcto, p&iacute;deselo al profesorado.</small>
                    </div>
                <?php endif; ?>

                <div class="perfil-solo-lectura">
                    <span>En la plataforma desde</span>
                    <strong><?php echo $perfil['fecha_registro'] ? $e(date('d/m/Y', strtotime($perfil['fecha_registro']))) : '&mdash;' ?></strong>
                </div>

                <p class="usuario-form__ancho usuario-form__nota">
                    Puedes entrar con tu email<?php echo $perfil['dni'] ? ' o tu DNI' : '' ?>.
                    Si cambias el email, usa el nuevo la pr&oacute;xima vez que entres.
                </p>

                <div class="usuario-form__ancho acciones">
                    <button type="submit">Guardar datos</button>
                    <a href="cambiar_password.php" class="btn-enlace btn-enlace--secundario">Cambiar contrase&ntilde;a</a>
                </div>
            </form>
        </section>

    </div>
</main>

<?php
$app->pintarPie(['js/perfil.js']);
