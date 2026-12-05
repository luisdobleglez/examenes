<?php
// Recibe los eventos de actividad del navegador que manda js/vigilancia.js
// mientras un alumno hace un examen (salidas de la ventana, ventana no maximizada, pegados…)
require_once 'inc/App.php';

$app = new App();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$responder = function (int $codigo, bool $ok) {
    http_response_code($codigo);
    echo json_encode(['ok' => $ok]);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $responder(405, false);
}

if (!$app->esta_logueado() || $app->esAdmin() || !$app->csrfValido()) {
    $responder(403, false);
}

$eventos = json_decode((string) ($_POST['eventos'] ?? ''), true);

if (!is_array($eventos) || !array_is_list($eventos)) {
    $responder(400, false);
}

$ok = $app->registrarEventos(
    (int) ($_GET['id'] ?? 0),
    $eventos,
    is_numeric($_POST['ahora'] ?? null) ? (float) $_POST['ahora'] : microtime(true) * 1000
);

$responder($ok ? 200 : 409, $ok);
