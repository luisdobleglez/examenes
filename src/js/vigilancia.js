// Vigilancia del examen en curso: registra en el servidor (vigilancia.php) cuándo el alumno
// sale de la página (otra pestaña, otra ventana u otra aplicación), cuándo la ventana deja de
// estar maximizada y cuándo pega texto en una respuesta. No bloquea nada: avisa y deja constancia.
(() => {
  const form = document.getElementById("form-examen");
  if (!form) return;

  const URL_REGISTRO = "vigilancia.php?id=" + encodeURIComponent(new URLSearchParams(location.search).get("id") || "");
  const csrf = form.querySelector('input[name="csrf"]')?.value || "";
  const MIN_SEGUNDOS_FUERA = 1;   // salidas más cortas (p. ej. clic en la barra de direcciones) no cuentan
  const TOLERANCIA_PX = 30;       // margen para considerar la ventana maximizada
  const esTactil = window.matchMedia("(pointer: coarse)").matches;

  const aviso = crearAviso();
  let pendientes = [];
  let temporizadorEnvio = null;
  let enviando = false;          // el alumno está guardando o entregando: la página se va a ir
  let dialogoPropio = false;     // window.confirm de la propia página (quita el foco, pero no es salida)

  // ── Envío de eventos ───────────────────────────────────────────────────────
  function registrar(tipo, detalle = "", segundos = null) {
    pendientes.push({ tipo, detalle, segundos, t: Date.now() });
    clearTimeout(temporizadorEnvio);
    temporizadorEnvio = setTimeout(enviar, 400);
  }

  function datosEnvio() {
    const datos = new FormData();
    datos.append("csrf", csrf);
    datos.append("ahora", String(Date.now()));
    datos.append("eventos", JSON.stringify(pendientes));
    return datos;
  }

  async function enviar() {
    if (!pendientes.length) return;
    const lote = pendientes;
    const datos = datosEnvio();
    pendientes = [];
    try {
      const r = await fetch(URL_REGISTRO, { method: "POST", body: datos, credentials: "same-origin", keepalive: true });
      if (r.status >= 500) throw new Error();
    } catch {
      pendientes = lote.concat(pendientes);   // sin conexión: se reintenta más tarde
      clearTimeout(temporizadorEnvio);
      temporizadorEnvio = setTimeout(enviar, 15000);
    }
  }

  function enviarAlSalir() {
    if (!pendientes.length) return;
    if (navigator.sendBeacon && navigator.sendBeacon(URL_REGISTRO, datosEnvio())) {
      pendientes = [];
    } else {
      enviar();
    }
  }

  // ── Salidas de la página ───────────────────────────────────────────────────
  // Se comprueba el estado real (visible y con foco) en vez de fiarse de cada evento:
  // así no cuenta como salida escribir en un editor (está en un iframe) ni los diálogos propios.
  let fuera = null; // { desde, oculta }

  function comprobarFoco() {
    if (enviando || dialogoPropio) return;
    const oculta = document.visibilityState === "hidden";
    const dentro = !oculta && document.hasFocus();

    if (!dentro && !fuera) {
      fuera = { desde: Date.now(), oculta, registrada: false };
      // Se registra en cuanto dura lo mínimo, aunque el alumno no vuelva
      fuera.temporizador = setTimeout(() => {
        if (!fuera) return;
        fuera.registrada = true;
        registrar(fuera.oculta ? "salida_pestana" : "salida_ventana");
        enviar();
      }, MIN_SEGUNDOS_FUERA * 1000);
    } else if (!dentro && fuera && oculta) {
      fuera.oculta = true;   // primero perdió el foco y luego se ocultó: cambió de pestaña o minimizó
    } else if (dentro && fuera) {
      const segundos = Math.round((Date.now() - fuera.desde) / 1000);
      clearTimeout(fuera.temporizador);
      if (fuera.registrada) {
        registrar("vuelta", "", segundos);
        mostrarAviso(
          `Has salido de la página del examen durante ${formatearDuracion(segundos)}. ` +
          "Queda registrado y el profesor lo verá junto a tu entrega.",
          "salida"
        );
      }
      fuera = null;
    }
  }

  const comprobarEnseguida = () => setTimeout(comprobarFoco, 250);
  window.addEventListener("blur", comprobarEnseguida);
  window.addEventListener("focus", comprobarEnseguida);
  document.addEventListener("visibilitychange", comprobarEnseguida);
  setInterval(comprobarFoco, 1000);

  // Los diálogos de confirmación de la propia página quitan el foco: no son salidas
  const confirmarOriginal = window.confirm.bind(window);
  window.confirm = (mensaje) => {
    dialogoPropio = true;
    try {
      return confirmarOriginal(mensaje);
    } finally {
      setTimeout(() => { dialogoPropio = false; }, 500);
    }
  };

  // ── Ventana maximizada ─────────────────────────────────────────────────────
  // Algunos navegadores (Brave, Firefox con protección antihuella, Tor…) ocultan el tamaño real
  // de la pantalla y de la ventana: dan una «pantalla» inventada y el tamaño exterior igual al
  // interior. Ahí no se puede comparar con la pantalla, así que se usa una medición aproximada:
  //  · la ventana encoge mucho respecto al mayor tamaño visto en este examen, o
  //  · la ventana es más alta que ancha (lo típico al ponerla a media pantalla junto a otra).
  // Se mide en píxeles físicos (CSS × devicePixelRatio) para que el zoom de la página no cuente.
  const PROPORCION_MINIMA = 0.85;
  const CLAVE_MAXIMO = "vigilancia-maximo-" + (new URLSearchParams(location.search).get("id") || "");
  const sinBarras = window.outerWidth === window.innerWidth && window.outerHeight === window.innerHeight;
  const pantallaFiable = !navigator.brave
    && !(sinBarras && window.outerWidth < screen.availWidth - TOLERANCIA_PX);
  let maximo = leerMaximo();
  let reducida = null; // { desde }

  function leerMaximo() {
    try {
      return JSON.parse(sessionStorage.getItem(CLAVE_MAXIMO)) || { w: 0, h: 0 };
    } catch {
      return { w: 0, h: 0 };
    }
  }

  function medidaFisica() {
    const ppp = window.devicePixelRatio || 1;
    return { w: Math.round(window.innerWidth * ppp), h: Math.round(window.innerHeight * ppp) };
  }

  function estaMaximizada() {
    if (document.fullscreenElement) return true;

    if (pantallaFiable) {
      return window.outerWidth >= screen.availWidth - TOLERANCIA_PX
        && window.outerHeight >= screen.availHeight - TOLERANCIA_PX;
    }

    const actual = medidaFisica();
    if (actual.w > maximo.w || actual.h > maximo.h) {
      maximo = { w: Math.max(maximo.w, actual.w), h: Math.max(maximo.h, actual.h) };
      try { sessionStorage.setItem(CLAVE_MAXIMO, JSON.stringify(maximo)); } catch { /* sin almacenamiento */ }
    }
    return actual.w >= maximo.w * PROPORCION_MINIMA
      && actual.h >= maximo.h * PROPORCION_MINIMA
      && window.innerWidth >= window.innerHeight;
  }

  function describirTamano() {
    return pantallaFiable
      ? `Ventana de ${window.outerWidth} × ${window.outerHeight} px (pantalla disponible ${screen.availWidth} × ${screen.availHeight} px)`
      : `Zona visible de ${window.innerWidth} × ${window.innerHeight} px; la mayor vista fue de ` +
        `${Math.round(maximo.w / (window.devicePixelRatio || 1))} × ${Math.round(maximo.h / (window.devicePixelRatio || 1))} px ` +
        "(medición aproximada: el navegador oculta el tamaño real de la pantalla; también puede deberse a herramientas de desarrollo acopladas)";
  }

  function comprobarTamano() {
    if (esTactil || enviando || document.visibilityState === "hidden") return;
    const maximizada = estaMaximizada();

    if (!maximizada && !reducida) {
      reducida = { desde: Date.now() };
      registrar("ventana_reducida", describirTamano());
      mostrarAviso(
        "La ventana del navegador no está maximizada. Maximízala para seguir con el examen: " +
        "mientras no lo esté, queda registrado.",
        "tamano",
        false
      );
    } else if (maximizada && reducida) {
      registrar("ventana_maximizada", "", Math.round((Date.now() - reducida.desde) / 1000));
      reducida = null;
      ocultarAviso("tamano");
    }
  }

  let temporizadorTamano = null;
  window.addEventListener("resize", () => {
    clearTimeout(temporizadorTamano);
    temporizadorTamano = setTimeout(comprobarTamano, 600);
  });
  document.addEventListener("fullscreenchange", comprobarTamano);
  setInterval(comprobarTamano, 3000);

  // ── Pegar está bloqueado ───────────────────────────────────────────────────
  // No se puede pegar ni arrastrar texto a ninguna respuesta (campos de texto ni editores).
  // Cada intento se bloquea, se avisa al alumno y se registra.
  let ultimoPegado = { clave: null, t: 0 };

  function bloquearPegado(e, longitud, campo, via) {
    e.preventDefault();
    e.stopPropagation();
    const tarjeta = campo?.closest?.(".pregunta-tarjeta");
    const numero = tarjeta?.querySelector(".pregunta-numero")?.textContent.trim()
      || (campo?.closest?.(".tox-dialog") ? "en la ventana de bloque de código" : "");
    // Varios intentos seguidos en la misma pregunta (p. ej. repetir Ctrl+V) cuentan como uno cada 3 s
    const clave = (numero || "") + via;
    if (clave !== ultimoPegado.clave || Date.now() - ultimoPegado.t > 3000) {
      registrar(
        "pegado",
        (via === "arrastrar" ? "Arrastrar y soltar" : "Pegar") +
        (longitud ? ` · ${longitud} caracteres` : "") +
        (numero ? (/^\d+$/.test(numero) ? ` · pregunta ${numero}` : ` · ${numero}`) : "")
      );
    }
    ultimoPegado = { clave, t: Date.now() };
    mostrarAviso(
      "No se puede pegar texto durante el examen: tienes que escribir tus respuestas. " +
      "El intento queda registrado y el profesor lo verá junto a tu entrega.",
      "pegado"
    );
  }

  const longitudDe = (datos) => (datos?.getData("text/plain") || "").length;

  // En todo el documento: también la ventana «Insertar bloque de código» del editor, que se abre fuera del formulario
  document.addEventListener("paste", (e) => bloquearPegado(e, longitudDe(e.clipboardData), e.target, "pegar"), true);
  document.addEventListener("drop", (e) => bloquearPegado(e, longitudDe(e.dataTransfer), e.target, "arrastrar"), true);
  // Menús del sistema o del móvil que pegan sin disparar «paste»
  document.addEventListener("beforeinput", (e) => {
    if (e.inputType === "insertFromPaste" || e.inputType === "insertFromDrop" || e.inputType === "insertFromPasteAsQuotation") {
      bloquearPegado(e, longitudDe(e.dataTransfer), e.target, e.inputType === "insertFromDrop" ? "arrastrar" : "pegar");
    }
  }, true);
  // Editores TinyMCE (js/editor.js): cancelar el aviso impide el pegado dentro del editor
  form.addEventListener("pegado-editor", (e) => bloquearPegado(e, e.detail?.longitud || 0, e.target, e.detail?.via));

  // ── Herramientas de desarrollo ─────────────────────────────────────────────
  // No se pueden impedir del todo (el menú del navegador no se puede bloquear), así que:
  //  1. se bloquean los atajos de teclado y el menú del clic derecho («Inspeccionar»), y se registra;
  //  2. se detecta si están abiertas acopladas a la ventana (la zona visible encoge en un solo
  //     sentido respecto a la ventana). Si se abren en ventana aparte, la página pierde el foco
  //     y ya queda registrado como salida.
  const ATAJOS = [
    { e: (k) => k.key === "F12", texto: "F12" },
    { e: (k) => (k.ctrlKey || k.metaKey) && k.shiftKey && ["I", "J", "C", "K"].includes(k.key.toUpperCase()), texto: "Ctrl+Mayús+" },
    { e: (k) => k.metaKey && k.altKey && ["I", "J", "C", "U"].includes(k.code.replace("Key", "")), texto: "Cmd+Opción+" },
    { e: (k) => (k.ctrlKey || k.metaKey) && !k.shiftKey && !k.altKey && k.key.toLowerCase() === "u", texto: "Ctrl+U (ver código fuente)" },
  ];
  let ultimoMenu = 0;

  function vigilarTeclado(e) {
    const atajo = ATAJOS.find((a) => a.e(e));
    if (!atajo) return;
    e.preventDefault();
    e.stopPropagation();
    const tecla = atajo.texto.endsWith("+") ? atajo.texto + (e.code.replace("Key", "") || e.key.toUpperCase()) : atajo.texto;
    registrar("herramientas_atajo", "Atajo bloqueado: " + tecla);
    mostrarAviso("Las herramientas de desarrollo no están permitidas durante el examen. El intento queda registrado.", "herramientas-atajo");
  }

  function vigilarMenu(e) {
    e.preventDefault();
    // Un clic derecho suele ser inocente (pegar): se registra, pero como mucho uno cada 30 s
    if (Date.now() - ultimoMenu > 30000) {
      ultimoMenu = Date.now();
      registrar("menu_contextual", "Menú del clic derecho bloqueado");
    }
  }

  function protegerDocumento(doc) {
    if (!doc || doc.__vigilado) return;
    doc.__vigilado = true;
    doc.addEventListener("keydown", vigilarTeclado, true);
    doc.addEventListener("contextmenu", vigilarMenu, true);
  }

  protegerDocumento(document);
  // Los editores de texto (TinyMCE) son iframes con su propio documento
  if (window.tinymce) {
    const protegerEditor = (editor) => editor.initialized
      ? protegerDocumento(editor.getDoc())
      : editor.on("init", () => protegerDocumento(editor.getDoc()));
    tinymce.get().forEach(protegerEditor);
    tinymce.on("AddEditor", (e) => protegerEditor(e.editor));
  }

  // Detección de herramientas acopladas. Se corrige el zoom de la página respecto al de la carga
  // y se exige que encoja un solo sentido (el zoom encoge los dos a la vez).
  const pppInicial = window.devicePixelRatio || 1;
  let herramientas = null; // { desde }

  function herramientasAcopladas() {
    if (!pantallaFiable || esTactil || document.fullscreenElement) return null;
    const k = (window.devicePixelRatio || 1) / pppInicial;
    const sobraAncho = window.outerWidth - window.innerWidth * k;
    const sobraAlto = window.outerHeight - window.innerHeight * k;
    if (sobraAncho > 160 && sobraAlto < 200) return "a un lado";
    if (sobraAlto > 260 && sobraAncho < 100) return "abajo";
    return null;
  }

  function comprobarHerramientas() {
    if (enviando || document.visibilityState === "hidden") return;
    const lado = herramientasAcopladas();
    if (lado && !herramientas) {
      herramientas = { desde: Date.now() };
      registrar(
        "herramientas_abiertas",
        `Acopladas ${lado}: ventana ${window.outerWidth} × ${window.outerHeight} px, zona visible ${window.innerWidth} × ${window.innerHeight} px`
      );
      mostrarAviso("Cierra las herramientas de desarrollo: no están permitidas durante el examen y queda registrado.", "herramientas", false);
    } else if (!lado && herramientas) {
      registrar("herramientas_cerradas", "", Math.round((Date.now() - herramientas.desde) / 1000));
      herramientas = null;
      ocultarAviso("herramientas");
    }
  }

  window.addEventListener("resize", () => setTimeout(comprobarHerramientas, 700));
  setInterval(comprobarHerramientas, 3000);

  // ── Guardar / entregar y salida de la página ───────────────────────────────
  // Se escucha después del script del examen: si el alumno cancela la entrega, no se marca
  form.addEventListener("submit", (e) => {
    if (e.defaultPrevented) return;
    enviando = true;
    enviarAlSalir();
  });

  window.addEventListener("pagehide", () => {
    if (!enviando) registrar("abandono");
    enviarAlSalir();
  });

  // ── Aviso visible para el alumno ───────────────────────────────────────────
  function crearAviso() {
    const caja = document.createElement("div");
    caja.className = "aviso-vigilancia";
    caja.setAttribute("role", "alert");
    caja.hidden = true;
    caja.innerHTML = '<p></p><button type="button" class="aviso-vigilancia__cerrar" aria-label="Cerrar el aviso">&times;</button>';
    caja.querySelector("button").addEventListener("click", () => { caja.hidden = true; });
    const barra = form.querySelector(".barra-examen");
    (barra || form).insertAdjacentElement(barra ? "afterend" : "afterbegin", caja);
    return caja;
  }

  function mostrarAviso(texto, motivo, cerrable = true) {
    aviso.dataset.motivo = motivo;
    aviso.querySelector("p").textContent = texto;
    aviso.querySelector("button").hidden = !cerrable;
    aviso.hidden = false;
  }

  function ocultarAviso(motivo) {
    if (aviso.dataset.motivo === motivo) aviso.hidden = true;
  }

  function formatearDuracion(segundos) {
    if (segundos < 60) return segundos + (segundos === 1 ? " segundo" : " segundos");
    const m = Math.floor(segundos / 60);
    const s = segundos % 60;
    return m + (m === 1 ? " minuto" : " minutos") + (s ? " y " + s + " s" : "");
  }

  // ── Arranque ───────────────────────────────────────────────────────────────
  registrar(
    "carga",
    `Ventana de ${window.outerWidth} × ${window.outerHeight} px · pantalla ${screen.width} × ${screen.height} px` +
    (esTactil ? " · dispositivo táctil" : "") +
    (pantallaFiable ? "" : " · el navegador oculta el tamaño real de la pantalla (medición aproximada)")
  );
  comprobarTamano();
  comprobarFoco();
  comprobarHerramientas();
})();
