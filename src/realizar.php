<?php
// El alumno hace un examen: portada → examen en curso → respuestas entregadas
require_once 'inc/App.php';
require_once 'inc/editor.php';

$app = new App();

if (!$app->esta_logueado()) {
    header('Location: index.php');
    exit;
}

if ($app->esAdmin()) {
    header('Location: examen.php?id=' . (int) ($_GET['id'] ?? 0));
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
$examen = $app->obtenerExamen($id);
$intento = $examen ? $app->obtenerIntento($id) : null;

// Solo se ve si está publicado y asignado al estudiante (a todos o a uno de sus grupos),
// o si ya lo empezó (para terminarlo o consultar lo entregado)
$disponible = $examen && $examen['estado'] === 'publicado'
    && $app->examenAsignadoA($id, (int) $app->usuarioActualId());

if (!$examen || (!$disponible && !$intento)) {
    $_SESSION['mensaje'] = 'Este examen no está disponible.';
    header('Location: index.php');
    exit;
}

$quiereJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if (!$app->csrfValido()) {
        [$ok, $texto] = [false, 'La sesión ha caducado. Copia tus respuestas, recarga la página y vuelve a intentarlo.'];
    } elseif ($accion === 'empezar') {
        [$ok, $texto] = $app->empezarIntento($id);
    } elseif (in_array($accion, ['guardar', 'entregar'], true)) {
        [$ok, $texto] = $app->guardarRespuestas($id, $_POST, $accion === 'entregar');
    } else {
        [$ok, $texto] = [false, 'Acción no reconocida.'];
    }

    // Autoguardado en segundo plano: responde en JSON
    if ($quiereJson) {
        $intento = $app->obtenerIntento($id);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => $ok,
            'mensaje' => $texto,
            'entregado' => $intento && $intento['entregado'] !== null,
            'segundos_restantes' => $intento['segundos_restantes'] ?? null,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Al guardar o entregar (a mano), la página siguiente descarga el PDF de las respuestas
    if ($ok && in_array($accion, ['guardar', 'entregar'], true)) {
        $_SESSION['descargar_pdf'] = $id;
        $texto .= ' Se está descargando un PDF con tus respuestas para que se lo envíes al profesor.';
    }

    if ($texto !== '') {
        $_SESSION['mensaje'] = $texto;
        $_SESSION['mensaje_ok'] = $ok;
    }
    header('Location: realizar.php?id=' . $id);
    exit;
}

$mensaje = $_SESSION['mensaje'] ?? '';
$mensajeOk = $_SESSION['mensaje_ok'] ?? false;
unset($_SESSION['mensaje'], $_SESSION['mensaje_ok']);

$descargarPdf = ($_SESSION['descargar_pdf'] ?? 0) === $id;
unset($_SESSION['descargar_pdf']);
$urlPdf = 'realizar_pdf.php?id=' . $id;

if ($intento) {
    $intento = $app->cerrarIntentoSiCaducado($examen, $intento);
}

$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$numero = fn($n) => rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');
$preguntas = $app->obtenerPreguntas($id);
$total = $app->puntuacionTotal($preguntas);
$respuestas = $intento ? $app->obtenerRespuestas((int) $intento['id']) : [];
$enCurso = $intento && $intento['entregado'] === null;
// La chuleta solo se puede consultar con el examen en curso (no antes de empezar ni después de entregar)
$chuleta = $enCurso ? Html::limpiar((string) ($examen['chuleta'] ?? '')) : '';

$app->pintarCabecera($examen['titulo'], 'realizar', App::ESTILOS_CODIGO);
?>

<main class="pg examen-alumno">

    <section class="examenes-cabecera">
        <div>
            <p class="eyebrow"><a href="index.php">&larr; Mis ex&aacute;menes</a></p>
            <h2><?php echo $e($examen['titulo']) ?></h2>
            <p class="texto-muted">
                <?php echo $e($examen['modulo']) ?> &middot; <?php echo $e($examen['grado']) ?>
                &middot; <?php echo count($preguntas) ?> pregunta<?php echo count($preguntas) === 1 ? '' : 's' ?> &middot; <?php echo $numero($total) ?> punto<?php echo $total == 1 ? '' : 's' ?>
                &middot; <?php echo $examen['duracion_minutos'] ? (int) $examen['duracion_minutos'] . ' minutos' : 'sin l&iacute;mite de tiempo' ?>
            </p>
        </div>
    </section>

    <?php if (!empty($mensaje)): ?>
        <p class="mensaje<?php echo $mensajeOk ? ' ok' : ' error' ?>">
            <?php echo $e($mensaje) ?>
            <?php if ($descargarPdf): ?>
                Si no empieza, <a href="<?php echo $urlPdf ?>" data-descarga-automatica download>desc&aacute;rgalo aqu&iacute;</a>.
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <?php if (!empty($examen['enunciado'])): ?>
        <section class="examen-enunciado">
            <div class="contenido-rico"><?php echo Html::limpiar($examen['enunciado']) ?></div>
        </section>
    <?php endif; ?>

    <?php if (!$intento): ?>
        <!-- ── Portada ─────────────────────────────────────────────────────── -->
        <section class="portada-examen">
            <ul>
                <li>Tienes <strong>un &uacute;nico intento</strong>.</li>
                <?php if ($examen['duracion_minutos']): ?>
                    <li>Dispondr&aacute;s de <strong><?php echo (int) $examen['duracion_minutos'] ?> minutos</strong> desde que pulses &laquo;Empezar&raquo;. El reloj no se detiene aunque cierres la p&aacute;gina; al terminar, el examen se entrega solo.</li>
                <?php endif; ?>
                <li>Tus respuestas se guardan autom&aacute;ticamente cada minuto, y tambi&eacute;n puedes guardarlas t&uacute; y seguir m&aacute;s tarde.</li>
                <li>Una vez entregado, ya no podr&aacute;s cambiar las respuestas.</li>
                <li class="portada-examen__vigilancia">
                    Haz el examen con la <strong>ventana del navegador maximizada</strong> y sin salir de esta p&aacute;gina:
                    no abras otras pesta&ntilde;as, ventanas ni aplicaciones. <strong>Queda registrado</strong> cada vez que la p&aacute;gina
                    pierde el foco o la ventana deja de estar maximizada, y el profesor lo ver&aacute; junto a tu entrega.
                    <strong>No se puede copiar y pegar</strong> en las respuestas: tienes que escribirlas t&uacute;. Pegar est&aacute; bloqueado y cada intento queda registrado.
                    Tampoco puedes abrir las <strong>herramientas de desarrollo</strong> del navegador (F12, clic derecho &rarr; Inspeccionar&hellip;): est&aacute;n bloqueadas y cualquier intento queda registrado.
                </li>
            </ul>
            <form action="realizar.php?id=<?php echo $id ?>" method="POST"
                <?php if ($examen['duracion_minutos']): ?>data-confirmar-titulo="Empezar examen" data-confirmar-boton="Empezar" data-confirmar="Empezará a contar el tiempo (<?php echo (int) $examen['duracion_minutos'] ?> minutos). ¿Empezar ahora?"<?php endif; ?>>
                <?php echo $app->campoCsrf() ?>
                <input type="hidden" name="accion" value="empezar">
                <button type="submit" class="btn-grande">Empezar examen</button>
            </form>
        </section>

    <?php elseif ($enCurso): ?>
        <!-- ── Examen en curso ──────────────────────────────────────────────── -->
        <form action="realizar.php?id=<?php echo $id ?>" method="POST" id="form-examen" class="form-examen"
            data-segundos="<?php echo $intento['segundos_restantes'] ?? '' ?>">
            <?php echo $app->campoCsrf() ?>

            <div class="barra-examen" role="status">
                <span class="barra-examen__reloj" id="reloj" <?php echo $intento['segundos_restantes'] === null ? 'hidden' : '' ?>>
                    Tiempo restante: <strong id="reloj-valor">--:--</strong>
                </span>
                <span class="barra-examen__estado" id="estado-guardado" aria-live="polite"></span>
                <span class="barra-examen__botones">
                    <button type="submit" name="accion" value="guardar" class="btn-secundario">Guardar</button>
                    <button type="submit" name="accion" value="entregar" id="btn-entregar">Entregar examen</button>
                </span>
            </div>

            <p class="recordatorio-vigilancia">
                Mant&eacute;n la ventana maximizada y no salgas de esta p&aacute;gina: no abras las herramientas de desarrollo. No se puede pegar texto en las respuestas. Las salidas, los cambios de tama&ntilde;o y los intentos de pegar o de abrir las herramientas quedan registrados.
            </p>

            <?php if ($intento['reabierto'] !== null): ?>
                <p class="mensaje aviso">
                    El profesor ha reabierto este examen. Tus respuestas anteriores siguen aqu&iacute;:
                    rev&iacute;salas y vuelve a entregarlo cuando termines.
                </p>
            <?php endif; ?>

            <ol class="lista-preguntas">
                <?php foreach ($preguntas as $i => $pregunta): ?>
                    <?php
                    $pid = (int) $pregunta['id'];
                    $respuesta = $respuestas[$pid] ?? null;
                    $nombre = 'respuestas[' . $pid . ']';
                    ?>
                    <li class="pregunta-tarjeta" id="pregunta-<?php echo $pid ?>">
                        <div class="pregunta-tarjeta__cabecera">
                            <span class="pregunta-numero"><?php echo $i + 1 ?></span>
                            <span class="tipo tipo--<?php echo $e($pregunta['tipo']) ?>"><?php echo $e(App::TIPOS_PREGUNTA[$pregunta['tipo']]) ?></span>
                            <span class="pregunta-puntos"><?php echo $numero($pregunta['puntuacion']) ?> pt<?php echo (float) $pregunta['puntuacion'] == 1 ? '' : 's' ?></span>
                        </div>

                        <div class="contenido-rico" id="enunciado-<?php echo $pid ?>"><?php echo Html::limpiar($pregunta['enunciado']) ?></div>

                        <?php if ($pregunta['tipo'] === 'test'): ?>
                            <fieldset class="opciones-alumno" aria-labelledby="enunciado-<?php echo $pid ?>">
                                <?php foreach ($pregunta['opciones'] as $opcion): ?>
                                    <label class="opcion-alumno">
                                        <input type="radio" name="<?php echo $nombre ?>" value="<?php echo (int) $opcion['id'] ?>"
                                            <?php echo $respuesta && (int) $respuesta['opcion_id'] === (int) $opcion['id'] ? 'checked' : '' ?>>
                                        <span><?php echo $e($opcion['texto']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>
                        <?php elseif ($pregunta['tipo'] === 'corta'): ?>
                            <input type="text" class="respuesta-corta" name="<?php echo $nombre ?>" maxlength="1000"
                                value="<?php echo $e($respuesta['texto'] ?? '') ?>"
                                aria-labelledby="enunciado-<?php echo $pid ?>" autocomplete="off" spellcheck="false">
                        <?php else: ?>
                            <?php pintarEditor(
                                $nombre,
                                Html::limpiar((string) ($respuesta['texto'] ?? '')),
                                '',
                                (int) $pregunta['permite_codigo'] === 1,
                                $pregunta['lenguaje_codigo'],
                                320
                            ); ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>

            <div class="pie-examen">
                <button type="submit" name="accion" value="guardar" class="btn-secundario">Guardar y seguir m&aacute;s tarde</button>
                <button type="submit" name="accion" value="entregar">Entregar examen</button>
            </div>
        </form>

    <?php else: ?>
        <!-- ── Entregado ────────────────────────────────────────────────────── -->
        <section class="resultado-examen">
            <p>
                Entregaste este examen el <strong><?php echo $e(date('d/m/Y \a \l\a\s H:i', strtotime($intento['entregado']))) ?></strong>.
            </p>
            <p class="resultado-examen__nota">
                <?php if ($intento['nota'] !== null): ?>
                    Nota: <strong><?php echo $numero($intento['nota']) ?></strong> / <?php echo $numero($total) ?>
                <?php else: ?>
                    Pendiente de correcci&oacute;n
                <?php endif; ?>
            </p>
            <p class="resultado-examen__pdf">
                <a href="<?php echo $urlPdf ?>" class="btn-enlace" download>Descargar PDF de mis respuestas</a>
            </p>
        </section>

        <h3 class="titulo-seccion">Tus respuestas</h3>
        <ol class="lista-preguntas">
            <?php foreach ($preguntas as $i => $pregunta): ?>
                <?php $respuesta = $respuestas[(int) $pregunta['id']] ?? null; ?>
                <li class="pregunta-tarjeta">
                    <div class="pregunta-tarjeta__cabecera">
                        <span class="pregunta-numero"><?php echo $i + 1 ?></span>
                        <span class="tipo tipo--<?php echo $e($pregunta['tipo']) ?>"><?php echo $e(App::TIPOS_PREGUNTA[$pregunta['tipo']]) ?></span>
                        <span class="pregunta-puntos"><?php echo $numero($pregunta['puntuacion']) ?> pt<?php echo (float) $pregunta['puntuacion'] == 1 ? '' : 's' ?></span>
                    </div>

                    <div class="contenido-rico"><?php echo Html::limpiar($pregunta['enunciado']) ?></div>

                    <div class="respuesta-entregada">
                        <?php if ($pregunta['tipo'] === 'test'): ?>
                            <?php
                            $elegida = null;
                            foreach ($pregunta['opciones'] as $opcion) {
                                if ($respuesta && (int) $respuesta['opcion_id'] === (int) $opcion['id']) {
                                    $elegida = $opcion['texto'];
                                }
                            }
                            ?>
                            <?php echo $elegida !== null ? $e($elegida) : '<em class="sin-respuesta">Sin responder</em>' ?>
                        <?php elseif ($pregunta['tipo'] === 'corta'): ?>
                            <?php echo trim((string) ($respuesta['texto'] ?? '')) !== '' ? $e($respuesta['texto']) : '<em class="sin-respuesta">Sin responder</em>' ?>
                        <?php else: ?>
                            <?php $html = Html::limpiar((string) ($respuesta['texto'] ?? '')); ?>
                            <?php echo $html !== '' ? '<div class="contenido-rico">' . $html . '</div>' : '<em class="sin-respuesta">Sin responder</em>' ?>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>

</main>

<?php if ($chuleta !== ''): ?>
    <!-- ── Chuleta: pestaña azul a la derecha que despliega una columna lateral ── -->
    <aside class="chuleta" id="chuleta" aria-label="Chuleta">
        <button type="button" class="chuleta__pestana" id="chuleta-pestana"
            aria-expanded="false" aria-controls="chuleta-panel" title="Abrir la chuleta">
            <?php echo App::icono('chuleta') ?>
            <span>Chuleta</span>
        </button>
        <div class="chuleta__panel" id="chuleta-panel" hidden>
            <div class="chuleta__cabecera">
                <h2>Chuleta</h2>
                <button type="button" class="chuleta__cerrar" id="chuleta-cerrar" title="Cerrar la chuleta" aria-label="Cerrar la chuleta">&times;</button>
            </div>
            <div class="chuleta__contenido contenido-rico"><?php echo $chuleta ?></div>
        </div>
    </aside>
<?php endif; ?>

<?php
$app->pintarPie(array_merge(
    $enCurso ? array_merge(App::SCRIPTS_EDITOR, App::SCRIPTS_CODIGO, ['js/examen-alumno.js', 'js/vigilancia.js']) : App::SCRIPTS_CODIGO,
    $chuleta !== '' ? ['js/chuleta.js'] : [],
    $descargarPdf ? ['js/descarga-pdf.js'] : []
));
