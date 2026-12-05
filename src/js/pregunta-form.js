// Formulario de pregunta: muestra solo los campos del tipo elegido y gestiona las opciones de test.
(() => {
  const form = document.getElementById("form-pregunta");
  if (!form) return;

  const bloques = form.querySelectorAll(".bloque-tipo");
  const lista = document.getElementById("lista-opciones");
  const plantilla = lista.querySelector(".opcion-editable");
  const codigo = form.querySelector('[name="permite_codigo"]');
  const lenguaje = form.querySelector('[name="lenguaje_codigo"]');

  function tipoActual() {
    return form.querySelector('[name="tipo"]:checked')?.value || "test";
  }

  function actualizarTipo() {
    const tipo = tipoActual();
    bloques.forEach((bloque) => {
      const visible = bloque.dataset.tipo === tipo;
      bloque.hidden = !visible;
      // Los campos ocultos no se validan ni se envían como obligatorios
      // (salvo los de TinyMCE: el servidor ya ignora la guía si el tipo no es desarrollo)
      bloque.querySelectorAll("input, textarea:not([data-editor]), select").forEach((campo) => {
        campo.disabled = !visible;
      });
    });
    form.querySelector('[name="respuestas_validas"]').required = tipo === "corta";
    actualizarCodigo();
  }

  function actualizarCodigo() {
    if (tipoActual() === "desarrollo") lenguaje.disabled = !codigo.checked;
  }

  // Renumera las opciones para que índices, radios y etiquetas sigan el orden visible
  function renumerar() {
    lista.querySelectorAll(".opcion-editable").forEach((fila, i) => {
      const [radio, texto] = fila.querySelectorAll("input");
      radio.value = i;
      radio.setAttribute("aria-label", `Opción ${i + 1} correcta`);
      texto.name = `opciones[${i}]`;
      texto.placeholder = `Opción ${i + 1}`;
      texto.setAttribute("aria-label", `Texto de la opción ${i + 1}`);
      fila.querySelector("[data-quitar-opcion]").setAttribute("aria-label", `Quitar opción ${i + 1}`);
    });
  }

  document.getElementById("anadir-opcion").addEventListener("click", () => {
    const fila = plantilla.cloneNode(true);
    fila.querySelectorAll("input").forEach((campo) => {
      campo.checked = false;
      if (campo.type === "text") campo.value = "";
    });
    lista.appendChild(fila);
    renumerar();
    fila.querySelector('input[type="text"]').focus();
  });

  lista.addEventListener("click", (e) => {
    const boton = e.target.closest("[data-quitar-opcion]");
    if (!boton) return;
    if (lista.children.length <= 2) {
      boton.closest(".opcion-editable").querySelector('input[type="text"]').value = "";
      return;
    }
    boton.closest(".opcion-editable").remove();
    renumerar();
  });

  form.querySelectorAll('[name="tipo"]').forEach((radio) => radio.addEventListener("change", actualizarTipo));
  codigo.addEventListener("change", actualizarCodigo);
  actualizarTipo();
})();
