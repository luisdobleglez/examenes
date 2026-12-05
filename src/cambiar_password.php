<?php
require_once 'inc/App.php';

$app = new App();

$mensaje = $_SESSION['mensaje'] ?? '';
unset($_SESSION['mensaje']);

if (!$app->esta_logueado()) {
    header('Location: index.php');
    exit;
}

$app->pintarCabecera('Cambiar contraseña', 'password');
?>

<main class="pg password-app">
    <section class="password-panel">

        <p class="eyebrow">Seguridad de la cuenta</p>
        <h2>Cambiar contrase&ntilde;a</h2>

        <?php if (!empty($mensaje)): ?>
            <p class="mensaje error">
                <?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <form action="index.php" method="POST" class="password-form">

            <input type="hidden" name="accion" value="guardar_password">

            <label>
                Nueva contrase&ntilde;a
                <input
                    type="password"
                    name="pass1"
                    placeholder="Nueva contrase&ntilde;a"
                    autocomplete="new-password"
                    required
                >
            </label>

            <label>
                Repetir contrase&ntilde;a
                <input
                    type="password"
                    name="pass2"
                    placeholder="Repetir contrase&ntilde;a"
                    autocomplete="new-password"
                    required
                >
            </label>

            <button type="submit">
                Guardar contrase&ntilde;a
            </button>

        </form>

    </section>
</main>

<?php
$app->pintarPie();
?>
