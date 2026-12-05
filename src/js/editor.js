// Configuración de TinyMCE: solo las herramientas que usamos.
// Lo que genera se vuelve a sanear en el servidor (inc/Html.php), que manda.

document.querySelectorAll("textarea[data-editor]").forEach((campo) => {
  const conCodigo = campo.dataset.codigo !== "0";

  tinymce.init({
    target: campo,
    license_key: "gpl",
    language: "es",

    // Interfaz mínima
    menubar: false,
    statusbar: false,
    branding: false,
    promotion: false,
    contextmenu: false,
    toolbar_mode: "wrap",
    height: Number(campo.dataset.alto) || 360,

    plugins: conCodigo ? "lists link codesample" : "lists link",
    toolbar: "undo redo | blocks | bold italic | bullist numlist | link" + (conCodigo ? " codesample" : ""),
    block_formats: "Párrafo=p; Encabezado 1=h1; Encabezado 2=h2; Encabezado 3=h3",

    // Solo estas etiquetas sobreviven en el editor (b→strong, i→em)
    valid_elements:
      "p,br,h1,h2,h3,strong/b,em/i,ul,ol,li,a[href|target|rel],pre[class],code",
    valid_styles: {},
    entity_encoding: "raw",

    // Enlaces: siempre absolutos y en pestaña nueva, sin opciones extra en el diálogo
    link_title: false,
    link_target_list: false,
    link_default_target: "_blank",
    link_default_protocol: "https",
    link_assume_external_targets: "https",
    relative_urls: false,
    convert_urls: false,

    // Bloques de código
    codesample_languages: JSON.parse(campo.dataset.lenguajes || "[]"),

    // Copia el contenido al <textarea> en cada cambio y avisa a la página (cambios sin guardar)
    setup: (editor) => {
      editor.on("input change undo redo", () => {
        editor.save();
        campo.dispatchEvent(new Event("input", { bubbles: true }));
      });
      // Pegar o soltar texto ocurre dentro del iframe del editor: se avisa a la página con un evento
      // cancelable. Si alguien lo cancela (js/vigilancia.js durante un examen), no se pega nada.
      const avisarPegado = (e, via) => {
        const datos = e.clipboardData || e.dataTransfer;
        const texto = datos ? datos.getData("text/plain") : "";
        const aviso = new CustomEvent("pegado-editor", {
          bubbles: true,
          cancelable: true,
          detail: { longitud: texto.length, via },
        });
        if (!campo.dispatchEvent(aviso)) {
          e.preventDefault();
          e.stopImmediatePropagation?.();
          return false;
        }
      };
      editor.on("paste", (e) => avisarPegado(e, "pegar"));
      editor.on("drop", (e) => avisarPegado(e, "arrastrar"));
    },

    // Ajustes de traducción (se aplican cuando ya se ha cargado langs/es.js)
    init_instance_callback: (editor) => {
      tinymce.addI18n("es", {
        Language: "Lenguaje",
        "Code view": "Código",
        "Insert/Edit Code Sample": "Insertar/editar bloque de código",
      });

      // Si se llega con un ancla a este campo (p. ej. examen_form.php?id=1#chuleta),
      // se vuelve a situar cuando el editor ya ha cargado y se deja listo para escribir
      let destino = null;
      try {
        destino = location.hash ? document.querySelector(location.hash) : null;
      } catch (_) {
        /* ancla que no es un selector válido */
      }
      if (destino && destino.contains(campo)) {
        destino.scrollIntoView({ block: "start" });
        editor.focus();
      }
    },

    content_style: `
      body { font-family: Arial, Helvetica, sans-serif; font-size: 16px; line-height: 1.55; color: #1d252c; margin: 1rem; }
      h1 { font-size: 1.7rem; } h2 { font-size: 1.4rem; } h3 { font-size: 1.15rem; }
      a { color: #246bfe; }
      pre[class*="language-"] { border-radius: 8px; padding: .85rem 1rem; font-size: .9rem; }
    `,
  });
});
