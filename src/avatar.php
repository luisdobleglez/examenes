<?php
// Sirve la foto de perfil de un usuario (las fotos están fuera de la raíz web).
// Solo para usuarios con sesión iniciada.
require_once 'inc/App.php';

$app = new App();

if (!$app->esta_logueado()) {
    http_response_code(403);
    exit;
}

$ruta = FotoPerfil::ruta($app->imagenDeUsuario((int) ($_GET['id'] ?? 0)));

if ($ruta === null) {
    http_response_code(404);
    exit;
}

// El nombre del fichero cambia con cada foto nueva: el ETag no necesita más
$etag = '"' . basename($ruta, '.webp') . '"';
session_write_close();

header('Content-Type: image/webp');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
header('ETag: ' . $etag);

if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Length: ' . filesize($ruta));
readfile($ruta);
