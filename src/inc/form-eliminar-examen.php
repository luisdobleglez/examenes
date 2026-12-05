<?php
// Botón para eliminar un examen. Necesita $app y $examen (con num_preguntas y num_intentos).
$avisoBorrado = 'Se eliminará el examen «' . $examen['titulo'] . '»';
$extras = [];
if ((int) $examen['num_preguntas'] > 0) {
    $extras[] = $examen['num_preguntas'] . ' pregunta(s)';
}
if ((int) $examen['num_intentos'] > 0) {
    $extras[] = 'las respuestas de ' . $examen['num_intentos'] . ' estudiante(s)';
}
if ($extras) {
    $avisoBorrado .= ' junto con ' . implode(' y ', $extras);
}
$avisoBorrado .= '. Esta acción no se puede deshacer. ¿Continuar?';
?>
<form action="examenes.php" method="POST" class="form-eliminar" data-confirmar-titulo="Eliminar examen" data-confirmar-boton="Eliminar" data-confirmar-peligro data-confirmar="<?php echo htmlspecialchars($avisoBorrado, ENT_QUOTES, 'UTF-8') ?>">
    <?php echo $app->campoCsrf() ?>
    <input type="hidden" name="accion" value="eliminar">
    <input type="hidden" name="id" value="<?php echo (int) $examen['id'] ?>">
    <button type="submit" class="btn-ico btn-ico--peligro" title="Eliminar"
        aria-label="Eliminar «<?php echo htmlspecialchars($examen['titulo'], ENT_QUOTES, 'UTF-8') ?>»"><?php echo App::icono('eliminar') ?></button>
</form>
