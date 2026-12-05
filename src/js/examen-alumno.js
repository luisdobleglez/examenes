// Examen en curso: cuenta atrás, autoguardado, aviso de cambios sin guardar y entrega.
(() => {
  const form = document.getElementById("form-examen");
  if (!form) return;

  const AUTOGUARDADO_MS = 60 * 1000;
  const reloj = document.getElementById("reloj");
  const relojValor = document.getElementById("reloj-valor");
  const estado = document.getElementById("estado-guardado");
  const botonEntregar = document.getElementById("btn-entregar");

  let segundos = form.dataset.segundos === "" ? null : Number(form.dataset.segundos);
  let finTiempo = segundos === null ? null : Date.now() + segundos * 1000;
  let cambiosSinGuardar = false;
  let enviando = false;
  let entregaAutomatica = false;

  // ── Cambios sin guardar ────────────────────────────────────────────────────
  form.addEventListener("input", () => marcarCambios(true));
  form.addEventListener("change", () => marcarCambios(true));

  function marcarCambios(valor) {
    cambiosSinGuardar = valor;
    if (valor) mostrarEstado("Cambios sin guardar");
  }

  window.addEventListener("beforeunload", (e) => {
    if (cambiosSinGuardar && !enviando) {
      e.preventDefault();
      e.returnValue = "";
    }
  });

  // ── Envío normal (Guardar / Entregar) ──────────────────────────────────────
  // Entregar pide confirmación con el diálogo propio (js/confirmar.js): se detiene el envío
  // y, si el alumno acepta, se vuelve a enviar con el mismo botón.
  let entregaConfirmada = false;

  form.addEventListener("submit", (e) => {
    const entregar = e.submitter?.value === "entregar";
    if (entregar && !entregaAutomatica && !entregaConfirmada) {
      e.preventDefault();
      const boton = e.submitter;
      const sinResponder = contarSinResponder();
      const aviso = sinResponder > 0
        ? `Tienes ${sinResponder} pregunta${sinResponder === 1 ? "" : "s"} sin responder. `
        : "";
      Dialogo.confirmar(aviso + "Una vez entregado no podrás cambiar las respuestas. ¿Entregar el examen?", {
        titulo: "Entregar examen",
        aceptar: "Entregar",
        cancelar: "Seguir con el examen",
      }).then((ok) => {
        if (!ok || enviando) return;
        entregaConfirmada = true;
        form.requestSubmit(boton);
      });
      return;
    }
    if (window.tinymce) tinymce.triggerSave();
    enviando = true;
  });

  function contarSinResponder() {
    if (window.tinymce) tinymce.triggerSave();
    let vacias = 0;
    form.querySelectorAll(".pregunta-tarjeta").forEach((tarjeta) => {
      const radios = tarjeta.querySelectorAll('input[type="radio"]');
      const texto = tarjeta.querySelector('input[type="text"], textarea');
      if (radios.length) {
        if (![...radios].some((r) => r.checked)) vacias++;
      } else if (texto) {
        const valor = texto.tagName === "TEXTAREA"
          ? texto.value.replace(/<[^>]*>/g, "").replace(/&nbsp;/g, " ").trim()
          : texto.value.trim();
        if (valor === "") vacias++;
      }
    });
    return vacias;
  }

  // ── Autoguardado en segundo plano ──────────────────────────────────────────
  async function autoguardar() {
    if (enviando) return;
    if (window.tinymce) tinymce.triggerSave();

    const datos = new FormData(form);
    datos.set("accion", "guardar");
    mostrarEstado("Guardando…");

    try {
      const respuesta = await fetch(form.action, {
        method: "POST",
        body: datos,
        headers: { Accept: "application/json" },
        credentials: "same-origin",
      });
      const json = await respuesta.json();

      if (json.entregado) {
        // El servidor lo dio por entregado (tiempo agotado o examen cerrado)
        enviando = true;
        window.location.reload();
        return;
      }

      if (json.segundos_restantes !== null && json.segundos_restantes !== undefined) {
        finTiempo = Date.now() + json.segundos_restantes * 1000;
      }

      if (json.ok) {
        marcarCambios(false);
        mostrarEstado("Guardado a las " + new Date().toLocaleTimeString("es-ES", { hour: "2-digit", minute: "2-digit" }));
      } else {
        mostrarEstado(json.mensaje || "No se pudo guardar", true);
      }
    } catch {
      mostrarEstado("Sin conexión: no se pudo guardar. Se reintentará.", true);
    }
  }

  setInterval(() => {
    if (cambiosSinGuardar) autoguardar();
  }, AUTOGUARDADO_MS);

  function mostrarEstado(texto, error = false) {
    estado.textContent = texto;
    estado.classList.toggle("error", error);
  }

  // ── Cuenta atrás ───────────────────────────────────────────────────────────
  if (finTiempo !== null) {
    const pintar = () => {
      const restante = Math.max(0, Math.round((finTiempo - Date.now()) / 1000));
      const h = Math.floor(restante / 3600);
      const m = Math.floor((restante % 3600) / 60);
      const s = restante % 60;
      relojValor.textContent = (h ? h + ":" + String(m).padStart(2, "0") : m) + ":" + String(s).padStart(2, "0");
      reloj.classList.toggle("aviso", restante <= 300);
      reloj.classList.toggle("urgente", restante <= 60);

      if (restante === 0 && !enviando) {
        clearInterval(temporizador);
        entregaAutomatica = true;
        mostrarEstado("Se ha terminado el tiempo. Entregando…");
        form.requestSubmit(botonEntregar);
      }
    };
    const temporizador = setInterval(pintar, 1000);
    pintar();
  }
})();
