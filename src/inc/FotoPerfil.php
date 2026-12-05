<?php
/**
 * Fotos de perfil.
 *
 * Nunca se guarda el fichero tal como llega: se comprueba que es una imagen de verdad,
 * se endereza según su EXIF, se recorta en cuadrado, se reduce y se vuelve a codificar
 * en WebP. Así se descartan ficheros disfrazados de imagen y se eliminan los metadatos
 * (ubicación GPS, modelo de cámara…).
 *
 * Se guardan fuera de la raíz web y se sirven con avatar.php (solo a usuarios con sesión).
 */
final class FotoPerfil
{
    public const MAX_BYTES = 5 * 1024 * 1024;      // 5 MB (php.ini: upload_max_filesize = 5M)
    private const MAX_PIXELES = 40_000_000;        // evita «bombas» de descompresión
    private const LADO = 400;                      // px de la foto final (cuadrada)
    private const CALIDAD = 82;
    private const TIPOS = [
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/png' => IMAGETYPE_PNG,
        'image/webp' => IMAGETYPE_WEBP,
        'image/gif' => IMAGETYPE_GIF,
    ];

    public static function directorio(): string
    {
        // src/uploads/perfiles, igual en local que en el servidor
        return dirname(__DIR__) . '/uploads/perfiles';
    }

    /** Ruta del fichero si el nombre es uno generado por esta clase y existe; si no, null. */
    public static function ruta(?string $nombre): ?string
    {
        if ($nombre === null || !preg_match('/^[a-f0-9]{32}\.webp$/', $nombre)) {
            return null;
        }

        $ruta = self::directorio() . '/' . $nombre;

        return is_file($ruta) ? $ruta : null;
    }

    /**
     * Procesa una subida ($_FILES['foto']) y devuelve [nombre de fichero|null, error|null].
     */
    public static function guardar(array $subida): array
    {
        $error = $subida['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return [null, 'La imagen es demasiado grande: el máximo son 5 MB.'];
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($subida['tmp_name'] ?? '')) {
            return [null, 'No se ha podido subir la imagen. Inténtalo de nuevo.'];
        }
        if (filesize($subida['tmp_name']) > self::MAX_BYTES) {
            return [null, 'La imagen es demasiado grande: el máximo son 5 MB.'];
        }
        if (!extension_loaded('gd')) {
            return [null, 'El servidor no puede procesar imágenes (falta la extensión GD de PHP).'];
        }

        // Tipo real por contenido, no por la extensión ni por lo que diga el navegador
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($subida['tmp_name']);
        $info = @getimagesize($subida['tmp_name']);

        if (!isset(self::TIPOS[$mime]) || !$info || $info[2] !== self::TIPOS[$mime]) {
            return [null, 'El archivo no es una imagen válida. Usa JPG, PNG, WebP o GIF.'];
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELES) {
            return [null, 'La imagen tiene unas dimensiones demasiado grandes.'];
        }

        $origen = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($subida['tmp_name']),
            'image/png' => @imagecreatefrompng($subida['tmp_name']),
            'image/webp' => @imagecreatefromwebp($subida['tmp_name']),
            'image/gif' => @imagecreatefromgif($subida['tmp_name']),
        };

        if (!$origen) {
            return [null, 'No se ha podido leer la imagen. Prueba con otra.'];
        }

        if ($mime === 'image/jpeg') {
            $origen = self::enderezar($origen, $subida['tmp_name']);
        }

        // Recorte cuadrado centrado y reducción
        $ancho = imagesx($origen);
        $alto = imagesy($origen);
        $lado = min($ancho, $alto);
        $final = min(self::LADO, $lado);

        $destino = imagecreatetruecolor($final, $final);
        // Fondo blanco para las imágenes con transparencia
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
        imagecopyresampled(
            $destino, $origen,
            0, 0, intdiv($ancho - $lado, 2), intdiv($alto - $lado, 2),
            $final, $final, $lado, $lado
        );

        $directorio = self::directorio();
        if (!is_dir($directorio) && !@mkdir($directorio, 0775, true)) {
            return [null, 'No se ha podido guardar la imagen (carpeta de fotos no disponible).'];
        }

        $nombre = bin2hex(random_bytes(16)) . '.webp';
        $ok = imagewebp($destino, $directorio . '/' . $nombre, self::CALIDAD);

        return $ok ? [$nombre, null] : [null, 'No se ha podido guardar la imagen.'];
    }

    public static function borrar(?string $nombre): void
    {
        if ($ruta = self::ruta($nombre)) {
            @unlink($ruta);
        }
    }

    /** Aplica la orientación EXIF (las fotos del móvil suelen venir giradas). */
    private static function enderezar(GdImage $imagen, string $fichero): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($fichero) : false;
        $orientacion = (int) ($exif['Orientation'] ?? 1);

        $girada = match ($orientacion) {
            3 => imagerotate($imagen, 180, 0),
            6 => imagerotate($imagen, -90, 0),
            8 => imagerotate($imagen, 90, 0),
            default => $imagen,
        };

        return $girada ?: $imagen;
    }
}
