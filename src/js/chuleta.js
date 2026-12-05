// Chuleta del examen: la pestaña azul de la derecha abre y cierra una columna lateral.
// Se recuerda si estaba abierta (por examen) para que no se cierre al guardar o recargar.
(() => {
  const chuleta = document.getElementById("chuleta");
  if (!chuleta) return;

  const pestana = document.getElementById("chuleta-pestana");
  const panel = document.getElementById("chuleta-panel");
  const cerrar = document.getElementById("chuleta-cerrar");
  const cabecera = document.querySelector("body > header");
  const clave = "chuleta-abierta:" + location.pathname + location.search;

  // La columna empieza justo debajo de la cabecera (su alto cambia con el tamaño de letra y en móvil)
  const ajustarAlto = () => {
    const alto = cabecera ? cabecera.getBoundingClientRect().height : 0;
    document.documentElement.style.setProperty("--alto-cabecera", `${Math.round(alto)}px`);
  };

  const abrir = (abierta, guardar = true) => {
    panel.hidden = !abierta;
    pestana.setAttribute("aria-expanded", String(abierta));
    pestana.title = abierta ? "Cerrar la chuleta" : "Abrir la chuleta";
    document.body.classList.toggle("chuleta-abierta", abierta);
    if (guardar) {
      try {
        sessionStorage.setItem(clave, abierta ? "1" : "0");
      } catch (_) {
        /* navegación privada: no pasa nada si no se recuerda */
      }
    }
  };

  pestana.addEventListener("click", () => abrir(panel.hidden));
  cerrar.addEventListener("click", () => {
    abrir(false);
    pestana.focus();
  });

  document.addEventListener("keydown", (evento) => {
    if (evento.key === "Escape" && !panel.hidden && chuleta.contains(document.activeElement)) {
      abrir(false);
      pestana.focus();
    }
  });

  ajustarAlto();
  window.addEventListener("resize", ajustarAlto);

  let recordada = null;
  try {
    recordada = sessionStorage.getItem(clave);
  } catch (_) {}
  abrir(recordada === "1", false);
})();
