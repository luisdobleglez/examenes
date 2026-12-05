// Diálogos propios (en lugar de window.confirm / window.alert), con el estilo de la aplicación.
// Usan <dialog> con showModal(): como los nativos, bloquean la página hasta aceptar o cancelar
// (el resto queda inerte, el foco no sale del diálogo y Esc equivale a «Cancelar»).
//
//   Dialogo.confirmar(mensaje, { titulo, aceptar, cancelar, peligro }) → Promise<boolean>
//   Dialogo.avisar(mensaje, { titulo, aceptar })                        → Promise<void>
//
// Formularios: data-confirmar="mensaje" y, opcionales, data-confirmar-titulo,
// data-confirmar-boton y data-confirmar-peligro (botón rojo para acciones destructivas).
window.Dialogo = (() => {
  let dialogo = null;

  function crear() {
    const d = document.createElement("dialog");
    d.className = "dialogo";
    d.setAttribute("aria-labelledby", "dialogo-titulo");
    d.setAttribute("aria-describedby", "dialogo-mensaje");
    d.innerHTML = `
      <form method="dialog" class="dialogo__caja">
        <h2 class="dialogo__titulo" id="dialogo-titulo"></h2>
        <p class="dialogo__mensaje" id="dialogo-mensaje"></p>
        <div class="dialogo__botones">
          <button type="submit" value="cancelar" class="btn-secundario dialogo__cancelar"></button>
          <button type="submit" value="aceptar" class="dialogo__aceptar"></button>
        </div>
      </form>`;
    document.body.append(d);
    return d;
  }

  function abrir(mensaje, { titulo, aceptar, cancelar = null, peligro = false }) {
    dialogo ??= crear();
    // Si ya hay uno abierto (p. ej. se acaba el tiempo mientras se pregunta), se da por cancelado
    if (dialogo.open) dialogo.close("cancelar");

    dialogo.querySelector(".dialogo__titulo").textContent = titulo;
    dialogo.querySelector(".dialogo__mensaje").textContent = mensaje;
    dialogo.classList.toggle("dialogo--peligro", peligro);

    const botonAceptar = dialogo.querySelector(".dialogo__aceptar");
    const botonCancelar = dialogo.querySelector(".dialogo__cancelar");
    botonAceptar.textContent = aceptar;
    botonAceptar.classList.toggle("btn-peligro-lleno", peligro);
    botonCancelar.hidden = cancelar === null;
    botonCancelar.textContent = cancelar ?? "";

    dialogo.returnValue = "";
    dialogo.showModal();
    // Lo destructivo empieza con el foco en «Cancelar», como medida de prudencia
    (peligro && cancelar !== null ? botonCancelar : botonAceptar).focus();

    return new Promise((resolver) => {
      dialogo.addEventListener("close", () => resolver(dialogo.returnValue === "aceptar"), { once: true });
    });
  }

  return {
    confirmar: (mensaje, opciones = {}) => abrir(mensaje, {
      titulo: opciones.titulo || "¿Continuar?",
      aceptar: opciones.aceptar || "Aceptar",
      cancelar: opciones.cancelar || "Cancelar",
      peligro: !!opciones.peligro,
    }),
    avisar: (mensaje, opciones = {}) => abrir(mensaje, {
      titulo: opciones.titulo || "Aviso",
      aceptar: opciones.aceptar || "Entendido",
    }).then(() => undefined),
  };
})();

// Formularios con data-confirmar: se detiene el envío, se pregunta y, si se acepta,
// se vuelve a enviar con el mismo botón (requestSubmit respeta name/value del submitter).
document.addEventListener("submit", (e) => {
  const form = e.target;
  const mensaje = form.dataset?.confirmar;
  if (!mensaje || e.defaultPrevented) return;

  if (form.dataset.confirmado === "1") {
    delete form.dataset.confirmado;
    return;
  }

  e.preventDefault();
  const boton = e.submitter;
  Dialogo.confirmar(mensaje, {
    titulo: form.dataset.confirmarTitulo,
    aceptar: form.dataset.confirmarBoton,
    peligro: "confirmarPeligro" in form.dataset,
  }).then((ok) => {
    if (!ok) return;
    form.dataset.confirmado = "1";
    form.requestSubmit(boton && boton.form === form ? boton : undefined);
  });
});
