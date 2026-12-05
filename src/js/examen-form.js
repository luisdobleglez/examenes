// Formulario de examen: destinatarios (todos los estudiantes o solo algunos grupos)
(() => {
  const caja = document.getElementById("destinatarios");
  if (!caja) return;

  const soloGrupos = caja.querySelector('input[name="destinatarios"][value="grupos"]');
  const casillas = [...caja.querySelectorAll('input[name="grupos[]"]')];

  // Marcar un grupo implica «Solo algunos grupos»
  casillas.forEach((c) => c.addEventListener("change", () => {
    if (c.checked && soloGrupos) soloGrupos.checked = true;
  }));

  // Con «Solo algunos grupos» hay que marcar al menos uno
  caja.closest("form")?.addEventListener("submit", (evento) => {
    if (soloGrupos?.checked && !casillas.some((c) => c.checked)) {
      evento.preventDefault();
      Dialogo.avisar("Marca al menos un grupo o elige «Todos los estudiantes».", {
        titulo: "Faltan los destinatarios",
      }).then(() => caja.scrollIntoView({ behavior: "smooth", block: "center" }));
    }
  });
})();
