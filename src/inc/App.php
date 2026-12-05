<?php
require_once __DIR__ . '/Html.php';
require_once __DIR__ . '/FotoPerfil.php';

class App
{
    public const ROLES = [
        'student' => 'Estudiante',
        'admin' => 'Administrador',
    ];

    public const GRADOS = ['DAM', 'DAW', 'DAM/DAW'];

    /** Scripts que necesita una página con editor de texto (inc/editor.php). */
    public const SCRIPTS_EDITOR = ['js/tinymce/tinymce.min.js', 'js/editor.js'];

    /** Estilos y scripts para mostrar contenido con bloques de código resaltados (highlight.js). */
    public const ESTILOS_CODIGO = ['js/highlight/github-dark.min.css'];
    public const SCRIPTS_CODIGO = ['js/highlight/highlight.min.js', 'js/resaltado.js'];

    public const TIPOS_PREGUNTA = [
        'test' => 'Tipo test',
        'corta' => 'Respuesta corta',
        'desarrollo' => 'Desarrollo',
    ];

    /** Segundos de margen tras agotarse el tiempo para aceptar el último envío. */
    private const GRACIA_SEGUNDOS = 120;

    public const ESTADOS_EXAMEN = [
        'borrador' => 'Borrador',
        'publicado' => 'Publicado',
        'cerrado' => 'Cerrado',
    ];

    // Obliga a cambiar la contraseña en el primer acceso (o tras reponerla).
    // Desactivado de momento: el usuario puede cambiarla desde el icono de la llave.
    public const FORZAR_CAMBIO_PASSWORD = false;

    private ?mysqli $conn = null;
    private array $dbConfig;

    public function __construct()
    {
        $configFile = __DIR__ . '/config.php';
        if (!file_exists($configFile)) {
            die('Falta el archivo de configuración src/inc/config.php. Copia config.local.php o config.prod.php y renómbralo.');
        }
        $this->dbConfig = require $configFile;

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    // ── Plantilla ──────────────────────────────────────────────────────────────

    public function pintarCabecera(string $titulo, string $clase, array $estilos = []): void
    {
        // Pestaña del navegador: siempre «Exámenes · <página>» (sin repetir en la propia página Exámenes)
        $tituloPestana = in_array(trim($titulo), ['', 'Exámenes'], true) ? 'Exámenes' : 'Exámenes · ' . trim($titulo);
?>
        <!DOCTYPE html>
        <html lang="es">

        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php echo htmlspecialchars($tituloPestana, ENT_QUOTES, 'UTF-8') ?></title>
            <link href="css/reset.css" rel="stylesheet">
            <?php foreach ($estilos as $estilo): ?>
                <link rel="stylesheet" href="<?php echo htmlspecialchars($estilo, ENT_QUOTES, 'UTF-8') ?>">
            <?php endforeach; ?>
            <link rel="stylesheet" href="css/estilos.css">
        </head>

        <body class="<?php echo htmlspecialchars($clase, ENT_QUOTES, 'UTF-8') ?>">
            <header>
                <h1 class="marca">
                    <a href="index.php">
                        <img src="img/accedia-logo-cabecera.png" alt="Accedia" width="820" height="160">
                        <span>Ex&aacute;menes</span>
                    </a>
                </h1>

                <?php if ($this->esta_logueado()): ?>
                    <nav>
                        <?php if ($this->esAdmin()): ?>
                            <?php
                            // Las mismas secciones en dos formatos: fila horizontal en pantallas anchas
                            // y desplegable «Secciones» en las estrechas (lo decide el CSS)
                            $enlaces = '';
                            foreach (self::seccionesMenu() as [$url, $icono, $texto, $activa]) {
                                $enlaces .= '<a href="' . $url . '"' . ($activa ? ' aria-current="page"' : '') . '>'
                                    . self::icono($icono) . '<span>' . $texto . '</span></a>';
                            }
                            ?>
                            <div class="menu-principal"><?php echo $enlaces ?></div>
                            <details class="menu-secciones">
                                <summary>Secciones</summary>
                                <div><?php echo $enlaces ?></div>
                            </details>
                        <?php endif; ?>
                        <?php
                        // Sesiones iniciadas antes de existir la foto de perfil: se lee una vez
                        if (!array_key_exists('imagen_perfil', $_SESSION)) {
                            $_SESSION['imagen_perfil'] = $this->imagenDeUsuario($this->usuarioActualId());
                        }
                        ?>
                        <a href="perfil.php" class="enlace-perfil" title="Mi perfil">
                            <?php echo self::avatar($this->usuarioActualId(), $_SESSION['imagen_perfil'], $this->toma_usuario() ?? '', 'avatar--cabecera') ?>
                            <span class="visualmente-oculto">Mi perfil</span>
                        </a>
                        <a href="cambiar_password.php" title="Cambiar contrase&ntilde;a">
                            <?php include 'img/ico-llave.php'; ?>
                        </a>

                        <form action="index.php" method="POST">
                            <input type="hidden" name="accion" value="logout">
                            <button type="submit" title="Cerrar sesi&oacute;n">
                                <?php include 'img/ico-salir.php'; ?>
                            </button>
                        </form>
                    </nav>
                <?php endif; ?>
            </header>
        <?php
    }

    /** Secciones del menú del administrador: [url, icono, texto, ¿es la página actual?]. */
    private static function seccionesMenu(): array
    {
        $pagina = basename($_SERVER['SCRIPT_NAME'] ?? '');
        $secciones = [
            ['index.php', 'inicio', 'Inicio', ['index.php']],
            ['examenes.php', 'examen', 'Ex&aacute;menes', ['examenes.php', 'examen.php', 'examen_form.php', 'pregunta_form.php', 'actividad.php']],
            ['usuarios.php', 'usuario', 'Usuarios', ['usuarios.php', 'usuario_grupos.php']],
            ['grupos.php', 'grupo', 'Grupos', ['grupos.php']],
        ];

        return array_map(fn($s) => [$s[0], $s[1], $s[2], in_array($pagina, $s[3], true)], $secciones);
    }

    public function pintarPie(array $scripts = []): void
    {
        ?>
            <footer></footer>
            <script src="js/confirmar.js"></script>
            <?php foreach ($scripts as $script): ?>
                <script src="<?php echo htmlspecialchars($script, ENT_QUOTES, 'UTF-8') ?>"></script>
            <?php endforeach; ?>
        </body>

        </html>
<?php
    }

    // ── Sesión ─────────────────────────────────────────────────────────────────

    public function login(string $usuario, string $contrasena): bool
    {
        $stmt = $this->db()->prepare(
            'SELECT id, nombre, apellidos, password, rol, cambiar_password, imagen_perfil
             FROM usuarios
             WHERE email = ? OR dni = ? OR nombre = ?
             LIMIT 1'
        );

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('sss', $usuario, $usuario, $usuario);
        $stmt->execute();
        $usuarioDb = $stmt->get_result()->fetch_assoc();

        if (!$usuarioDb || empty($usuarioDb['password']) || !password_verify($contrasena, $usuarioDb['password'])) {
            return false;
        }

        session_regenerate_id(true);

        $_SESSION['usuario_id'] = (int) $usuarioDb['id'];
        $_SESSION['usuario'] = trim(($usuarioDb['nombre'] ?? '') . ' ' . ($usuarioDb['apellidos'] ?? ''));
        $_SESSION['rol'] = $usuarioDb['rol'];
        $_SESSION['cambiar_password'] = (int) $usuarioDb['cambiar_password'];
        $_SESSION['imagen_perfil'] = $usuarioDb['imagen_perfil'];

        return true;
    }

    public function logout(): void
    {
        session_unset();
        session_destroy();
    }

    public function esta_logueado(): bool
    {
        return isset($_SESSION['usuario_id']);
    }

    public function toma_usuario(): ?string
    {
        return $_SESSION['usuario'] ?? null;
    }

    public function usuarioActualId(): int
    {
        return (int) ($_SESSION['usuario_id'] ?? 0);
    }

    public function debeCambiarPassword(): bool
    {
        return self::FORZAR_CAMBIO_PASSWORD && ($_SESSION['cambiar_password'] ?? 0) === 1;
    }

    public function esAdmin(): bool
    {
        return ($_SESSION['rol'] ?? '') === 'admin';
    }

    // ── Contraseñas ────────────────────────────────────────────────────────────

    public function guardarPasswordInicial(string $pass1, string $pass2): array
    {
        if (!$this->esta_logueado()) {
            return [false, 'La sesión ha caducado. Vuelve a entrar.'];
        }

        if ($error = $this->validarPassword($pass1, $pass2)) {
            return [false, $error];
        }

        $hash = password_hash($pass1, PASSWORD_DEFAULT);
        $usuarioId = $this->usuarioActualId();
        $stmt = $this->db()->prepare(
            'UPDATE usuarios SET password = ?, cambiar_password = 0 WHERE id = ?'
        );

        if (!$stmt) {
            return [false, 'No se pudo preparar el guardado de la contraseña.'];
        }

        $stmt->bind_param('si', $hash, $usuarioId);

        if (!$stmt->execute()) {
            return [false, 'No se pudo guardar la contraseña.'];
        }

        $_SESSION['cambiar_password'] = 0;

        return [true, 'Contraseña guardada correctamente.'];
    }

    public function reponerPasswordUsuario(int $usuarioId, string $pass1, string $pass2): array
    {
        if (!$this->esAdmin()) {
            return [false, 'No tienes permisos para reponer contraseñas.'];
        }

        if (!$this->existeUsuario($usuarioId)) {
            return [false, 'El usuario seleccionado no existe.'];
        }

        if ($error = $this->validarPassword($pass1, $pass2)) {
            return [false, $error];
        }

        $hash = password_hash($pass1, PASSWORD_DEFAULT);
        $stmt = $this->db()->prepare(
            'UPDATE usuarios SET password = ?, cambiar_password = 1 WHERE id = ?'
        );

        if (!$stmt) {
            return [false, 'No se pudo preparar la reposición de la contraseña.'];
        }

        $stmt->bind_param('si', $hash, $usuarioId);

        if (!$stmt->execute()) {
            return [false, 'No se pudo reponer la contraseña.'];
        }

        if ($usuarioId === $this->usuarioActualId()) {
            $_SESSION['cambiar_password'] = 1;
        }

        return [true, 'Contraseña repuesta correctamente. El usuario deberá cambiarla al entrar.'];
    }

    // ── Usuarios ───────────────────────────────────────────────────────────────

    public function crearUsuario(array $datos): array
    {
        if (!$this->esAdmin()) {
            return [false, 'No tienes permisos para crear usuarios.'];
        }

        $nombre = trim($datos['nombre'] ?? '');
        $apellidos = trim($datos['apellidos'] ?? '');
        $dni = strtoupper(trim($datos['dni'] ?? ''));
        $email = strtolower(trim($datos['email'] ?? ''));
        $rol = $datos['rol'] ?? '';
        $pass1 = $datos['pass1'] ?? '';
        $pass2 = $datos['pass2'] ?? '';

        if ($nombre === '') {
            return [false, 'El nombre es obligatorio.'];
        }

        if (!array_key_exists($rol, self::ROLES)) {
            return [false, 'El rol seleccionado no es válido.'];
        }

        if ($email === '' && $dni === '') {
            return [false, 'Indica al menos el email o el DNI para que el usuario pueda entrar.'];
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [false, 'El email no es válido.'];
        }

        if ($error = $this->validarPassword($pass1, $pass2)) {
            return [false, $error];
        }

        if ($email !== '' && $this->existeValorUsuario('email', $email)) {
            return [false, 'Ya existe un usuario con ese email.'];
        }

        if ($dni !== '' && $this->existeValorUsuario('dni', $dni)) {
            return [false, 'Ya existe un usuario con ese DNI.'];
        }

        $hash = password_hash($pass1, PASSWORD_DEFAULT);
        $nulo = fn(string $valor) => $valor === '' ? null : $valor;

        $apellidos = $nulo($apellidos);
        $dni = $nulo($dni);
        $email = $nulo($email);

        $stmt = $this->db()->prepare(
            'INSERT INTO usuarios (nombre, apellidos, dni, email, password, rol, cambiar_password)
             VALUES (?, ?, ?, ?, ?, ?, 1)'
        );

        if (!$stmt) {
            return [false, 'No se pudo preparar el alta del usuario.'];
        }

        $stmt->bind_param('ssssss', $nombre, $apellidos, $dni, $email, $hash, $rol);

        if (!$stmt->execute()) {
            return [false, 'No se pudo crear el usuario.'];
        }

        return [true, 'Usuario creado correctamente. Deberá cambiar la contraseña en su primer acceso.'];
    }

    public function obtenerUsuarios(): array
    {
        $resultado = $this->db()->query(
            'SELECT id, nombre, apellidos, dni, email, rol, imagen_perfil
             FROM usuarios
             ORDER BY apellidos ASC, nombre ASC'
        );

        return $resultado ? $resultado->fetch_all(MYSQLI_ASSOC) : [];
    }

    // ── Perfil del usuario actual ──────────────────────────────────────────────

    public function obtenerPerfil(): ?array
    {
        $perfil = $this->ejecutar(
            'SELECT id, nombre, apellidos, dni, email, telefono, imagen_perfil, rol, fecha_registro
             FROM usuarios WHERE id = ? LIMIT 1',
            'i',
            [$this->usuarioActualId()]
        )->get_result()->fetch_assoc();

        return $perfil ?: null;
    }

    /**
     * Guarda los datos personales del usuario actual. El DNI (que también sirve para entrar)
     * solo lo pueden cambiar los administradores.
     */
    public function actualizarPerfil(array $datos): array
    {
        $perfil = $this->obtenerPerfil();
        if (!$perfil) {
            return [false, 'La sesión ha caducado. Vuelve a entrar.'];
        }

        $limpiar = fn($v) => trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        $nombre = $limpiar($datos['nombre'] ?? '');
        $apellidos = $limpiar($datos['apellidos'] ?? '');
        $email = strtolower(trim((string) ($datos['email'] ?? '')));
        $telefono = $limpiar($datos['telefono'] ?? '');
        $dni = $this->esAdmin() ? strtoupper(trim((string) ($datos['dni'] ?? ''))) : (string) ($perfil['dni'] ?? '');

        foreach ([$nombre, $apellidos, $email, $telefono, $dni] as $valor) {
            if (!mb_check_encoding($valor, 'UTF-8')) {
                return [false, 'Algún dato contiene caracteres no válidos.'];
            }
        }

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            return [false, 'El nombre es obligatorio (máximo 100 caracteres).'];
        }
        if (mb_strlen($apellidos) > 150) {
            return [false, 'Los apellidos no pueden pasar de 150 caracteres.'];
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)) {
            return [false, 'El email no es válido.'];
        }
        if ($email === '' && $dni === '') {
            return [false, 'Necesitas al menos un email o un DNI para poder entrar.'];
        }
        if ($telefono !== '' && !preg_match('/^\+?[0-9 ()\-.]{6,20}$/', $telefono)) {
            return [false, 'El teléfono no es válido (solo números, espacios, guiones y + al principio).'];
        }
        if (mb_strlen($dni) > 30) {
            return [false, 'El DNI no puede pasar de 30 caracteres.'];
        }

        // Email y DNI identifican al usuario al entrar: no pueden repetirse
        foreach (['email' => $email, 'dni' => $dni] as $campo => $valor) {
            if ($valor === '') {
                continue;
            }
            $repetido = $this->ejecutar(
                "SELECT 1 FROM usuarios WHERE $campo = ? AND id <> ? LIMIT 1",
                'si',
                [$valor, $this->usuarioActualId()]
            )->get_result()->fetch_row();

            if ($repetido) {
                return [false, $campo === 'email' ? 'Ese email ya lo usa otro usuario.' : 'Ese DNI ya lo usa otro usuario.'];
            }
        }

        $nulo = fn(string $v) => $v === '' ? null : $v;

        try {
            $this->ejecutar(
                'UPDATE usuarios SET nombre = ?, apellidos = ?, email = ?, telefono = ?, dni = ? WHERE id = ?',
                'sssssi',
                [$nombre, $nulo($apellidos), $nulo($email), $nulo($telefono), $nulo($dni), $this->usuarioActualId()]
            );
        } catch (RuntimeException $e) {
            return [false, 'No se pudieron guardar los datos.'];
        }

        $_SESSION['usuario'] = trim($nombre . ' ' . $apellidos);

        return [true, 'Datos guardados.'];
    }

    /** Sustituye la foto de perfil del usuario actual por la subida ($_FILES['foto']). */
    public function cambiarFotoPerfil(array $subida): array
    {
        [$nombre, $error] = FotoPerfil::guardar($subida);
        if ($error) {
            return [false, $error];
        }

        $anterior = $this->obtenerPerfil()['imagen_perfil'] ?? null;

        try {
            $this->ejecutar('UPDATE usuarios SET imagen_perfil = ? WHERE id = ?', 'si', [$nombre, $this->usuarioActualId()]);
        } catch (RuntimeException $e) {
            FotoPerfil::borrar($nombre);
            return [false, 'No se pudo guardar la foto.'];
        }

        FotoPerfil::borrar($anterior);
        $_SESSION['imagen_perfil'] = $nombre;

        return [true, 'Foto de perfil actualizada.'];
    }

    public function quitarFotoPerfil(): array
    {
        $anterior = $this->obtenerPerfil()['imagen_perfil'] ?? null;

        $this->ejecutar('UPDATE usuarios SET imagen_perfil = NULL WHERE id = ?', 'i', [$this->usuarioActualId()]);
        FotoPerfil::borrar($anterior);
        $_SESSION['imagen_perfil'] = null;

        return [true, 'Foto de perfil eliminada.'];
    }

    /** Iconos disponibles (SVG de img/): nombre corto → fichero. */
    private const ICONOS = [
        'inicio' => 'ico-inicio.svg',
        'examen' => 'ico-examen.svg',
        'grupo' => 'ico-grupo.svg',
        'usuario' => 'ico-usuario.svg',
        'ver' => 'ico-ver.svg',
        'editar' => 'icon-editar.svg',
        'eliminar' => 'icon-eliminar.svg',
        'chuleta' => 'ico-chuleta.svg',
    ];

    /**
     * Icono SVG en línea (como los include de img/ico-*.php): al ir dentro del HTML,
     * toma el color del texto (currentColor) y se le puede cambiar con CSS.
     * Es decorativo (aria-hidden): el enlace o botón que lo contiene lleva su texto o aria-label.
     */
    public static function icono(string $nombre, string $clase = ''): string
    {
        static $cache = [];

        if (!isset($cache[$nombre])) {
            $fichero = isset(self::ICONOS[$nombre]) ? dirname(__DIR__) . '/img/' . self::ICONOS[$nombre] : '';
            $svg = $fichero !== '' && is_file($fichero) ? (string) file_get_contents($fichero) : '';

            // Solo la etiqueta <svg>…</svg> (fuera declaraciones XML y comentarios), sin tamaño ni clases propias
            $svg = preg_match('#<svg\b.*</svg>#s', $svg, $m) ? $m[0] : '';
            $svg = preg_replace('#<svg\b[^>]*>#', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ico" aria-hidden="true" focusable="false">', $svg, 1);
            $cache[$nombre] = $svg;
        }

        if ($cache[$nombre] === '' || $clase === '') {
            return $cache[$nombre];
        }

        return str_replace('class="ico"', 'class="ico ' . htmlspecialchars($clase, ENT_QUOTES, 'UTF-8') . '"', $cache[$nombre]);
    }

    /**
     * Avatar de un usuario: su foto (servida por avatar.php) o, si no tiene, sus iniciales.
     * $imagen se usa para invalidar la caché del navegador cuando cambia la foto.
     */
    public static function avatar(int $id, ?string $imagen, string $nombre, string $clase = ''): string
    {
        $clase = trim('avatar ' . $clase);
        $nombreSeguro = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');

        if (FotoPerfil::ruta($imagen)) {
            $version = substr((string) $imagen, 0, 8);
            return '<img class="' . $clase . '" src="avatar.php?id=' . $id . '&amp;v=' . $version . '" alt="" loading="lazy" title="' . $nombreSeguro . '">';
        }

        $palabras = preg_split('/\s+/u', trim($nombre), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        $iniciales = mb_strtoupper(mb_substr($palabras[0], 0, 1) . (isset($palabras[1]) ? mb_substr($palabras[1], 0, 1) : ''));
        // Color estable por usuario
        $tono = ($id * 47) % 360;

        return '<span class="' . $clase . ' avatar--iniciales" style="--tono: ' . $tono . '" aria-hidden="true" title="' . $nombreSeguro . '">'
            . htmlspecialchars($iniciales, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    /** Nombre del fichero de la foto de un usuario (para avatar.php). */
    public function imagenDeUsuario(int $id): ?string
    {
        $fila = $this->ejecutar('SELECT imagen_perfil FROM usuarios WHERE id = ? LIMIT 1', 'i', [$id])
            ->get_result()->fetch_assoc();

        return $fila['imagen_perfil'] ?? null;
    }

    // ── Grupos de alumnos ──────────────────────────────────────────────────────

    /** Grupos ordenados por nombre, con el número de alumnos de cada uno. */
    public function obtenerGrupos(): array
    {
        $resultado = $this->db()->query(
            'SELECT g.id, g.nombre, g.creado,
                    (SELECT COUNT(*) FROM grupo_usuario gu WHERE gu.grupo_id = g.id) AS num_alumnos,
                    (SELECT COUNT(*) FROM examen_grupo eg WHERE eg.grupo_id = g.id) AS num_examenes
             FROM grupos g
             ORDER BY g.nombre ASC'
        );

        return $resultado ? $resultado->fetch_all(MYSQLI_ASSOC) : [];
    }

    /** Grupos de cada usuario: [usuario_id => [grupo_id => nombre, ...]]. */
    public function obtenerGruposPorUsuario(): array
    {
        $resultado = $this->db()->query(
            'SELECT gu.usuario_id, g.id, g.nombre
             FROM grupo_usuario gu
             JOIN grupos g ON g.id = gu.grupo_id
             ORDER BY g.nombre ASC'
        );

        $grupos = [];
        foreach ($resultado ? $resultado->fetch_all(MYSQLI_ASSOC) : [] as $fila) {
            $grupos[(int) $fila['usuario_id']][(int) $fila['id']] = $fila['nombre'];
        }

        return $grupos;
    }

    /** Crea ($id = null) o renombra un grupo. Devuelve [ok, mensaje]. */
    public function guardarGrupo(?int $id, string $nombre): array
    {
        $nombre = trim(preg_replace('/\s+/u', ' ', $nombre) ?? '');

        if (!mb_check_encoding($nombre, 'UTF-8')) {
            return [false, 'El nombre contiene caracteres no válidos.'];
        }
        if ($nombre === '' || mb_strlen($nombre) > 100) {
            return [false, 'El nombre del grupo es obligatorio y no puede pasar de 100 caracteres.'];
        }

        // La comparación de la BD no distingue mayúsculas ni tildes: «DAW 1» = «daw 1»
        $repetido = $this->ejecutar(
            'SELECT id FROM grupos WHERE nombre = ? AND id <> ? LIMIT 1',
            'si',
            [$nombre, $id ?? 0]
        )->get_result()->fetch_assoc();

        if ($repetido) {
            return [false, 'Ya existe un grupo llamado «' . $nombre . '».'];
        }

        try {
            if ($id === null) {
                $this->ejecutar('INSERT INTO grupos (nombre) VALUES (?)', 's', [$nombre]);
                return [true, 'Grupo «' . $nombre . '» creado.'];
            }

            $stmt = $this->ejecutar('UPDATE grupos SET nombre = ? WHERE id = ?', 'si', [$nombre, $id]);
            if ($stmt->affected_rows === 0 && !$this->existeGrupo($id)) {
                return [false, 'El grupo no existe.'];
            }
        } catch (RuntimeException $e) {
            return [false, 'No se pudo guardar el grupo.'];
        }

        return [true, 'Grupo renombrado a «' . $nombre . '».'];
    }

    /** Elimina un grupo; los alumnos no se tocan, solo dejan de pertenecer a él. */
    public function eliminarGrupo(int $id): array
    {
        try {
            $stmt = $this->ejecutar('DELETE FROM grupos WHERE id = ?', 'i', [$id]);
        } catch (RuntimeException $e) {
            return [false, 'No se pudo eliminar el grupo.'];
        }

        return $stmt->affected_rows > 0 ? [true, 'Grupo eliminado.'] : [false, 'El grupo no existe.'];
    }

    /**
     * Asignación múltiple: añade o quita del grupo a los usuarios indicados.
     * Solo se tienen en cuenta los alumnos (los administradores no se agrupan).
     */
    public function cambiarAlumnosDeGrupo(int $grupoId, array $usuarioIds, bool $anadir): array
    {
        $usuarioIds = array_values(array_unique(array_filter(array_map('intval', $usuarioIds), fn($id) => $id > 0)));

        if (!$this->existeGrupo($grupoId)) {
            return [false, 'Elige un grupo.'];
        }
        if (!$usuarioIds) {
            return [false, 'Selecciona al menos a un estudiante.'];
        }

        $huecos = implode(',', array_fill(0, count($usuarioIds), '?'));
        $tipos = 'i' . str_repeat('i', count($usuarioIds));

        try {
            $stmt = $anadir
                ? $this->ejecutar(
                    "INSERT IGNORE INTO grupo_usuario (grupo_id, usuario_id)
                     SELECT ?, id FROM usuarios WHERE rol = 'student' AND id IN ($huecos)",
                    $tipos,
                    [$grupoId, ...$usuarioIds]
                )
                : $this->ejecutar(
                    "DELETE FROM grupo_usuario WHERE grupo_id = ? AND usuario_id IN ($huecos)",
                    $tipos,
                    [$grupoId, ...$usuarioIds]
                );
        } catch (RuntimeException $e) {
            return [false, 'No se pudieron cambiar los estudiantes del grupo.'];
        }

        $n = $stmt->affected_rows;
        $alumnos = $n === 1 ? '1 estudiante' : "$n estudiantes";
        $plural = $n === 1 ? '' : 's';

        return [true, $anadir
            ? ($n > 0 ? "Añadido$plural $alumnos al grupo." : 'Los estudiantes seleccionados ya estaban en el grupo.')
            : ($n > 0 ? "Quitado$plural $alumnos del grupo." : 'Ninguno de los estudiantes seleccionados estaba en el grupo.')];
    }

    /** Asignación individual: deja al alumno exactamente en los grupos indicados. */
    public function guardarGruposUsuario(int $usuarioId, array $grupoIds): array
    {
        $usuario = $this->obtenerDatosUsuario($usuarioId);

        if (!$usuario || $usuario['rol'] !== 'student') {
            return [false, 'Solo se pueden asignar grupos a estudiantes.'];
        }

        $validos = array_map('intval', array_column($this->obtenerGrupos(), 'id'));
        $grupoIds = array_values(array_intersect($validos, array_map('intval', $grupoIds)));
        $db = $this->db();

        try {
            $db->begin_transaction();
            $this->ejecutar('DELETE FROM grupo_usuario WHERE usuario_id = ?', 'i', [$usuarioId]);
            foreach ($grupoIds as $grupoId) {
                $this->ejecutar('INSERT INTO grupo_usuario (grupo_id, usuario_id) VALUES (?, ?)', 'ii', [$grupoId, $usuarioId]);
            }
            $db->commit();
        } catch (RuntimeException $e) {
            $db->rollback();
            return [false, 'No se pudieron guardar los grupos.'];
        }

        return [true, 'Grupos de ' . trim($usuario['nombre'] . ' ' . $usuario['apellidos']) . ' guardados.'];
    }

    private function existeGrupo(int $id): bool
    {
        return (bool) $this->ejecutar('SELECT 1 FROM grupos WHERE id = ? LIMIT 1', 'i', [$id])
            ->get_result()->fetch_row();
    }

    // ── Exámenes ───────────────────────────────────────────────────────────────

    public function obtenerModulos(): array
    {
        $resultado = $this->db()->query('SELECT id, nombre FROM modulos ORDER BY nombre ASC');

        return $resultado ? $resultado->fetch_all(MYSQLI_ASSOC) : [];
    }

    public function obtenerExamenes(): array
    {
        $resultado = $this->db()->query(
            'SELECT e.id, e.titulo, e.grado, e.estado, e.solo_grupos, e.duracion_minutos, e.creado,
                    m.nombre AS modulo,
                    (SELECT COUNT(*) FROM preguntas p WHERE p.examen_id = e.id) AS num_preguntas,
                    (SELECT COUNT(*) FROM intentos i WHERE i.examen_id = e.id) AS num_intentos
             FROM examenes e
             JOIN modulos m ON m.id = e.modulo_id
             ORDER BY e.creado DESC, e.id DESC'
        );

        return $resultado ? $resultado->fetch_all(MYSQLI_ASSOC) : [];
    }

    public function obtenerExamen(int $id): ?array
    {
        $stmt = $this->db()->prepare(
            "SELECT e.*, m.nombre AS modulo,
                    TRIM(CONCAT(COALESCE(u.nombre, ''), ' ', COALESCE(u.apellidos, ''))) AS creador,
                    (SELECT COUNT(*) FROM preguntas p WHERE p.examen_id = e.id) AS num_preguntas,
                    (SELECT COUNT(*) FROM intentos i WHERE i.examen_id = e.id) AS num_intentos
             FROM examenes e
             JOIN modulos m ON m.id = e.modulo_id
             LEFT JOIN usuarios u ON u.id = e.creado_por
             WHERE e.id = ?
             LIMIT 1"
        );

        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('i', $id);
        $stmt->execute();
        $examen = $stmt->get_result()->fetch_assoc();

        return $examen ?: null;
    }

    /** Crea un examen en borrador. Devuelve [ok, mensaje, id]. */
    public function crearExamen(array $datos): array
    {
        if (!$this->esAdmin()) {
            return [false, 'No tienes permisos para crear exámenes.', null];
        }

        [$error, $v] = $this->validarExamen($datos);
        if ($error) {
            return [false, $error, null];
        }

        $creador = $this->usuarioActualId();
        $db = $this->db();

        try {
            $db->begin_transaction();
            $stmt = $this->ejecutar(
                "INSERT INTO examenes (titulo, grado, modulo_id, enunciado, chuleta, duracion_minutos, estado, solo_grupos, creado_por)
                 VALUES (?, ?, ?, ?, ?, ?, 'borrador', ?, ?)",
                'ssissiii',
                [$v['titulo'], $v['grado'], $v['modulo_id'], $v['enunciado'], $v['chuleta'], $v['duracion'], $v['solo_grupos'], $creador]
            );
            $nuevoId = (int) $stmt->insert_id;
            $this->guardarGruposExamen($nuevoId, $v['grupos']);
            $db->commit();
        } catch (RuntimeException $e) {
            $db->rollback();
            return [false, 'No se pudo crear el examen.', null];
        }

        return [true, 'Examen creado correctamente.', $nuevoId];
    }

    /** Actualiza un examen, incluido su estado. Devuelve [ok, mensaje]. */
    public function actualizarExamen(int $id, array $datos): array
    {
        if (!$this->esAdmin()) {
            return [false, 'No tienes permisos para editar exámenes.'];
        }

        $examen = $this->obtenerExamen($id);
        if (!$examen) {
            return [false, 'El examen no existe.'];
        }

        [$error, $v] = $this->validarExamen($datos);
        if ($error) {
            return [false, $error];
        }

        $estado = $datos['estado'] ?? $examen['estado'];
        if (!array_key_exists($estado, self::ESTADOS_EXAMEN)) {
            return [false, 'El estado seleccionado no es válido.'];
        }

        if ($estado === 'publicado' && (int) $examen['num_preguntas'] === 0) {
            return [false, 'No se puede publicar un examen sin preguntas.'];
        }

        $db = $this->db();

        try {
            $db->begin_transaction();
            $this->ejecutar(
                'UPDATE examenes
                 SET titulo = ?, grado = ?, modulo_id = ?, enunciado = ?, chuleta = ?, duracion_minutos = ?, estado = ?, solo_grupos = ?
                 WHERE id = ?',
                'ssissisii',
                [$v['titulo'], $v['grado'], $v['modulo_id'], $v['enunciado'], $v['chuleta'], $v['duracion'], $estado, $v['solo_grupos'], $id]
            );
            $this->guardarGruposExamen($id, $v['grupos']);
            $db->commit();
        } catch (RuntimeException $e) {
            $db->rollback();
            return [false, 'No se pudo guardar el examen.'];
        }

        return [true, 'Examen guardado correctamente.'];
    }

    /** Elimina un examen con sus preguntas, intentos y respuestas (ON DELETE CASCADE). */
    public function eliminarExamen(int $id): array
    {
        if (!$this->esAdmin()) {
            return [false, 'No tienes permisos para eliminar exámenes.'];
        }

        $examen = $this->obtenerExamen($id);
        if (!$examen) {
            return [false, 'El examen no existe.'];
        }

        $stmt = $this->db()->prepare('DELETE FROM examenes WHERE id = ?');

        if (!$stmt) {
            return [false, 'No se pudo preparar el borrado del examen.'];
        }

        $stmt->bind_param('i', $id);

        if (!$stmt->execute()) {
            return [false, 'No se pudo eliminar el examen.'];
        }

        return [true, 'Examen «' . $examen['titulo'] . '» eliminado.'];
    }

    /** Valida los datos comunes de un examen. Devuelve [error|null, valores normalizados]. */
    private function validarExamen(array $datos): array
    {
        $titulo = trim($datos['titulo'] ?? '');
        $grado = $datos['grado'] ?? '';
        $moduloId = (int) ($datos['modulo_id'] ?? 0);
        $duracion = trim((string) ($datos['duracion_minutos'] ?? ''));
        $enunciado = Html::limpiar((string) ($datos['enunciado'] ?? ''));
        $chuleta = Html::limpiar((string) ($datos['chuleta'] ?? ''));

        if (!mb_check_encoding($titulo, 'UTF-8')
            || !mb_check_encoding((string) ($datos['enunciado'] ?? ''), 'UTF-8')
            || !mb_check_encoding((string) ($datos['chuleta'] ?? ''), 'UTF-8')) {
            return ['El texto contiene caracteres no válidos. Revisa el título, el enunciado y la chuleta.', []];
        }

        if ($titulo === '') {
            return ['El título es obligatorio.', []];
        }

        if (mb_strlen($titulo) > 200) {
            return ['El título no puede superar los 200 caracteres.', []];
        }

        if (!in_array($grado, self::GRADOS, true)) {
            return ['El grado seleccionado no es válido.', []];
        }

        if (!in_array($moduloId, array_map('intval', array_column($this->obtenerModulos(), 'id')), true)) {
            return ['El módulo seleccionado no es válido.', []];
        }

        if ($duracion === '') {
            $duracion = null;
        } elseif (!ctype_digit($duracion) || (int) $duracion < 1 || (int) $duracion > 600) {
            return ['La duración debe ser un número de minutos entre 1 y 600.', []];
        } else {
            $duracion = (int) $duracion;
        }

        // Destinatarios: todos los estudiantes o solo los grupos elegidos (al menos uno)
        $soloGrupos = ($datos['destinatarios'] ?? 'todos') === 'grupos' ? 1 : 0;
        $grupoIds = [];
        if ($soloGrupos) {
            $validos = array_map('intval', array_column($this->obtenerGrupos(), 'id'));
            $grupoIds = array_values(array_intersect($validos, array_map('intval', (array) ($datos['grupos'] ?? []))));
            if (!$grupoIds) {
                return ['Elige al menos un grupo o marca «Todos los estudiantes».', []];
            }
        }

        return [null, [
            'titulo' => $titulo,
            'grado' => $grado,
            'modulo_id' => $moduloId,
            'duracion' => $duracion,
            'enunciado' => $enunciado === '' ? null : $enunciado,
            'chuleta' => $chuleta === '' ? null : $chuleta,
            'solo_grupos' => $soloGrupos,
            'grupos' => $grupoIds,
        ]];
    }

    /** Sustituye los grupos asignados a un examen. */
    private function guardarGruposExamen(int $examenId, array $grupoIds): void
    {
        $this->ejecutar('DELETE FROM examen_grupo WHERE examen_id = ?', 'i', [$examenId]);
        foreach ($grupoIds as $grupoId) {
            $this->ejecutar('INSERT INTO examen_grupo (examen_id, grupo_id) VALUES (?, ?)', 'ii', [$examenId, $grupoId]);
        }
    }

    /** Grupos asignados a cada examen: [examen_id => [grupo_id => nombre, ...]]. */
    public function obtenerGruposPorExamen(): array
    {
        $resultado = $this->db()->query(
            'SELECT eg.examen_id, g.id, g.nombre
             FROM examen_grupo eg
             JOIN grupos g ON g.id = eg.grupo_id
             ORDER BY g.nombre ASC'
        );

        $grupos = [];
        foreach ($resultado ? $resultado->fetch_all(MYSQLI_ASSOC) : [] as $fila) {
            $grupos[(int) $fila['examen_id']][(int) $fila['id']] = $fila['nombre'];
        }

        return $grupos;
    }

    /** Grupos asignados a un examen: [grupo_id => nombre]. */
    public function obtenerGruposExamen(int $examenId): array
    {
        return $this->obtenerGruposPorExamen()[$examenId] ?? [];
    }

    /**
     * Condición SQL «el examen e está asignado al usuario ?»:
     * abierto a todos, o restringido a grupos y el usuario pertenece a alguno.
     */
    private const SQL_ASIGNADO = '(e.solo_grupos = 0 OR EXISTS (
            SELECT 1 FROM examen_grupo eg
            JOIN grupo_usuario gu ON gu.grupo_id = eg.grupo_id
            WHERE eg.examen_id = e.id AND gu.usuario_id = ?))';

    public function examenAsignadoA(int $examenId, int $usuarioId): bool
    {
        return (bool) $this->ejecutar(
            'SELECT 1 FROM examenes e WHERE e.id = ? AND ' . self::SQL_ASIGNADO . ' LIMIT 1',
            'ii',
            [$examenId, $usuarioId]
        )->get_result()->fetch_row();
    }

    /** Estudiantes a los que va dirigido un examen (todos o los de sus grupos), por apellidos. */
    public function obtenerDestinatariosExamen(int $examenId): array
    {
        return $this->ejecutar(
            "SELECT u.id, u.nombre, u.apellidos, u.email
             FROM usuarios u
             JOIN examenes e ON e.id = ?
             WHERE u.rol = 'student'
               AND (e.solo_grupos = 0 OR EXISTS (
                    SELECT 1 FROM examen_grupo eg
                    JOIN grupo_usuario gu ON gu.grupo_id = eg.grupo_id
                    WHERE eg.examen_id = e.id AND gu.usuario_id = u.id))
             ORDER BY u.apellidos, u.nombre",
            'i',
            [$examenId]
        )->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    // ── Preguntas ──────────────────────────────────────────────────────────────

    /** Preguntas de un examen en orden, cada una con su lista de 'opciones'. */
    public function obtenerPreguntas(int $examenId): array
    {
        $preguntas = $this->ejecutar(
            'SELECT * FROM preguntas WHERE examen_id = ? ORDER BY orden ASC, id ASC',
            'i',
            [$examenId]
        )->get_result()->fetch_all(MYSQLI_ASSOC);

        if (!$preguntas) {
            return [];
        }

        $ids = array_map('intval', array_column($preguntas, 'id'));
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $filas = $this->ejecutar(
            "SELECT * FROM opciones WHERE pregunta_id IN ($marcas) ORDER BY orden ASC, id ASC",
            str_repeat('i', count($ids)),
            $ids
        )->get_result()->fetch_all(MYSQLI_ASSOC);

        $opciones = [];
        foreach ($filas as $opcion) {
            $opciones[(int) $opcion['pregunta_id']][] = $opcion;
        }

        foreach ($preguntas as &$pregunta) {
            $pregunta['opciones'] = $opciones[(int) $pregunta['id']] ?? [];
        }

        return $preguntas;
    }

    public function obtenerPregunta(int $id): ?array
    {
        $fila = $this->ejecutar('SELECT examen_id FROM preguntas WHERE id = ?', 'i', [$id])
            ->get_result()->fetch_assoc();

        if (!$fila) {
            return null;
        }

        foreach ($this->obtenerPreguntas((int) $fila['examen_id']) as $pregunta) {
            if ((int) $pregunta['id'] === $id) {
                return $pregunta;
            }
        }

        return null;
    }

    public function puntuacionTotal(array $preguntas): float
    {
        return (float) array_sum(array_column($preguntas, 'puntuacion'));
    }

    /** Las preguntas solo se pueden cambiar mientras ningún alumno haya empezado el examen. */
    public function preguntasEditables(array $examen): bool
    {
        return (int) $examen['num_intentos'] === 0;
    }

    /** Crea ($id = null) o actualiza una pregunta con sus opciones. Devuelve [ok, mensaje]. */
    public function guardarPregunta(int $examenId, ?int $id, array $datos): array
    {
        if (!$this->esAdmin()) {
            return [false, 'No tienes permisos para editar preguntas.'];
        }

        $examen = $this->obtenerExamen($examenId);
        if (!$examen) {
            return [false, 'El examen no existe.'];
        }

        if (!$this->preguntasEditables($examen)) {
            return [false, 'No se pueden modificar las preguntas: hay estudiantes que ya han empezado el examen.'];
        }

        if ($id !== null) {
            $actual = $this->obtenerPregunta($id);
            if (!$actual || (int) $actual['examen_id'] !== $examenId) {
                return [false, 'La pregunta no existe.'];
            }
        }

        if (!$this->textoValido($datos)) {
            return [false, 'El texto contiene caracteres no válidos.'];
        }

        $tipo = $datos['tipo'] ?? '';
        if (!array_key_exists($tipo, self::TIPOS_PREGUNTA)) {
            return [false, 'El tipo de pregunta no es válido.'];
        }

        $enunciado = Html::limpiar((string) ($datos['enunciado'] ?? ''));
        if ($enunciado === '') {
            return [false, 'El enunciado de la pregunta es obligatorio.'];
        }

        $puntuacion = str_replace(',', '.', trim((string) ($datos['puntuacion'] ?? '1')));
        if (!is_numeric($puntuacion) || (float) $puntuacion <= 0 || (float) $puntuacion > 100) {
            return [false, 'La puntuación debe ser un número mayor que 0 y como máximo 100.'];
        }
        $puntuacion = round((float) $puntuacion, 2);

        $esperada = null;
        $permiteCodigo = 0;
        $lenguaje = null;
        $opciones = [];

        if ($tipo === 'test') {
            $correcta = (string) ($datos['correcta'] ?? '');
            foreach ((array) ($datos['opciones'] ?? []) as $clave => $texto) {
                $texto = trim((string) $texto);
                if ($texto === '') {
                    continue;
                }
                if (mb_strlen($texto) > 1000) {
                    return [false, 'Cada opción puede tener como máximo 1000 caracteres.'];
                }
                $opciones[] = ['texto' => $texto, 'correcta' => (string) $clave === $correcta ? 1 : 0];
            }

            if (count($opciones) < 2) {
                return [false, 'Una pregunta tipo test necesita al menos dos opciones.'];
            }

            if (array_sum(array_column($opciones, 'correcta')) !== 1) {
                return [false, 'Marca cuál es la opción correcta (debe tener texto).'];
            }
        } elseif ($tipo === 'corta') {
            $lineas = array_values(array_unique(array_filter(array_map(
                'trim',
                preg_split('/\R/u', (string) ($datos['respuestas_validas'] ?? ''))
            ), fn($l) => $l !== '')));

            if (!$lineas) {
                return [false, 'Indica al menos una respuesta válida.'];
            }
            $esperada = implode("\n", $lineas);
        } else {
            $esperada = Html::limpiar((string) ($datos['guia'] ?? '')) ?: null;
            $permiteCodigo = empty($datos['permite_codigo']) ? 0 : 1;
            if ($permiteCodigo) {
                $lenguaje = array_key_exists($datos['lenguaje_codigo'] ?? '', Html::LENGUAJES)
                    ? $datos['lenguaje_codigo']
                    : 'plaintext';
            }
        }

        $db = $this->db();
        $db->begin_transaction();

        try {
            if ($id !== null) {
                $this->ejecutar(
                    'UPDATE preguntas
                     SET tipo = ?, enunciado = ?, puntuacion = ?, respuesta_esperada = ?, permite_codigo = ?, lenguaje_codigo = ?
                     WHERE id = ?',
                    'ssdsisi',
                    [$tipo, $enunciado, $puntuacion, $esperada, $permiteCodigo, $lenguaje, $id]
                );
            } else {
                $id = (int) $this->ejecutar(
                    'INSERT INTO preguntas (examen_id, tipo, orden, enunciado, puntuacion, respuesta_esperada, permite_codigo, lenguaje_codigo)
                     SELECT ?, ?, COALESCE(MAX(orden), 0) + 1, ?, ?, ?, ?, ? FROM preguntas WHERE examen_id = ?',
                    'issdsisi',
                    [$examenId, $tipo, $enunciado, $puntuacion, $esperada, $permiteCodigo, $lenguaje, $examenId]
                )->insert_id;
            }

            $this->ejecutar('DELETE FROM opciones WHERE pregunta_id = ?', 'i', [$id]);

            foreach ($opciones as $orden => $opcion) {
                $this->ejecutar(
                    'INSERT INTO opciones (pregunta_id, orden, texto, es_correcta) VALUES (?, ?, ?, ?)',
                    'iisi',
                    [$id, $orden + 1, $opcion['texto'], $opcion['correcta']]
                );
            }

            $db->commit();
        } catch (RuntimeException $e) {
            $db->rollback();
            return [false, 'No se pudo guardar la pregunta.'];
        }

        return [true, 'Pregunta guardada correctamente.'];
    }

    public function eliminarPregunta(int $id): array
    {
        if (!$this->esAdmin()) {
            return [false, 'No tienes permisos para eliminar preguntas.'];
        }

        $pregunta = $this->obtenerPregunta($id);
        if (!$pregunta) {
            return [false, 'La pregunta no existe.'];
        }

        $examen = $this->obtenerExamen((int) $pregunta['examen_id']);
        if (!$this->preguntasEditables($examen)) {
            return [false, 'No se pueden eliminar preguntas: hay estudiantes que ya han empezado el examen.'];
        }

        if ($examen['estado'] === 'publicado' && (int) $examen['num_preguntas'] === 1) {
            return [false, 'No se puede eliminar la única pregunta de un examen publicado.'];
        }

        try {
            $this->ejecutar('DELETE FROM preguntas WHERE id = ?', 'i', [$id]);
            $this->renumerarPreguntas((int) $pregunta['examen_id']);
        } catch (RuntimeException $e) {
            return [false, 'No se pudo eliminar la pregunta.'];
        }

        return [true, 'Pregunta eliminada.'];
    }

    /** Sube o baja una pregunta una posición. */
    public function moverPregunta(int $id, string $direccion): array
    {
        if (!$this->esAdmin()) {
            return [false, 'No tienes permisos para ordenar preguntas.'];
        }

        $pregunta = $this->obtenerPregunta($id);
        if (!$pregunta) {
            return [false, 'La pregunta no existe.'];
        }

        $ids = array_map('intval', array_column($this->obtenerPreguntas((int) $pregunta['examen_id']), 'id'));
        $pos = array_search($id, $ids, true);
        $destino = $direccion === 'subir' ? $pos - 1 : $pos + 1;

        if ($destino < 0 || $destino >= count($ids)) {
            return [true, ''];
        }

        [$ids[$pos], $ids[$destino]] = [$ids[$destino], $ids[$pos]];

        try {
            $this->guardarOrden($ids);
        } catch (RuntimeException $e) {
            return [false, 'No se pudo cambiar el orden.'];
        }

        return [true, ''];
    }

    private function renumerarPreguntas(int $examenId): void
    {
        $this->guardarOrden(array_map('intval', array_column($this->obtenerPreguntas($examenId), 'id')));
    }

    private function guardarOrden(array $ids): void
    {
        foreach ($ids as $orden => $id) {
            $this->ejecutar('UPDATE preguntas SET orden = ? WHERE id = ?', 'ii', [$orden + 1, $id]);
        }
    }

    // ── Exámenes del alumno ────────────────────────────────────────────────────

    /** Exámenes publicados que tiene asignados y los que ya ha empezado, con el estado de su intento. */
    public function obtenerExamenesAlumno(): array
    {
        $usuarioId = $this->usuarioActualId();

        return $this->ejecutar(
            "SELECT e.id, e.titulo, e.grado, e.estado, e.duracion_minutos, m.nombre AS modulo,
                    (SELECT COUNT(*) FROM preguntas p WHERE p.examen_id = e.id) AS num_preguntas,
                    (SELECT COALESCE(SUM(p.puntuacion), 0) FROM preguntas p WHERE p.examen_id = e.id) AS puntuacion_total,
                    i.id AS intento_id, i.iniciado, i.entregado, i.nota
             FROM examenes e
             JOIN modulos m ON m.id = e.modulo_id
             LEFT JOIN intentos i ON i.examen_id = e.id AND i.usuario_id = ?
             WHERE (e.estado = 'publicado' AND " . self::SQL_ASIGNADO . ") OR i.id IS NOT NULL
             ORDER BY (i.entregado IS NULL) DESC, e.creado DESC",
            'ii',
            [$usuarioId, $usuarioId]
        )->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /** Intento de un alumno (por defecto, el actual) en un examen, con los segundos que le quedan (NULL = sin límite). */
    public function obtenerIntento(int $examenId, ?int $usuarioId = null): ?array
    {
        $intento = $this->ejecutar(
            'SELECT i.*,
                    CASE WHEN e.duracion_minutos IS NULL THEN NULL
                         ELSE TIMESTAMPDIFF(SECOND, NOW(), COALESCE(i.reabierto, i.iniciado) + INTERVAL e.duracion_minutos MINUTE)
                    END AS segundos_restantes
             FROM intentos i
             JOIN examenes e ON e.id = i.examen_id
             WHERE i.examen_id = ? AND i.usuario_id = ?
             LIMIT 1',
            'ii',
            [$examenId, $usuarioId ?? $this->usuarioActualId()]
        )->get_result()->fetch_assoc();

        if (!$intento) {
            return null;
        }

        $intento['segundos_restantes'] = $intento['segundos_restantes'] === null ? null : (int) $intento['segundos_restantes'];

        return $intento;
    }

    public function empezarIntento(int $examenId): array
    {
        $examen = $this->obtenerExamen($examenId);

        if (!$examen || $examen['estado'] !== 'publicado' || (int) $examen['num_preguntas'] === 0
            || !$this->examenAsignadoA($examenId, (int) $this->usuarioActualId())) {
            return [false, 'Este examen no está disponible.'];
        }

        try {
            $this->ejecutar(
                'INSERT IGNORE INTO intentos (examen_id, usuario_id) VALUES (?, ?)',
                'ii',
                [$examenId, $this->usuarioActualId()]
            );
        } catch (RuntimeException $e) {
            return [false, 'No se pudo empezar el examen.'];
        }

        return [true, ''];
    }

    /**
     * Si el intento sigue abierto pero ya no se puede continuar (tiempo agotado o examen
     * cerrado), lo entrega con lo que hubiera guardado. Devuelve el intento actualizado.
     */
    public function cerrarIntentoSiCaducado(array $examen, array $intento): array
    {
        if ($intento['entregado'] !== null) {
            return $intento;
        }

        $sinTiempo = $intento['segundos_restantes'] !== null && $intento['segundos_restantes'] < -self::GRACIA_SEGUNDOS;
        // Una entrega reabierta por el profesor se puede terminar aunque el examen ya no esté publicado
        $examenNoDisponible = $examen['estado'] !== 'publicado' && $intento['reabierto'] === null;

        if ($sinTiempo || $examenNoDisponible) {
            $this->finalizarIntento($intento, $this->obtenerPreguntas((int) $examen['id']));
            return $this->obtenerIntento((int) $examen['id']);
        }

        return $intento;
    }

    /** Guarda las respuestas del alumno y, si se pide (o se acabó el tiempo), entrega el examen. */
    public function guardarRespuestas(int $examenId, array $datos, bool $entregar): array
    {
        $examen = $this->obtenerExamen($examenId);
        $intento = $examen ? $this->obtenerIntento($examenId) : null;

        if (!$examen || !$intento) {
            return [false, 'No has empezado este examen.'];
        }

        if ($intento['entregado'] !== null) {
            return [false, 'Ya has entregado este examen.'];
        }

        $intento = $this->cerrarIntentoSiCaducado($examen, $intento);
        if ($intento['entregado'] !== null) {
            return [false, 'El tiempo del examen había terminado. Se ha entregado con las respuestas guardadas anteriormente.'];
        }

        if (!$this->textoValido($datos)) {
            return [false, 'Alguna respuesta contiene caracteres no válidos. Revísalas y vuelve a guardar.'];
        }

        $preguntas = $this->obtenerPreguntas($examenId);
        $enviadas = (array) ($datos['respuestas'] ?? []);

        try {
            foreach ($preguntas as $pregunta) {
                $valor = $enviadas[$pregunta['id']] ?? null;
                $opcionId = null;
                $texto = null;

                if ($pregunta['tipo'] === 'test') {
                    $ids = array_map('intval', array_column($pregunta['opciones'], 'id'));
                    $opcionId = in_array((int) $valor, $ids, true) ? (int) $valor : null;
                } elseif ($pregunta['tipo'] === 'corta') {
                    $texto = mb_substr(trim((string) $valor), 0, 1000);
                    $texto = $texto === '' ? null : $texto;
                } else {
                    $texto = Html::limpiar((string) $valor) ?: null;
                }

                $this->ejecutar(
                    'INSERT INTO respuestas (intento_id, pregunta_id, opcion_id, texto) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE opcion_id = VALUES(opcion_id), texto = VALUES(texto)',
                    'iiis',
                    [(int) $intento['id'], (int) $pregunta['id'], $opcionId, $texto]
                );
            }
        } catch (RuntimeException $e) {
            return [false, 'No se pudieron guardar las respuestas. Inténtalo de nuevo.'];
        }

        $tiempoAgotado = $intento['segundos_restantes'] !== null && $intento['segundos_restantes'] <= 0;

        if ($entregar || $tiempoAgotado) {
            $this->finalizarIntento($intento, $preguntas);
            return [true, $tiempoAgotado && !$entregar
                ? 'Se ha terminado el tiempo. Tu examen se ha entregado.'
                : 'Examen entregado. ¡Gracias!'];
        }

        return [true, 'Respuestas guardadas. Puedes seguir más tarde.'];
    }

    /** Intentos de todos los alumnos en un examen (vista del profesor). */
    public function obtenerIntentosExamen(int $examenId): array
    {
        return $this->ejecutar(
            "SELECT i.id, i.usuario_id, i.iniciado, i.entregado, i.reabierto, i.nota,
                    u.nombre, u.apellidos, u.email, u.imagen_perfil,
                    (SELECT COUNT(*) FROM eventos_intento ev
                      WHERE ev.intento_id = i.id AND ev.tipo IN (" . self::sqlLista(self::EVENTOS_INCIDENCIA) . ")) AS incidencias,
                    (SELECT COALESCE(SUM(ev.segundos), 0) FROM eventos_intento ev
                      WHERE ev.intento_id = i.id AND ev.tipo = 'vuelta') AS segundos_fuera
             FROM intentos i
             JOIN usuarios u ON u.id = i.usuario_id
             WHERE i.examen_id = ?
             ORDER BY u.apellidos, u.nombre",
            'i',
            [$examenId]
        )->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    // ── Vigilancia: actividad del navegador durante el examen ─────────────────

    /** Eventos que el navegador del alumno puede registrar, con su texto para el profesor. */
    public const EVENTOS = [
        'carga'              => 'Abre la página del examen',
        'salida_pestana'     => 'Sale a otra pestaña o minimiza el navegador',
        'salida_ventana'     => 'Sale a otra ventana o aplicación',
        'vuelta'             => 'Vuelve al examen',
        'ventana_reducida'   => 'Ventana no maximizada',
        'ventana_maximizada' => 'Vuelve a maximizar la ventana',
        'pegado'             => 'Intenta pegar texto en una respuesta (bloqueado)',
        'herramientas_atajo'    => 'Intenta abrir las herramientas de desarrollo (bloqueado)',
        'herramientas_abiertas' => 'Herramientas de desarrollo abiertas',
        'herramientas_cerradas' => 'Cierra las herramientas de desarrollo',
        'menu_contextual'       => 'Clic derecho (menú bloqueado)',
        'abandono'           => 'Deja la página del examen (recarga, cierra o navega a otra)',
    ];

    /** Los que cuentan como incidencia en el resumen de entregas. */
    public const EVENTOS_INCIDENCIA = ['salida_pestana', 'salida_ventana', 'ventana_reducida', 'pegado', 'herramientas_atajo', 'herramientas_abiertas'];

    private const MAX_EVENTOS_PETICION = 50;
    private const MAX_EVENTOS_INTENTO = 3000;

    /**
     * Guarda los eventos que manda js/vigilancia.js para el intento en curso del alumno.
     * Cada evento trae `t` (su hora en el reloj del navegador) y la petición `ahora`
     * (la hora del navegador al enviar): la diferencia sitúa el evento en la hora del servidor
     * aunque se enviara con retraso, sin fiarse del reloj del alumno.
     */
    public function registrarEventos(int $examenId, array $eventos, float $ahoraCliente): bool
    {
        $intento = $this->obtenerIntento($examenId);

        if (!$intento || $intento['entregado'] !== null) {
            return false;
        }

        $intentoId = (int) $intento['id'];
        $yaHay = (int) $this->ejecutar(
            'SELECT COUNT(*) AS n FROM eventos_intento WHERE intento_id = ?',
            'i',
            [$intentoId]
        )->get_result()->fetch_assoc()['n'];
        $hueco = max(0, self::MAX_EVENTOS_INTENTO - $yaHay);
        $eventos = array_slice($eventos, 0, min(self::MAX_EVENTOS_PETICION, $hueco));

        foreach ($eventos as $evento) {
            $tipo = is_array($evento) ? (string) ($evento['tipo'] ?? '') : '';
            if (!isset(self::EVENTOS[$tipo])) {
                continue;
            }

            $detalle = trim((string) ($evento['detalle'] ?? ''));
            $detalle = $detalle === '' ? null : mb_substr($detalle, 0, 255);
            $segundos = isset($evento['segundos']) && is_numeric($evento['segundos'])
                ? max(0, min(86400, (int) round((float) $evento['segundos'])))
                : null;
            // Antigüedad del evento en segundos (de 0 a un día)
            $hace = is_numeric($evento['t'] ?? null)
                ? max(0, min(86400, (int) round(($ahoraCliente - (float) $evento['t']) / 1000)))
                : 0;

            $this->ejecutar(
                'INSERT INTO eventos_intento (intento_id, tipo, detalle, segundos, creado)
                 VALUES (?, ?, ?, ?, NOW() - INTERVAL ? SECOND)',
                'issii',
                [$intentoId, $tipo, $detalle, $segundos, $hace]
            );
        }

        return true;
    }

    /** Un intento con los datos del alumno, para la página de actividad del profesor. */
    public function obtenerIntentoConAlumno(int $intentoId): ?array
    {
        return $this->ejecutar(
            'SELECT i.*, u.nombre, u.apellidos, u.email, u.imagen_perfil
             FROM intentos i
             JOIN usuarios u ON u.id = i.usuario_id
             WHERE i.id = ?
             LIMIT 1',
            'i',
            [$intentoId]
        )->get_result()->fetch_assoc() ?: null;
    }

    public function obtenerEventosIntento(int $intentoId): array
    {
        return $this->ejecutar(
            'SELECT id, tipo, detalle, segundos, creado
             FROM eventos_intento
             WHERE intento_id = ?
             ORDER BY creado, id',
            'i',
            [$intentoId]
        )->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /** Duración legible: «45 s», «3 min 20 s», «1 h 5 min». */
    public static function duracion(int $segundos): string
    {
        if ($segundos < 60) {
            return $segundos . ' s';
        }
        if ($segundos < 3600) {
            $s = $segundos % 60;
            return intdiv($segundos, 60) . ' min' . ($s ? ' ' . $s . ' s' : '');
        }
        $m = intdiv($segundos % 3600, 60);
        return intdiv($segundos, 3600) . ' h' . ($m ? ' ' . $m . ' min' : '');
    }

    /** Lista SQL de literales para constantes propias (nunca para datos del usuario). */
    private static function sqlLista(array $valores): string
    {
        return implode(', ', array_map(fn($v) => "'" . preg_replace('/[^a-z_]/', '', $v) . "'", $valores));
    }

    /**
     * Reabre una entrega para que el alumno pueda seguir: conserva sus respuestas,
     * borra la nota y la corrección automática (se recalculan al volver a entregar)
     * y, si el examen tiene duración, el tiempo vuelve a contar desde ahora.
     */
    public function reabrirIntento(int $intentoId, int $examenId): array
    {
        $intento = $this->ejecutar(
            'SELECT id, entregado FROM intentos WHERE id = ? AND examen_id = ? LIMIT 1',
            'ii',
            [$intentoId, $examenId]
        )->get_result()->fetch_assoc();

        if (!$intento) {
            return [false, 'La entrega no existe.'];
        }

        if ($intento['entregado'] === null) {
            return [false, 'Ese examen ya está abierto: todavía no se ha entregado.'];
        }

        $db = $this->db();

        try {
            $db->begin_transaction();
            $this->ejecutar('UPDATE respuestas SET puntuacion = NULL WHERE intento_id = ?', 'i', [$intentoId]);
            $this->ejecutar(
                'UPDATE intentos SET entregado = NULL, nota = NULL, reabierto = NOW() WHERE id = ?',
                'i',
                [$intentoId]
            );
            $db->commit();
        } catch (RuntimeException $e) {
            $db->rollback();
            return [false, 'No se pudo reabrir el examen.'];
        }

        return [true, 'Examen reabierto. El estudiante puede seguir respondiendo y volver a entregarlo.'];
    }

    /** Datos básicos de un usuario (para cabeceras de documentos). */
    public function obtenerDatosUsuario(int $id): ?array
    {
        $usuario = $this->ejecutar(
            'SELECT id, nombre, apellidos, email, dni, rol FROM usuarios WHERE id = ? LIMIT 1',
            'i',
            [$id]
        )->get_result()->fetch_assoc();

        return $usuario ?: null;
    }

    /** Respuestas de un intento, indexadas por pregunta_id. */
    public function obtenerRespuestas(int $intentoId): array
    {
        $filas = $this->ejecutar('SELECT * FROM respuestas WHERE intento_id = ?', 'i', [$intentoId])
            ->get_result()->fetch_all(MYSQLI_ASSOC);

        return array_column($filas, null, 'pregunta_id');
    }

    /**
     * Marca el intento como entregado y corrige lo automático:
     * test (opción correcta) y respuesta corta (coincidencia sin mayúsculas, tildes ni espacios extra).
     * Las de desarrollo con contenido quedan pendientes (puntuación NULL) y la nota final también.
     */
    private function finalizarIntento(array $intento, array $preguntas): void
    {
        $respuestas = $this->obtenerRespuestas((int) $intento['id']);
        $nota = 0.0;
        $pendiente = false;

        foreach ($preguntas as $pregunta) {
            $respuesta = $respuestas[$pregunta['id']] ?? null;
            $maximo = (float) $pregunta['puntuacion'];

            if ($pregunta['tipo'] === 'test') {
                $correcta = 0;
                foreach ($pregunta['opciones'] as $opcion) {
                    if ((int) $opcion['es_correcta'] === 1) {
                        $correcta = (int) $opcion['id'];
                    }
                }
                $puntos = $respuesta && (int) $respuesta['opcion_id'] === $correcta ? $maximo : 0.0;
            } elseif ($pregunta['tipo'] === 'corta') {
                $validas = array_map([$this, 'normalizarRespuesta'], preg_split('/\R/u', (string) $pregunta['respuesta_esperada']));
                $dada = $respuesta ? $this->normalizarRespuesta((string) $respuesta['texto']) : '';
                $puntos = $dada !== '' && in_array($dada, $validas, true) ? $maximo : 0.0;
            } else {
                $tieneContenido = $respuesta && trim((string) $respuesta['texto']) !== '';
                $puntos = $tieneContenido ? null : 0.0;
            }

            $this->ejecutar(
                'INSERT INTO respuestas (intento_id, pregunta_id, puntuacion) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE puntuacion = VALUES(puntuacion)',
                'iid',
                [(int) $intento['id'], (int) $pregunta['id'], $puntos]
            );

            if ($puntos === null) {
                $pendiente = true;
            } else {
                $nota += $puntos;
            }
        }

        $this->ejecutar(
            'UPDATE intentos SET entregado = NOW(), nota = ? WHERE id = ? AND entregado IS NULL',
            'di',
            [$pendiente ? null : round($nota, 2), (int) $intento['id']]
        );
    }

    private function normalizarRespuesta(string $texto): string
    {
        $texto = mb_strtolower(trim($texto));
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'à' => 'a', 'è' => 'e', 'ò' => 'o']);

        return preg_replace('/\s+/u', ' ', $texto);
    }

    /** Comprueba que todos los textos recibidos (también en arrays) son UTF-8 válido. */
    private function textoValido(array $datos): bool
    {
        $valido = true;
        array_walk_recursive($datos, function ($valor) use (&$valido) {
            if (is_string($valor) && !mb_check_encoding($valor, 'UTF-8')) {
                $valido = false;
            }
        });

        return $valido;
    }

    /** Prepara y ejecuta una consulta; lanza RuntimeException si falla. */
    private function ejecutar(string $sql, string $tipos = '', array $parametros = []): mysqli_stmt
    {
        $stmt = $this->db()->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException('Error al preparar la consulta: ' . $this->db()->error);
        }

        if ($tipos !== '') {
            $stmt->bind_param($tipos, ...$parametros);
        }

        if (!$stmt->execute()) {
            throw new RuntimeException('Error al ejecutar la consulta: ' . $stmt->error);
        }

        return $stmt;
    }

    // ── Protección CSRF ────────────────────────────────────────────────────────

    public function tokenCsrf(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf'];
    }

    public function campoCsrf(): string
    {
        return '<input type="hidden" name="csrf" value="' . $this->tokenCsrf() . '">';
    }

    public function csrfValido(): bool
    {
        return is_string($_POST['csrf'] ?? null) && hash_equals($this->tokenCsrf(), $_POST['csrf']);
    }

    // ── Internos ───────────────────────────────────────────────────────────────

    private function validarPassword(string $pass1, string $pass2): ?string
    {
        if ($pass1 !== $pass2) {
            return 'Las contraseñas no coinciden.';
        }

        if (strlen($pass1) < 8) {
            return 'La contraseña debe tener al menos 8 caracteres.';
        }

        return null;
    }

    private function existeUsuario(int $id): bool
    {
        $stmt = $this->db()->prepare('SELECT COUNT(*) FROM usuarios WHERE id = ?');

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->bind_result($total);
        $stmt->fetch();
        $stmt->close();

        return (int) $total > 0;
    }

    private function existeValorUsuario(string $columna, string $valor): bool
    {
        if (!in_array($columna, ['email', 'dni'], true)) {
            return false;
        }

        $stmt = $this->db()->prepare("SELECT COUNT(*) FROM usuarios WHERE $columna = ?");

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('s', $valor);
        $stmt->execute();
        $stmt->bind_result($total);
        $stmt->fetch();
        $stmt->close();

        return (int) $total > 0;
    }

    private function db(): mysqli
    {
        if ($this->conn instanceof mysqli) {
            return $this->conn;
        }

        mysqli_report(MYSQLI_REPORT_OFF);
        $this->conn = new mysqli(
            $this->dbConfig['db_host'],
            $this->dbConfig['db_user'],
            $this->dbConfig['db_pass'],
            $this->dbConfig['db_name']
        );

        if ($this->conn->connect_error) {
            die('No se pudo conectar con MySQL: ' . htmlspecialchars($this->conn->connect_error, ENT_QUOTES, 'UTF-8'));
        }

        $this->conn->set_charset('utf8mb4');
        // Misma zona horaria que PHP: NOW() y CURRENT_TIMESTAMP coinciden con date()
        $this->conn->query("SET time_zone = '" . date('P') . "'");

        return $this->conn;
    }
}
