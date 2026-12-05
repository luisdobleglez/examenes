<?php
// Descarga en PDF las respuestas de un intento.
//   Alumno:        realizar_pdf.php?id=EXAMEN            (su propio intento)
//   Administrador: realizar_pdf.php?id=EXAMEN&usuario_id=ALUMNO
require_once 'inc/App.php';
require_once 'inc/PdfExamen.php';

$app = new App();

if (!$app->esta_logueado()) {
    header('Location: index.php');
    exit;
}

$examenId = (int) ($_GET['id'] ?? 0);
$usuarioId = $app->esAdmin() ? (int) ($_GET['usuario_id'] ?? 0) : $app->usuarioActualId();

$examen = $app->obtenerExamen($examenId);
$intento = $examen && $usuarioId ? $app->obtenerIntento($examenId, $usuarioId) : null;
$alumno = $intento ? $app->obtenerDatosUsuario($usuarioId) : null;

if (!$examen || !$intento || !$alumno) {
    http_response_code(404);
    $_SESSION['mensaje'] = 'No hay respuestas que descargar para este examen.';
    header('Location: ' . ($app->esAdmin() ? 'examenes.php' : 'index.php'));
    exit;
}

$pdf = PdfExamen::generar(
    $examen,
    $app->obtenerPreguntas($examenId),
    $app->obtenerRespuestas((int) $intento['id']),
    $alumno,
    $intento
);

$fichero = PdfExamen::nombreFichero($examen, $alumno);

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $fichero . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
echo $pdf;
