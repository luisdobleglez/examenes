<?php
// Usuarios: listado con filtros, asignación de alumnos a grupos, alta y reposición de contraseña
require_once 'inc/App.php';

$app = new App();

if (!$app->esta_logueado() || !$app->esAdmin()) {
    header('Location: index.php');
    exit;
}

// Filtros del listado (GET); se conservan al volver de cualquier acción
$filtro = [
    'q' => trim((string) ($_GET['q'] ?? $_POST['q'] ?? '')),
    'rol' => (string) ($_GET['rol'] ?? $_POST['rol_filtro'] ?? ''),
    'grupo' => (int) ($_GET['grupo'] ?? $_POST['grupo_filtro'] ?? 0),
];
$filtro['rol'] = array_key_exists($filtro['rol'], App::ROLES) ? $filtro['rol'] : '';
$consulta = http_build_query(array_filter($filtro));
$urlListado = 'usuarios.php' . ($consulta !== '' ? '?' . $consulta : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $destino = $urlListado . '#listado';

    if (!$app->csrfValido()) {
        [$ok, $texto] = [false, 'La sesión del formulario ha caducado. Vuelve a intentarlo.'];
    } elseif ($accion === 'grupo_masivo') {
        [$ok, $texto] = $app->cambiarAlumnosDeGrupo(
            (int) ($_POST['grupo_id'] ?? 0),
            (array) ($_POST['usuarios'] ?? []),
            ($_POST['operacion'] ?? '') !== 'quitar'
        );
    } elseif ($accion === 'crear_usuario') {
        [$ok, $texto] = $app->crearUsuario($_POST);
        $destino = 'usuarios.php#nuevo-usuario';

        if (!$ok) {
            // Conservar lo escrito (sin contraseñas) para no tener que repetirlo
            $_SESSION['datos_usuario'] = array_diff_key($_POST, ['pass1' => 1, 'pass2' => 1, 'csrf' => 1]);
        }
    } elseif ($accion === 'reponer_password_usuario') {
        [$ok, $texto] = $app->reponerPasswordUsuario(
            (int) ($_POST['usuario_id'] ?? 0),
            $_POST['pass1'] ?? '',
            $_POST['pass2'] ?? ''
        );
        $destino = 'usuarios.php#nuevo-usuario';
    } else {
        [$ok, $texto] = [false, 'Acción no reconocida.'];
    }

    $_SESSION['mensaje'] = $texto;
    $_SESSION['mensaje_ok'] = $ok;
    $_SESSION['mensaje_zona'] = str_contains($destino, '#nuevo-usuario') ? 'alta' : 'listado';

    header('Location: ' . $destino);
    exit;
}

$mensaje = $_SESSION['mensaje'] ?? '';
$mensajeOk = $_SESSION['mensaje_ok'] ?? false;
$mensajeZona = $_SESSION['mensaje_zona'] ?? 'listado';
$datosFormulario = $_SESSION['datos_usuario'] ?? [];
unset($_SESSION['mensaje'], $_SESSION['mensaje_ok'], $_SESSION['mensaje_zona'], $_SESSION['datos_usuario']);

$e = fn(?string $texto) => htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
$valor = fn(string $campo) => $e($datosFormulario[$campo] ?? '');
$rolSeleccionado = $datosFormulario['rol'] ?? 'student';

$usuarios = $app->obtenerUsuarios();
$grupos = $app->obtenerGrupos();
$gruposPorUsuario = $app->obtenerGruposPorUsuario();

// Aplicar filtros
$normalizar = fn(string $t) => mb_strtolower(strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
$listado = array_filter($usuarios, function (array $u) use ($filtro, $gruposPorUsuario, $normalizar) {
    if ($filtro['rol'] !== '' && $u['rol'] !== $filtro['rol']) {
        return false;
    }
    if ($filtro['grupo'] > 0 && !isset($gruposPorUsuario[(int) $u['id']][$filtro['grupo']])) {
        return false;
    }
    if ($filtro['q'] !== '') {
        $texto = $normalizar(implode(' ', [$u['nombre'], $u['apellidos'], $u['email'], $u['dni']]));
        return str_contains($texto, $normalizar($filtro['q']));
    }
    return true;
});
$hayFiltros = $consulta !== '';

$pintarMensaje = function (string $zona) use ($mensaje, $mensajeOk, $mensajeZona, $e) {
    if ($mensaje !== '' && $mensajeZona === $zona) {
        echo '<p class="mensaje' . ($mensajeOk ? ' ok' : ' error') . '">' . $e($mensaje) . '</p>';
    }
};

$app->pintarCabecera('Usuarios', 'usuarios');
?>

<main class="pg examenes-app usuarios-app">

    <section class="examenes-cabecera">
        <div>
            <p class="eyebrow">Administraci&oacute;n</p>
            <h2>Usuarios</h2>
        </div>
        <div class="acciones">
            <a href="grupos.php" class="btn-enlace btn-enlace--secundario">Grupos</a>
            <a href="#nuevo-usuario" class="btn-enlace">+ Nuevo usuario</a>
        </div>
    </section>

    <?php $pintarMensaje('listado'); ?>

    <form action="usuarios.php" method="GET" class="filtros" role="search">
        <label>
            Buscar
            <input type="search" name="q" value="<?php echo $e($filtro['q']) ?>" placeholder="Nombre, apellidos, email o DNI">
        </label>
        <label>
            Rol
            <select name="rol">
                <option value="">Todos</option>
                <?php foreach (App::ROLES as $clave => $etiqueta): ?>
                    <option value="<?php echo $e($clave) ?>" <?php echo $filtro['rol'] === $clave ? 'selected' : '' ?>><?php echo $e($etiqueta) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            Grupo
            <select name="grupo">
                <option value="">Todos</option>
                <?php foreach ($grupos as $grupo): ?>
                    <option value="<?php echo (int) $grupo['id'] ?>" <?php echo $filtro['grupo'] === (int) $grupo['id'] ? 'selected' : '' ?>><?php echo $e($grupo['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="filtros__botones">
            <button type="submit">Filtrar</button>
            <?php if ($hayFiltros): ?>
                <a href="usuarios.php" class="btn-enlace btn-enlace--secundario">Quitar filtros</a>
            <?php endif; ?>
        </div>
    </form>

    <p class="texto-muted" id="listado">
        <?php echo count($listado) ?> de <?php echo count($usuarios) ?> usuario<?php echo count($usuarios) === 1 ? '' : 's' ?>
    </p>

    <?php if (!$listado): ?>
        <div class="examenes-vacio">
            <p>Ning&uacute;n usuario coincide con los filtros.</p>
        </div>
    <?php else: ?>
        <form action="usuarios.php" method="POST" id="form-grupos">
            <?php echo $app->campoCsrf() ?>
            <input type="hidden" name="accion" value="grupo_masivo">
            <input type="hidden" name="q" value="<?php echo $e($filtro['q']) ?>">
            <input type="hidden" name="rol_filtro" value="<?php echo $e($filtro['rol']) ?>">
            <input type="hidden" name="grupo_filtro" value="<?php echo $filtro['grupo'] ?: '' ?>">

            <div class="barra-seleccion">
                <span class="barra-seleccion__contador" id="contador-seleccion" aria-live="polite">Ning&uacute;n estudiante seleccionado</span>
                <?php if ($grupos): ?>
                    <label class="barra-seleccion__grupo">
                        <span class="visualmente-oculto">Grupo</span>
                        <select name="grupo_id" required>
                            <option value="">Elige un grupo&hellip;</option>
                            <?php foreach ($grupos as $grupo): ?>
                                <option value="<?php echo (int) $grupo['id'] ?>" <?php echo $filtro['grupo'] === (int) $grupo['id'] ? 'selected' : '' ?>><?php echo $e($grupo['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" name="operacion" value="anadir" data-requiere-seleccion>A&ntilde;adir al grupo</button>
                    <button type="submit" name="operacion" value="quitar" class="btn-secundario" data-requiere-seleccion>Quitar del grupo</button>
                <?php else: ?>
                    <span class="texto-muted">Para asignar estudiantes, <a href="grupos.php">crea antes un grupo</a>.</span>
                <?php endif; ?>
            </div>

            <div class="tabla-examenes-wrap">
                <table class="tabla-examenes tabla-usuarios">
                    <thead>
                        <tr>
                            <th scope="col" class="celda-check">
                                <input type="checkbox" id="seleccionar-todos" aria-label="Seleccionar todos los estudiantes de la lista">
                            </th>
                            <th scope="col">Usuario</th>
                            <th scope="col">DNI</th>
                            <th scope="col">Rol</th>
                            <th scope="col">Grupos</th>
                            <th scope="col"><span class="visualmente-oculto">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($listado as $usuario): ?>
                            <?php
                            $uid = (int) $usuario['id'];
                            $nombre = trim(($usuario['apellidos'] ?? '') . ', ' . $usuario['nombre'], ', ');
                            $esAlumno = $usuario['rol'] === 'student';
                            $susGrupos = $gruposPorUsuario[$uid] ?? [];
                            ?>
                            <tr>
                                <td class="celda-check">
                                    <?php if ($esAlumno): ?>
                                        <input type="checkbox" name="usuarios[]" value="<?php echo $uid ?>" aria-label="Seleccionar a <?php echo $e($nombre) ?>">
                                    <?php endif; ?>
                                </td>
                                <td class="tabla-examenes__titulo">
                                    <div class="celda-usuario">
                                        <?php echo App::avatar($uid, $usuario['imagen_perfil'], trim($usuario['nombre'] . ' ' . $usuario['apellidos']), 'avatar--fila') ?>
                                        <div>
                                            <?php echo $e($nombre) ?>
                                            <?php if (!empty($usuario['email'])): ?>
                                                <span class="examen-datos__sub"><?php echo $e($usuario['email']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo $usuario['dni'] ? $e($usuario['dni']) : '&mdash;' ?></td>
                                <td>
                                    <span class="estado <?php echo $esAlumno ? 'estado--borrador' : 'estado--admin' ?>"><?php echo $e(App::ROLES[$usuario['rol']] ?? $usuario['rol']) ?></span>
                                </td>
                                <td>
                                    <?php if ($susGrupos): ?>
                                        <ul class="chips">
                                            <?php foreach ($susGrupos as $grupoId => $grupoNombre): ?>
                                                <li><a href="usuarios.php?grupo=<?php echo $grupoId ?>" title="Ver el grupo"><?php echo $e($grupoNombre) ?></a></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php elseif ($esAlumno): ?>
                                        <span class="texto-muted">Sin grupo</span>
                                    <?php else: ?>
                                        &mdash;
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($esAlumno): ?>
                                        <div class="acciones acciones--tabla">
                                            <a href="usuario_grupos.php?id=<?php echo $uid ?>" class="btn-ico" title="Grupos" aria-label="Grupos de <?php echo $e($nombre) ?>"><?php echo App::icono('grupo') ?></a>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </form>
    <?php endif; ?>

    <section class="usuarios-alta" id="nuevo-usuario">

        <?php $pintarMensaje('alta'); ?>

        <div class="usuarios-alta__paneles">
            <div class="password-panel">
                <p class="eyebrow">Administraci&oacute;n</p>
                <h2>Nuevo usuario</h2>

                <form action="usuarios.php" method="POST" class="password-form usuario-form">
                    <?php echo $app->campoCsrf() ?>
                    <input type="hidden" name="accion" value="crear_usuario">

                    <label>
                        Nombre *
                        <input type="text" name="nombre" maxlength="100" value="<?php echo $valor('nombre') ?>" required>
                    </label>

                    <label>
                        Apellidos
                        <input type="text" name="apellidos" maxlength="150" value="<?php echo $valor('apellidos') ?>">
                    </label>

                    <label>
                        Email
                        <input type="email" name="email" maxlength="100" value="<?php echo $valor('email') ?>">
                    </label>

                    <label>
                        DNI
                        <input type="text" name="dni" maxlength="30" value="<?php echo $valor('dni') ?>">
                    </label>

                    <label class="usuario-form__ancho">
                        Rol *
                        <select name="rol" required>
                            <?php foreach (App::ROLES as $clave => $etiqueta): ?>
                                <option value="<?php echo $clave ?>" <?php echo $rolSeleccionado === $clave ? 'selected' : '' ?>>
                                    <?php echo $etiqueta ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        Contrase&ntilde;a temporal *
                        <input type="password" name="pass1" minlength="8" autocomplete="new-password" required>
                    </label>

                    <label>
                        Repetir contrase&ntilde;a *
                        <input type="password" name="pass2" minlength="8" autocomplete="new-password" required>
                    </label>

                    <p class="usuario-form__ancho usuario-form__nota">
                        El usuario podr&aacute; entrar con su email o DNI.
                    </p>

                    <button type="submit" class="usuario-form__ancho">Crear usuario</button>
                </form>
            </div>

            <form class="password-panel password-form" action="usuarios.php" method="POST">
                <?php echo $app->campoCsrf() ?>
                <input type="hidden" name="accion" value="reponer_password_usuario">

                <div>
                    <p class="eyebrow">Administraci&oacute;n</p>
                    <h3>Reponer contrase&ntilde;a</h3>
                    <p class="texto-muted">Asigna una contrase&ntilde;a temporal a un usuario.</p>
                </div>

                <label>
                    Usuario
                    <select name="usuario_id" required>
                        <?php foreach ($usuarios as $usuario): ?>
                            <?php
                            $nombre = trim(($usuario['apellidos'] ?? '') . ', ' . $usuario['nombre'], ', ');
                            $acceso = $usuario['email'] ?? $usuario['dni'] ?? '';
                            ?>
                            <option value="<?php echo (int) $usuario['id'] ?>">
                                <?php echo $e($nombre . ($acceso !== '' ? " ($acceso)" : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>
                    Nueva contrase&ntilde;a temporal
                    <input type="password" name="pass1" minlength="8" autocomplete="new-password" required>
                </label>

                <label>
                    Repetir contrase&ntilde;a
                    <input type="password" name="pass2" minlength="8" autocomplete="new-password" required>
                </label>

                <button type="submit">Reponer contrase&ntilde;a</button>
            </form>
        </div>
    </section>

</main>

<?php
$app->pintarPie(['js/usuarios.js']);
