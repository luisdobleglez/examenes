<main id="acceso" class="pg">
    <section class="login-panel login-accedia">

        <p class="marca-login">Accedia</p>
        <h3 style="padding:1rem;text-align:center">Área de usuarios</h3>
        <?php if (!empty($mensaje)): ?>
            <p class="mensaje error">
                <?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endif; ?>

        <form action="index.php" method="POST" class="form-accedia">
            <input type="hidden" name="accion" value="login">

            <label class="campo-login">
                <span class="icono"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-user-icon lucide-user">
                        <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2" />
                        <circle cx="12" cy="7" r="4" />
                    </svg></span>
                <input type="text"
                    name="usuario"
                    placeholder="Email"
                    autocomplete="username"
                    required>
            </label>

            <label class="campo-login">
                <span class="icono"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-key-round-icon lucide-key-round">
                        <path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z" />
                        <circle cx="16.5" cy="7.5" r=".5" fill="currentColor" />
                    </svg></span>
                <input type="password"
                    name="contrasena"
                    placeholder="Contraseña"
                    autocomplete="current-password"
                    required>
            </label>

            <a href="https://wa.me/34669008804" class="olvide">¿Olvidaste tu contraseña?</a>

            <button type="submit" class="btn-login">
                ENTRAR
            </button>


        </form>

    </section>
</main>