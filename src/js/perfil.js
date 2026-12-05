// Mi perfil: vista previa de la foto antes de subirla
(() => {
  const input = document.querySelector('#form-foto input[type="file"]');
  if (!input) return;

  const vista = document.getElementById("vista-previa");
  const nombre = document.getElementById("nombre-archivo");
  const guardar = document.getElementById("guardar-foto");
  const original = vista.innerHTML;
  const tipos = ["image/jpeg", "image/png", "image/webp", "image/gif"];
  const max = Number(input.dataset.max);
  let url = null;

  input.addEventListener("change", () => {
    if (url) URL.revokeObjectURL(url);
    url = null;

    const archivo = input.files[0];
    nombre.classList.remove("error");

    if (!archivo) {
      vista.innerHTML = original;
      nombre.textContent = "";
      guardar.hidden = true;
      return;
    }

    let error = "";
    if (!tipos.includes(archivo.type)) error = "Ese archivo no es una imagen JPG, PNG, WebP o GIF.";
    else if (archivo.size > max) error = `La imagen ocupa ${(archivo.size / 1048576).toFixed(1)} MB: el máximo son 5 MB.`;

    if (error) {
      input.value = "";
      vista.innerHTML = original;
      nombre.textContent = error;
      nombre.classList.add("error");
      guardar.hidden = true;
      return;
    }

    url = URL.createObjectURL(archivo);
    const img = document.createElement("img");
    img.className = "avatar avatar--grande";
    img.alt = "Vista previa de tu nueva foto";
    img.src = url;
    vista.replaceChildren(img);

    nombre.textContent = archivo.name;
    guardar.hidden = false;
    guardar.focus();
  });
})();
