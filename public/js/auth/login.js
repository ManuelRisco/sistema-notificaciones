// Lógica interactiva para la pantalla de inicio de sesión (login.php)

function cerrarAlerta(el) {
  if (!el) return;
  el.classList.add("oculta");
  setTimeout(() => {
    el.style.display = "none";
    el.classList.remove("oculta");
  }, 450);
}

function autoDesaparecerAlerta(el, delayMs = 3500) {
  return el ? setTimeout(() => cerrarAlerta(el), delayMs) : null;
}

window.cerrarAlerta = cerrarAlerta;

document.addEventListener("DOMContentLoaded", () => {
  const $id = (id) => document.getElementById(id);
  const form = $id("form-login");
  const inputUsuario = $id("usuario");
  const inputClave = $id("clave");
  const btnToggleClave = $id("btn-toggle-clave");
  const btnSubmit = $id("btn-submit");
  const btnTexto = $id("btn-texto");
  const divError = $id("mensaje-error");
  const divErrorTexto = $id("mensaje-error-texto");
  let timerError = null;

  function mostrarError(mensaje) {
    if (!divError || !divErrorTexto) return;
    if (timerError) clearTimeout(timerError);
    divErrorTexto.textContent = mensaje;
    divError.classList.remove("oculta");
    divError.style.display = "flex";
    timerError = autoDesaparecerAlerta(divError, 3000);
  }

  if (divError && divError.style.display !== "none" && divErrorTexto && divErrorTexto.textContent.trim() !== "") {
    timerError = autoDesaparecerAlerta(divError, 1500);
  }

  [inputUsuario, inputClave].filter(Boolean).forEach((input) => {
    input.addEventListener("input", () => {
      if (divError && divError.style.display !== "none") {
        if (timerError) clearTimeout(timerError);
        cerrarAlerta(divError);
      }
    });
  });

  if (btnToggleClave && inputClave) {
    btnToggleClave.addEventListener("click", () => {
      const mostrar = inputClave.getAttribute("type") === "password";
      inputClave.setAttribute("type", mostrar ? "text" : "password");
      btnToggleClave.classList.toggle("clave-visible", mostrar);
      btnToggleClave.setAttribute("aria-pressed", mostrar ? "true" : "false");
      btnToggleClave.setAttribute("aria-label", mostrar ? "Ocultar contraseña" : "Mostrar contraseña");
    });
  }

  if (form) {
    form.addEventListener("submit", (e) => {
      e.preventDefault();
      const usuario = inputUsuario ? inputUsuario.value.trim().toUpperCase() : "";
      const clave = inputClave ? inputClave.value : "";

      if (!usuario || !clave) {
        mostrarError("Por favor complete todos los campos.");
        return;
      }

      if (btnSubmit) btnSubmit.disabled = true;
      if (timerError) clearTimeout(timerError);
      if (divError) divError.style.display = "none";

      const formData = new FormData(form);
      formData.append("formato", "json");

      fetch(appUrl("login"), {
        method: "POST",
        headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
        body: formData,
      })
        .then((res) =>
          res
            .json()
            .then((data) => ({ data }))
            .catch(() => ({ data: { exito: false, error: "Respuesta inválida del servidor." } })),
        )
        .then(({ data }) => {
          if (data && data.exito) {
            try {
              localStorage.removeItem("auth_token");
              sessionStorage.removeItem("auth_token");
              localStorage.removeItem("auth_user");
            } catch (_) {}
            window.location.replace(appUrl(data.redirigir || ""));
          } else {
            mostrarError((data && data.error) || "Usuario o contraseña incorrectos.");
            if (btnSubmit) btnSubmit.disabled = false;
            if (btnTexto) btnTexto.textContent = "Ingresar";
            if (inputClave) {
              inputClave.value = "";
              inputClave.focus();
            }
          }
        })
        .catch(() => {
          mostrarError("Error de conexión al servidor. Inténtalo nuevamente.");
          if (btnSubmit) btnSubmit.disabled = false;
          if (btnTexto) btnTexto.textContent = "Ingresar";
        });
    });
  }
});
