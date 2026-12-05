<?php
/**
 * Campo de texto con formato (TinyMCE).
 * La página debe cargar en el pie: App::SCRIPTS_EDITOR
 *
 * @param string      $nombre   Nombre del campo del formulario
 * @param string      $valor    HTML inicial (ya saneado con Html::limpiar)
 * @param string      $etiqueta Texto de la etiqueta visible (vacío = sin etiqueta visible)
 * @param bool        $codigo   Mostrar el botón de bloque de código
 * @param string|null $lenguaje Lenguaje que aparece primero (por defecto) en el bloque de código
 * @param int         $alto     Altura del editor en píxeles
 */
function pintarEditor(
    string $nombre,
    string $valor,
    string $etiqueta,
    bool $codigo = true,
    ?string $lenguaje = null,
    int $alto = 360
): void {
    $id = 'editor-' . preg_replace('/[^a-z0-9_-]/i', '-', $nombre);

    $lenguajes = Html::LENGUAJES;
    if ($lenguaje !== null && isset($lenguajes[$lenguaje])) {
        $lenguajes = [$lenguaje => $lenguajes[$lenguaje]] + $lenguajes;
    }
    $lenguajes = array_map(
        fn($valor, $texto) => ['text' => $texto, 'value' => $valor],
        array_keys($lenguajes),
        $lenguajes
    );
?>
    <div class="editor">
        <label class="editor-etiqueta<?php echo $etiqueta === '' ? ' visualmente-oculto' : '' ?>" for="<?php echo $id ?>">
            <?php echo htmlspecialchars($etiqueta !== '' ? $etiqueta : 'Respuesta', ENT_QUOTES, 'UTF-8') ?>
        </label>
        <textarea
            id="<?php echo $id ?>"
            name="<?php echo htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8') ?>"
            rows="10"
            data-editor
            data-codigo="<?php echo $codigo ? '1' : '0' ?>"
            data-alto="<?php echo $alto ?>"
            data-lenguajes="<?php echo htmlspecialchars(json_encode($lenguajes, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
        ><?php echo htmlspecialchars($valor, ENT_QUOTES, 'UTF-8') ?></textarea>
    </div>
<?php
}
