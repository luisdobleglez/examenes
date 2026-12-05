// Listado de usuarios: selección múltiple de alumnos para añadirlos o quitarlos de un grupo
(() => {
  const form = document.getElementById("form-grupos");
  if (!form) return;

  const todos = document.getElementById("seleccionar-todos");
  const casillas = [...form.querySelectorAll('input[name="usuarios[]"]')];
  const contador = document.getElementById("contador-seleccion");
  const botones = form.querySelectorAll("[data-requiere-seleccion]");

  function actualizar() {
    const marcadas = casillas.filter((c) => c.checked).length;

    contador.textContent = marcadas === 0
      ? "Ningún estudiante seleccionado"
      : marcadas === 1 ? "1 estudiante seleccionado" : `${marcadas} estudiantes seleccionados`;

    botones.forEach((b) => (b.disabled = marcadas === 0));

    if (todos) {
      todos.checked = marcadas > 0 && marcadas === casillas.length;
      todos.indeterminate = marcadas > 0 && marcadas < casillas.length;
      todos.disabled = casillas.length === 0;
    }

    casillas.forEach((c) => c.closest("tr")?.classList.toggle("seleccionada", c.checked));
  }

  todos?.addEventListener("change", () => {
    casillas.forEach((c) => (c.checked = todos.checked));
    actualizar();
  });

  casillas.forEach((c) => c.addEventListener("change", actualizar));

  // Quitar del grupo pide confirmación
  let quitarConfirmado = false;

  form.addEventListener("submit", (evento) => {
    if (evento.submitter?.value !== "quitar") return;
    if (quitarConfirmado) {
      quitarConfirmado = false;
      return;
    }

    evento.preventDefault();
    const boton = evento.submitter;
    const grupo = form.elements.grupo_id;
    const nombre = grupo.options[grupo.selectedIndex]?.text ?? "";
    const n = casillas.filter((c) => c.checked).length;

    Dialogo.confirmar(`Se quitará${n === 1 ? "" : "n"} ${n} estudiante${n === 1 ? "" : "s"} del grupo «${nombre}». Los usuarios no se borran.`, {
      titulo: "Quitar del grupo",
      aceptar: "Quitar",
      peligro: true,
    }).then((ok) => {
      if (!ok) return;
      quitarConfirmado = true;
      form.requestSubmit(boton);
    });
  });

  actualizar();
})();
