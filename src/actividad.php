<?php
// Actividad del navegador de un alumno durante un examen (vista del profesor)
require_once 'inc/App.php';

$app = new App();

if (!$app->esta_logueado() || !$app->esAdmin()) {
    header('Location: index.php');
    exit;
}

$intento = $app->obtenerIntentoConAlumno((int) ($_GET['intento'] ?? 0));
$examen = $intento ? $app->obtenerExamen((int) $intento['examen_id']) : null;

if (!$intento || !$examen) {
    $_SESSION['mensaje'] = 'No se ha encontrado esa entrega.';
    header('Location: examenes.php');
    exit;
}

$e = fn($texto) => htmlspecialchars((string) $texto, ENT_QUOTES, 'UTF-8');
$eventos = $app->obtenerEventosIntento((int) $intento['id']);
$alumno = trim($intento['apellidos'] . ', ' . $intento['nombre'], ', ');

// Resumen
$cuenta = array_count_values(array_column($eventos, 'tipo'));
$sumar = fn(string $tipo) => array_sum(array_map(
    fn($ev) => $ev['tipo'] === $tipo ? (int) $ev['segundos'] : 0,
    $eventos
));
$salidas = ($cuenta['salida_pestana'] ?? 0) + ($cuenta['salida_ventana'] ?? 0);
$segundosFuera = $sumar('vuelta');
$segundosReducida = $sumar('ventana_maximizada');
$pegados = $cuenta['pegado'] ?? 0;
$herramientas = ($cuenta['herramientas_atajo'] ?? 0) + ($cuenta['herramientas_abiertas'] ?? 0);
$segundosHerramientas = $sumar('herramientas_cerradas');
$cargas = $cuenta['carga'] ?? 0;

$app->pintarCabecera('Actividad de ' . trim($intento['nombre'] . ' ' . $intento['apellidos']), 'actividad');
?>

<main class="pg examenes-app actividad-app">

    <section class="examenes-cabecera">
        <div>
            <p class="eyebrow"><a href="examen.php?id=<?php echo (int) $examen['id'] ?>#entregas">&larr; <?php echo $e($examen['titulo']) ?></a></p>
            <div class="celda-usuario">
                <?php echo App::avatar((int) $intento['usuario_id'], $intento['imagen_perfil'], trim($intento['nombre'] . ' ' . $intento['apellidos']), 'avatar--fila') ?>
                <div>
                    <h2>Actividad de <?php echo $e($alumno) ?></h2>
                    <p class="texto-muted">
                        Empezado el <?php echo $e(date('d/m/Y \a \l\a\s H:i', strtotime($intento['iniciado']))) ?>
                        &middot;
                        <?php echo $intento['entregado'] !== null
                            ? 'entregado el ' . $e(date('d/m/Y \a \l\a\s H:i', strtotime($intento['entregado'])))
                            : 'todav&iacute;a en curso' ?>
                    </p>
                </div>
            </div>
        </div>
    </section>

    <ul class="actividad-resumen-lista">
        <li class="<?php echo $salidas ? 'alerta' : '' ?>">
            <strong><?php echo $salidas ?></strong>
            salida<?php echo $salidas === 1 ? '' : 's' ?> de la p&aacute;gina
            <?php if ($segundosFuera): ?><span><?php echo $e(App::duracion($segundosFuera)) ?> fuera en total</span><?php endif; ?>
        </li>
        <li class="<?php echo !empty($cuenta['ventana_reducida']) ? 'alerta' : '' ?>">
            <strong><?php echo $cuenta['ventana_reducida'] ?? 0 ?></strong>
            <?php echo ($cuenta['ventana_reducida'] ?? 0) === 1 ? 'vez' : 'veces' ?> sin maximizar
            <?php if ($segundosReducida): ?><span><?php echo $e(App::duracion($segundosReducida)) ?> en total</span><?php endif; ?>
        </li>
        <li class="<?php echo $pegados ? 'alerta' : '' ?>">
            <strong><?php echo $pegados ?></strong>
            <?php echo $pegados === 1 ? 'intento' : 'intentos' ?> de pegar texto
        </li>
        <li class="<?php echo $herramientas ? 'alerta' : '' ?>">
            <strong><?php echo $herramientas ?></strong>
            <?php echo $herramientas === 1 ? 'vez' : 'veces' ?> con herramientas de desarrollo
            <?php if (!empty($cuenta['herramientas_atajo'])): ?><span><?php echo (int) $cuenta['herramientas_atajo'] ?> intento<?php echo $cuenta['herramientas_atajo'] == 1 ? '' : 's' ?> de abrirlas (bloqueado<?php echo $cuenta['herramientas_atajo'] == 1 ? '' : 's' ?>)</span><?php endif; ?>
            <?php if ($segundosHerramientas): ?><span><?php echo $e(App::duracion($segundosHerramientas)) ?> abiertas</span><?php endif; ?>
        </li>
        <li>
            <strong><?php echo $cargas ?></strong>
            <?php echo $cargas === 1 ? 'vez' : 'veces' ?> que abri&oacute; el examen
        </li>
    </ul>

    <?php if (!$eventos): ?>
        <div class="examenes-vacio">
            <p>No hay actividad registrada para esta entrega.</p>
        </div>
    <?php else: ?>
        <div class="tabla-examenes-wrap">
            <table class="tabla-examenes tabla-actividad">
                <thead>
                    <tr>
                        <th scope="col">Hora</th>
                        <th scope="col">Qu&eacute; pas&oacute;</th>
                        <th scope="col">Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $diaAnterior = null; ?>
                    <?php foreach ($eventos as $evento): ?>
                        <?php
                        $marca = strtotime($evento['creado']);
                        $dia = date('d/m/Y', $marca);
                        $incidencia = in_array($evento['tipo'], App::EVENTOS_INCIDENCIA, true);
                        $detalle = (string) $evento['detalle'];
                        if ($evento['segundos'] !== null) {
                            $duracion = App::duracion((int) $evento['segundos']);
                            $prefijo = ['vuelta' => 'Estuvo fuera ', 'herramientas_cerradas' => 'Las tuvo abiertas '][$evento['tipo']] ?? 'Estuvo sin maximizar ';
                            $detalle = trim($prefijo . $duracion . ($detalle !== '' ? ' · ' . $detalle : ''));
                        }
                        ?>
                        <tr class="evento evento--<?php echo $e($evento['tipo']) ?><?php echo $incidencia ? ' evento--incidencia' : '' ?>">
                            <td class="tabla-actividad__hora">
                                <?php echo $e(date('H:i:s', $marca)) ?>
                                <?php if ($dia !== $diaAnterior): ?>
                                    <span class="examen-datos__sub"><?php echo $e($dia) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $e(App::EVENTOS[$evento['tipo']] ?? $evento['tipo']) ?></td>
                            <td class="texto-muted"><?php echo $e($detalle) ?></td>
                        </tr>
                        <?php $diaAnterior = $dia; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <p class="texto-muted nota-actividad">
        El navegador registra cuándo la página del examen pierde el foco o se oculta, cuándo la ventana deja de
        estar maximizada, los intentos de pegar texto en una respuesta (pegar está bloqueado) y los intentos de abrir las herramientas de desarrollo
        (los atajos y el clic derecho están bloqueados; si se abren desde el menú del navegador, se detectan cuando quedan acopladas a la ventana). No puede ver otros dispositivos (por ejemplo,
        un móvil), y una salida puede tener causas inocentes (una notificación, un aviso del sistema): úsalo como indicio, no como prueba.
    </p>

</main>

<?php
$app->pintarPie();
