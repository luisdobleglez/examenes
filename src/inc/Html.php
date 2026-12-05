<?php
/**
 * Saneado del "HTML básico" que se guarda en enunciados y respuestas
 * (lo genera TinyMCE, pero nunca hay que fiarse de lo que llega del navegador).
 *
 * Solo sobreviven: <p> <br> <h1> <h2> <h3> <strong> <em> <ul> <ol> <li>,
 * <a href> (http, https y mailto), <code> en línea y bloques de código
 * con el formato de TinyMCE: <pre class="language-xxx"><code>…</code></pre>.
 * Cualquier otra etiqueta se desenvuelve (se conserva su texto) y las peligrosas
 * (script, style, iframe…) se eliminan con su contenido. Ningún otro atributo sobrevive.
 */
final class Html
{
    private const PERMITIDAS = ['p', 'br', 'h1', 'h2', 'h3', 'strong', 'em', 'ul', 'ol', 'li'];

    private const ALIAS = ['b' => 'strong', 'i' => 'em', 'div' => 'p'];

    private const ELIMINAR = [
        'script', 'style', 'iframe', 'object', 'embed', 'head', 'title', 'meta', 'link',
        'template', 'svg', 'math', 'form', 'input', 'textarea', 'select', 'button', 'noscript',
    ];

    private const ESQUEMAS_ENLACE = ['http', 'https', 'mailto'];

    /** Lenguajes de los bloques de código (clave = clase language-xxx, válida en Prism y highlight.js). */
    public const LENGUAJES = [
        'html' => 'HTML',
        'xml' => 'XML',
        'css' => 'CSS',
        'javascript' => 'JavaScript',
        'json' => 'JSON',
        'php' => 'PHP',
        'java' => 'Java',
        'csharp' => 'C#',
        'kotlin' => 'Kotlin',
        'sql' => 'SQL',
        'plaintext' => 'Texto plano',
    ];

    public static function limpiar(string $html): string
    {
        // Saltos de línea normalizados (TinyMCE envía \r\n y DOMDocument guardaría &#13;)
        $html = trim(str_replace(["\r\n", "\r"], "\n", $html));
        if ($html === '' || !mb_check_encoding($html, 'UTF-8')) {
            return '';
        }

        $entrada = new DOMDocument();
        $previo = libxml_use_internal_errors(true);
        $entrada->loadHTML(
            '<?xml encoding="UTF-8"><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        $raizEntrada = $entrada->getElementsByTagName('div')->item(0);
        if (!$raizEntrada) {
            return '';
        }

        $salida = new DOMDocument('1.0', 'UTF-8');
        $raiz = $salida->createElement('div');
        $salida->appendChild($raiz);

        self::copiar($raizEntrada, $raiz, $salida);

        $resultado = '';
        foreach ($raiz->childNodes as $nodo) {
            $resultado .= $salida->saveHTML($nodo);
        }

        // Si no queda texto ni código, se considera vacío
        $soloTexto = trim(str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($resultado), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($soloTexto === '' && !str_contains($resultado, '<pre')) {
            return '';
        }

        return trim($resultado);
    }

    private static function copiar(DOMNode $origen, DOMNode $destino, DOMDocument $doc): void
    {
        foreach (iterator_to_array($origen->childNodes) as $nodo) {
            if ($nodo instanceof DOMText) {
                $destino->appendChild($doc->createTextNode($nodo->textContent));
                continue;
            }

            if (!$nodo instanceof DOMElement) {
                continue; // comentarios, instrucciones de proceso…
            }

            $nombre = strtolower($nodo->nodeName);
            $nombre = self::ALIAS[$nombre] ?? $nombre;

            if (in_array($nombre, self::ELIMINAR, true)) {
                continue;
            }

            if ($nombre === 'pre') {
                $destino->appendChild(self::bloqueCodigo($nodo, $doc));
                continue;
            }

            if ($nombre === 'code') {
                $codigo = $doc->createElement('code');
                $codigo->appendChild($doc->createTextNode(self::textoPlano($nodo)));
                $destino->appendChild($codigo);
                continue;
            }

            if ($nombre === 'a') {
                $href = self::enlaceSeguro($nodo->getAttribute('href'));
                if ($href === null) {
                    self::copiar($nodo, $destino, $doc);
                    continue;
                }
                $enlace = $doc->createElement('a');
                $enlace->setAttribute('href', $href);
                $enlace->setAttribute('target', '_blank');
                $enlace->setAttribute('rel', 'noopener noreferrer');
                $destino->appendChild($enlace);
                self::copiar($nodo, $enlace, $doc);
                continue;
            }

            // Un <div> convertido en <p> dentro de un bloque de texto: se aplana con un salto
            if ($nombre === 'p' && in_array(strtolower($destino->nodeName), ['p', 'li', 'h1', 'h2', 'h3'], true)) {
                if ($destino->hasChildNodes()) {
                    $destino->appendChild($doc->createElement('br'));
                }
                self::copiar($nodo, $destino, $doc);
                continue;
            }

            if (in_array($nombre, self::PERMITIDAS, true)) {
                $elemento = $doc->createElement($nombre);
                $destino->appendChild($elemento);
                if ($nombre !== 'br') {
                    self::copiar($nodo, $elemento, $doc);
                }
                continue;
            }

            // Etiqueta no permitida: se conserva solo su contenido
            self::copiar($nodo, $destino, $doc);
        }
    }

    private static function enlaceSeguro(string $href): ?string
    {
        $href = trim($href);
        if ($href === '' || preg_match('/[\x00-\x1F\x7F]/', $href)) {
            return null;
        }

        $esquema = strtolower((string) parse_url($href, PHP_URL_SCHEME));

        return in_array($esquema, self::ESQUEMAS_ENLACE, true) ? $href : null;
    }

    private static function bloqueCodigo(DOMElement $pre, DOMDocument $doc): DOMElement
    {
        // TinyMCE pone la clase en <pre>; se acepta también en <code> por compatibilidad
        $clases = $pre->getAttribute('class');
        $codigoOrigen = $pre->getElementsByTagName('code')->item(0);
        if ($codigoOrigen) {
            $clases .= ' ' . $codigoOrigen->getAttribute('class');
        }

        $lenguaje = 'plaintext';
        if (preg_match('/\blanguage-([a-z0-9]+)\b/', $clases, $m) && array_key_exists($m[1], self::LENGUAJES)) {
            $lenguaje = $m[1];
        }

        $bloque = $doc->createElement('pre');
        $bloque->setAttribute('class', 'language-' . $lenguaje);
        $codigo = $doc->createElement('code');
        $codigo->appendChild($doc->createTextNode(rtrim(self::textoPlano($pre), "\n")));
        $bloque->appendChild($codigo);

        return $bloque;
    }

    /** Texto de un nodo convirtiendo <br> y bloques internos en saltos de línea. */
    private static function textoPlano(DOMNode $nodo): string
    {
        $texto = '';
        foreach ($nodo->childNodes as $hijo) {
            if ($hijo instanceof DOMText) {
                $texto .= $hijo->textContent;
            } elseif ($hijo instanceof DOMElement) {
                $nombre = strtolower($hijo->nodeName);
                if ($nombre === 'br') {
                    $texto .= "\n";
                } elseif (in_array($nombre, ['div', 'p'], true)) {
                    $texto .= ($texto !== '' && !str_ends_with($texto, "\n") ? "\n" : '') . self::textoPlano($hijo) . "\n";
                } elseif (!in_array($nombre, self::ELIMINAR, true)) {
                    $texto .= self::textoPlano($hijo);
                }
            }
        }

        return str_replace("\u{00A0}", ' ', $texto);
    }
}
