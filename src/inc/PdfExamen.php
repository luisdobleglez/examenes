<?php
/**
 * PDF con las respuestas de un alumno a un examen (dompdf).
 * Todo el contenido con formato pasa otra vez por Html::limpiar antes de maquetarse.
 */
// vendor/ está dentro de la carpeta de la aplicación (src/vendor), igual en local que en el servidor
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/Html.php';

use Dompdf\Dompdf;
use Dompdf\Options;

final class PdfExamen
{
    /** Devuelve el PDF (bytes) listo para enviar al navegador. */
    public static function generar(array $examen, array $preguntas, array $respuestas, array $alumno, array $intento): string
    {
        $opciones = new Options();
        $opciones->set('defaultFont', 'DejaVu Sans');
        $opciones->set('isRemoteEnabled', false);   // nada de cargar recursos externos
        $opciones->set('isPhpEnabled', false);
        $opciones->set('chroot', realpath(__DIR__ . '/..'));
        $opciones->set('tempDir', sys_get_temp_dir());

        $dompdf = new Dompdf($opciones);
        $dompdf->setPaper('A4');
        $dompdf->loadHtml(self::html($examen, $preguntas, $respuestas, $alumno, $intento), 'UTF-8');
        $dompdf->addInfo('Title', $examen['titulo'] . ' — ' . self::nombreAlumno($alumno));
        $dompdf->render();

        // Pie de página: alumno y numeración
        $canvas = $dompdf->getCanvas();
        $fuente = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $pie = self::nombreAlumno($alumno) . ' · ' . $examen['titulo'];
        $canvas->page_text(42, 810, self::recortar($pie, 90), $fuente, 7.5, [0.4, 0.44, 0.49]);
        $canvas->page_text(500, 810, 'Página {PAGE_NUM} de {PAGE_COUNT}', $fuente, 7.5, [0.4, 0.44, 0.49]);

        return $dompdf->output();
    }

    /** Nombre de fichero seguro: examen-titulo-apellidos-nombre.pdf */
    public static function nombreFichero(array $examen, array $alumno): string
    {
        $partes = ['examen', $examen['titulo'], $alumno['apellidos'] ?? '', $alumno['nombre'] ?? ''];
        $texto = strtolower(implode('-', array_filter($partes, fn($p) => trim((string) $p) !== '')));
        $texto = strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
                                'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n']);
        $texto = trim(preg_replace('/[^a-z0-9]+/', '-', $texto), '-');

        return substr($texto, 0, 120) . '.pdf';
    }

    private static function html(array $examen, array $preguntas, array $respuestas, array $alumno, array $intento): string
    {
        $e = fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
        $numero = fn($n) => rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');
        $total = array_sum(array_column($preguntas, 'puntuacion'));
        $entregado = $intento['entregado'] !== null;

        $estado = $entregado
            ? '<span class="sello sello--ok">ENTREGADO</span> el ' . $e(date('d/m/Y \a \l\a\s H:i', strtotime($intento['entregado'])))
            : '<span class="sello sello--borrador">BORRADOR – no entregado</span> guardado el ' . $e(date('d/m/Y \a \l\a\s H:i'));

        $nota = '';
        if ($entregado) {
            $nota = $intento['nota'] !== null
                ? '<tr><th>Nota</th><td><strong>' . $numero($intento['nota']) . '</strong> / ' . $numero($total) . '</td></tr>'
                : '<tr><th>Nota</th><td>Pendiente de corrección</td></tr>';
        }

        $html = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>' . self::css() . '</style></head><body>';

        $html .= '<h1>' . $e($examen['titulo']) . '</h1>';
        $html .= '<p class="subtitulo">' . $e($examen['modulo']) . ' · ' . $e($examen['grado']) . '</p>';
        $html .= '<table class="datos">'
            . '<tr><th>Estudiante</th><td>' . $e(self::nombreAlumno($alumno)) . '</td></tr>'
            . ($alumno['email'] ? '<tr><th>Email</th><td>' . $e($alumno['email']) . '</td></tr>' : '')
            . '<tr><th>Inicio</th><td>' . $e(date('d/m/Y H:i', strtotime($intento['iniciado']))) . '</td></tr>'
            . '<tr><th>Estado</th><td>' . $estado . '</td></tr>'
            . $nota
            . '<tr><th>Preguntas</th><td>' . count($preguntas) . ' · ' . $numero($total) . ' puntos'
            . ($examen['duracion_minutos'] ? ' · ' . (int) $examen['duracion_minutos'] . ' minutos' : '') . '</td></tr>'
            . '</table>';

        if (!empty($examen['enunciado'])) {
            $html .= '<div class="enunciado contenido">' . self::contenido($examen['enunciado']) . '</div>';
        }

        foreach ($preguntas as $i => $pregunta) {
            $respuesta = $respuestas[(int) $pregunta['id']] ?? null;
            $tipo = ['test' => 'Tipo test', 'corta' => 'Respuesta corta', 'desarrollo' => 'Desarrollo'][$pregunta['tipo']] ?? $pregunta['tipo'];
            $puntos = $numero($pregunta['puntuacion']) . ((float) $pregunta['puntuacion'] == 1 ? ' punto' : ' puntos');

            $html .= '<div class="pregunta">';
            $html .= '<p class="pregunta-cabecera"><span class="num">Pregunta ' . ($i + 1) . '</span> · ' . $e($tipo) . ' · ' . $puntos . '</p>';
            $html .= '<div class="contenido">' . self::contenido($pregunta['enunciado']) . '</div>';
            $html .= '<div class="respuesta">';
            $html .= '<p class="respuesta-etiqueta">Respuesta</p>';

            if ($pregunta['tipo'] === 'test') {
                $html .= '<table class="opciones">';
                foreach ($pregunta['opciones'] as $opcion) {
                    $marcada = $respuesta && (int) $respuesta['opcion_id'] === (int) $opcion['id'];
                    $html .= '<tr class="' . ($marcada ? 'marcada' : '') . '"><td class="casilla">' . ($marcada ? '☒' : '☐') . '</td><td>' . $e($opcion['texto']) . '</td></tr>';
                }
                $html .= '</table>';
                if (!$respuesta || $respuesta['opcion_id'] === null) {
                    $html .= '<p class="sin-respuesta">Sin responder</p>';
                }
            } elseif ($pregunta['tipo'] === 'corta') {
                $texto = trim((string) ($respuesta['texto'] ?? ''));
                $html .= $texto !== '' ? '<p>' . $e($texto) . '</p>' : '<p class="sin-respuesta">Sin responder</p>';
            } else {
                $contenido = self::contenido((string) ($respuesta['texto'] ?? ''));
                $html .= $contenido !== '' ? '<div class="contenido">' . $contenido . '</div>' : '<p class="sin-respuesta">Sin responder</p>';
            }

            $html .= '</div></div>';
        }

        return $html . '</body></html>';
    }

    /** HTML saneado y adaptado a dompdf (los enlaces muestran su dirección). */
    private static function contenido(string $html): string
    {
        $limpio = Html::limpiar($html);

        return preg_replace_callback(
            '#<a href="([^"]*)"[^>]*>(.*?)</a>#s',
            fn($m) => '<a href="' . $m[1] . '">' . $m[2] . '</a> <span class="url">(' . $m[1] . ')</span>',
            $limpio
        );
    }

    private static function nombreAlumno(array $alumno): string
    {
        return trim(($alumno['nombre'] ?? '') . ' ' . ($alumno['apellidos'] ?? ''));
    }

    private static function recortar(string $texto, int $max): string
    {
        return mb_strlen($texto) > $max ? mb_substr($texto, 0, $max - 1) . '…' : $texto;
    }

    private static function css(): string
    {
        return <<<'CSS'
            @page { margin: 48px 42px 56px; }
            body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; line-height: 1.45; color: #1d252c; }
            h1 { margin: 0 0 2px; font-size: 18pt; }
            .subtitulo { margin: 0 0 12px; color: #65717d; }
            table.datos { width: 100%; margin-bottom: 16px; border-collapse: collapse; }
            table.datos th, table.datos td { padding: 4px 8px; border-bottom: 1px solid #d9e0e7; text-align: left; vertical-align: top; }
            table.datos th { width: 80px; color: #65717d; font-size: 8.5pt; font-weight: bold; text-transform: uppercase; }
            .sello { padding: 1px 6px; border-radius: 3px; font-size: 8.5pt; font-weight: bold; }
            .sello--ok { color: #167a4a; background: #e8f6ee; }
            .sello--borrador { color: #7a5200; background: #fff3d6; }
            .enunciado { margin-bottom: 16px; padding: 10px 12px; border: 1px solid #d9e0e7; border-radius: 4px; }
            .pregunta { margin-bottom: 14px; padding-top: 10px; border-top: 1px solid #d9e0e7; }
            .pregunta-cabecera { margin: 0 0 6px; color: #65717d; font-size: 8.5pt; font-weight: bold; text-transform: uppercase; }
            .num { color: #1d252c; }
            .respuesta { margin-top: 6px; padding: 8px 10px; border-left: 3px solid #246bfe; background: #f6f8fa; }
            .respuesta p { margin: 0; }
            .respuesta p.respuesta-etiqueta { margin: 0 0 5px; color: #246bfe; font-size: 8.5pt; font-weight: bold; text-transform: uppercase; }
            .sin-respuesta { color: #65717d; font-style: italic; }
            table.opciones { width: 100%; border-collapse: collapse; }
            table.opciones td { padding: 2px 4px; vertical-align: top; }
            table.opciones td.casilla { width: 16px; font-size: 11pt; }
            table.opciones tr.marcada td { font-weight: bold; }
            .contenido p { margin: 0 0 6px; }
            .contenido h1 { font-size: 14pt; margin: 8px 0 4px; }
            .contenido h2 { font-size: 12.5pt; margin: 8px 0 4px; }
            .contenido h3 { font-size: 11pt; margin: 8px 0 4px; }
            .contenido ul, .contenido ol { margin: 0 0 6px; padding-left: 18px; }
            .contenido a { color: #184ec0; }
            .url { color: #65717d; font-size: 8pt; }
            code { font-family: "DejaVu Sans Mono", monospace; font-size: 8.5pt; background: #eef2f6; padding: 0 2px; }
            pre { margin: 4px 0 8px; padding: 8px 10px; border: 1px solid #d9e0e7; border-radius: 4px; background: #f3f5f8; white-space: pre-wrap; word-wrap: break-word; }
            pre code { padding: 0; background: transparent; font-size: 8.5pt; }
        CSS;
    }
}
