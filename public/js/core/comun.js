// Utilidades compartidas por todas las páginas (diseño unificado negro/blanco).

const COLOR_BTN_PRIMARIO = "#111318";
const COLOR_BTN_CANCELAR = "#64748b";

// Resuelve una ruta relativa a public/ respetando el prefijo de la vista actual
function appUrl(ruta) {
  const base =
    typeof window.APP_BASE_URL === "string" ? window.APP_BASE_URL : "";
  const limpia = String(ruta || "").replace(/^\/+/, "");
  return base + limpia;
}

// Sincronizar modo oscuro antes de renderizar para evitar parpadeos
(function () {
  try {
    const modo = localStorage.getItem("dark_mode");
    if (modo === "true") {
      document.documentElement.classList.add("dark-mode");
    } else if (modo === "false") {
      document.documentElement.classList.remove("dark-mode");
    }
  } catch (_) {}
})();

// Alternar modo oscuro / claro compartido globalmente en todas las páginas
function toggleDarkMode(e) {
  if (e) e.preventDefault();
  const html = document.documentElement;
  const esOscuro = html.classList.toggle("dark-mode");
  const valor = esOscuro ? "true" : "false";

  document.cookie =
    "dark_mode=; path=" +
    window.location.pathname +
    "; expires=Thu, 01 Jan 1970 00:00:00 UTC;";
  const subpath = window.location.pathname.substring(
    0,
    window.location.pathname.lastIndexOf("/"),
  );
  if (subpath) {
    document.cookie =
      "dark_mode=; path=" +
      subpath +
      "; expires=Thu, 01 Jan 1970 00:00:00 UTC;";
    document.cookie =
      "dark_mode=; path=" +
      subpath +
      "/; expires=Thu, 01 Jan 1970 00:00:00 UTC;";
  }

  document.cookie = `dark_mode=${valor}; path=/; max-age=2592000; SameSite=Lax`;
  try {
    localStorage.setItem("dark_mode", valor);
  } catch (_) {}
}

// Escapa texto para insertarlo de forma segura en HTML
function escapeHtml(texto) {
  const div = document.createElement("div");
  div.textContent = texto || "";
  return div.innerHTML;
}

// Aviso con un único botón "Entendido" (color unificado)
function swalEntendido(icon, title, html) {
  return Swal.fire({
    icon: icon,
    title: title,
    html: html,
    confirmButtonColor: COLOR_BTN_PRIMARIO,
    confirmButtonText: "Entendido",
  });
}

// Aviso de error con texto plano seguro (sin HTML)
function swalError(titulo, mensaje) {
  return Swal.fire({
    icon: "error",
    title: titulo,
    text: mensaje,
    confirmButtonColor: COLOR_BTN_PRIMARIO,
    confirmButtonText: "Entendido",
  });
}

// Aviso de éxito que se cierra automáticamente
function swalExitoAuto(titulo, mensaje, timer = 2400) {
  return Swal.fire({
    icon: "success",
    title: titulo,
    text: mensaje,
    timer: timer,
    timerProgressBar: true,
    showConfirmButton: false,
  });
}

// Modal de confirmación con estilos y botones unificados
function swalConfirmar(opts = {}) {
  return Swal.fire(
    Object.assign(
      {
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: COLOR_BTN_PRIMARIO,
        cancelButtonColor: COLOR_BTN_CANCELAR,
        cancelButtonText: "Cancelar",
        reverseButtons: true,
        focusCancel: true,
      },
      opts,
    ),
  );
}

// Modal de carga bloqueante con spinner
function swalCargando(titulo, html = "") {
  const cfg = {
    title: titulo,
    allowOutsideClick: false,
    allowEscapeKey: false,
    didOpen: () => {
      Swal.showLoading();
    },
  };
  if (html) {
    cfg.html = html;
  }
  return Swal.fire(cfg);
}

// Modal de progreso mientras se guarda un formulario (requiere SweetAlert2)
function mostrarGuardando(titulo, detalle) {
  return swalCargando(
    titulo,
    detalle +
      '<br><small style="color: #64748b;">Por favor espera un momento...</small>',
  );
}

// Petición AJAX JSON estándar con validación de respuesta y manejo de error
async function fetchJson(
  url,
  opciones = {},
  mensajeError = "Error en la comunicación con el servidor.",
) {
  const { validarExito = true, headers = {}, ...restOpts } = opciones;
  const res = await fetch(url, {
    ...restOpts,
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
      ...headers,
    },
  });
  let data = null;
  try {
    data = await res.json();
  } catch (_) {
    throw new Error("Respuesta inválida del servidor.");
  }
  if (!res.ok || (validarExito && (!data || !data.exito))) {
    throw new Error((data && data.error) || mensajeError);
  }
  return data;
}

/**
 * Calcula la secuencia compacta de páginas con elipsis ('...') para barras de paginación.
 *
 * @param {number} actual Página actual (>= 1)
 * @param {number} total  Total de páginas (>= 1)
 * @returns {Array<number|string>}
 */
function calcularPaginasVisibles(actual, total) {
  if (total <= 7) {
    return Array.from({ length: total }, (_, idx) => idx + 1);
  }

  const paginas = [1];
  const inicio = Math.max(2, actual - 1);
  const fin = Math.min(total - 1, actual + 1);

  if (inicio > 2) {
    paginas.push("...");
  }
  for (let p = inicio; p <= fin; p++) {
    paginas.push(p);
  }
  if (fin < total - 1) {
    paginas.push("...");
  }

  paginas.push(total);
  return paginas;
}

/**
 * Construye el HTML de una barra de paginación compacta para modales u otros contenedores dinámicos.
 *
 * @param {Object} opts
 * @param {number} opts.pagina      Página actual (>= 1)
 * @param {number} opts.totalPaginas Total de páginas (>= 1)
 * @param {number} opts.total       Total de registros filtrados
 * @param {number} opts.porPagina   Registros por página
 * @param {string} [opts.etiquetaItem] Sustantivo en plural ('artículos', 'registros', etc.)
 * @param {string} [opts.sufijoExtra]  Texto adicional junto al resumen
 * @param {number[]} [opts.opcionesTamano]
 * @returns {string}
 */
function construirHtmlPaginacion(opts) {
  const pagina = Math.max(1, Number(opts.pagina) || 1);
  const totalPaginas = Math.max(1, Number(opts.totalPaginas) || 1);
  const total = Math.max(0, Number(opts.total) || 0);
  const porPagina = Math.max(1, Number(opts.porPagina) || 10);
  const etiqueta = opts.etiquetaItem || "registros";
  const sufijo = opts.sufijoExtra
    ? ` <span class="paginacion-sufijo">${escapeHtml(opts.sufijoExtra)}</span>`
    : "";
  const opciones = Array.isArray(opts.opcionesTamano)
    ? opts.opcionesTamano
    : [10, 15, 25, 50];

  const inicio = total === 0 ? 0 : (pagina - 1) * porPagina + 1;
  const fin = total === 0 ? 0 : Math.min(total, pagina * porPagina);

  const resumenHtml =
    total === 0
      ? `0 ${escapeHtml(etiqueta)}${sufijo}`
      : `Mostrando <strong>${inicio}–${fin}</strong> de <strong>${total}</strong> ${escapeHtml(etiqueta)}${sufijo}`;

  const selectHtml = `
        <label class="paginacion-tamano">
            <span>Por pág.:</span>
            <select class="paginacion-select js-paginacion-tamano" aria-label="Registros por página">
                ${opciones.map((n) => `<option value="${n}" ${n === porPagina ? "selected" : ""}>${n}</option>`).join("")}
            </select>
        </label>
    `;

  const secuencia = calcularPaginasVisibles(pagina, totalPaginas);
  let botonesHtml = `
        <button type="button" class="paginacion-btn js-paginacion-btn" data-pagina="${pagina - 1}" ${pagina <= 1 ? "disabled" : ""} aria-label="Página anterior">
            ‹ Anterior
        </button>
    `;

  secuencia.forEach((item) => {
    if (item === "...") {
      botonesHtml += '<span class="paginacion-ellipsis">…</span>';
    } else if (item === pagina) {
      botonesHtml += `<button type="button" class="paginacion-btn activo" data-pagina="${item}" aria-current="page">${item}</button>`;
    } else {
      botonesHtml += `<button type="button" class="paginacion-btn js-paginacion-btn" data-pagina="${item}">${item}</button>`;
    }
  });

  botonesHtml += `
        <button type="button" class="paginacion-btn js-paginacion-btn" data-pagina="${pagina + 1}" ${pagina >= totalPaginas ? "disabled" : ""} aria-label="Página siguiente">
            Siguiente ›
        </button>
    `;

  return `
        <div class="paginacion-contenedor paginacion-modal">
            <div class="paginacion-info">
                <span>${resumenHtml}</span>
                ${selectHtml}
            </div>
            <nav class="paginacion-controles" aria-label="Paginación">${botonesHtml}</nav>
        </div>
    `;
}

/**
 * Formatea una cantidad numérica del desglose con 3 decimales y su unidad de medida.
 *
 * @param {number|string} valor
 * @param {string} [unidad]
 * @returns {string}
 */
function formatearNumeroDesglose(valor, unidad = "") {
  const num = Math.round(Number(valor) || 0);
  const fmt = num.toLocaleString("en-US", {
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
  });
  return unidad ? `${fmt} ${unidad}` : fmt;
}

/**
 * Elimina comas y caracteres no numéricos dejando solo dígitos enteros (máx. 9 dígitos).
 *
 * @param {string|number|null|undefined} valor
 * @returns {string}
 */
function limpiarEnteroComas(valor) {
  const soloDigitos = String(valor ?? "")
    .replace(/\D+/g, "")
    .slice(0, 9);
  if (soloDigitos === "") return "";
  return soloDigitos.replace(/^0+(?=\d)/, "");
}

/**
 * Formatea un entero con separador de miles (ej. '22000' -> '22,000').
 *
 * @param {string|number|null|undefined} valor
 * @returns {string}
 */
function formatearEnteroComas(valor) {
  const limpio = limpiarEnteroComas(valor);
  if (limpio === "") return "";
  return limpio.replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

/**
 * Vincula un input de texto numérico para formatear automáticamente con comas
 * mientras el usuario escribe, preservando la posición del cursor.
 *
 * @param {HTMLInputElement|null} inputEl
 */
function vincularInputEnteroConComas(inputEl) {
  if (!inputEl || inputEl.dataset.comasBound === "1") return;
  inputEl.dataset.comasBound = "1";

  function aplicarFormato(preservarCursor) {
    const valorOriginal = String(inputEl.value || "");
    const cursorAntes =
      typeof inputEl.selectionStart === "number"
        ? inputEl.selectionStart
        : valorOriginal.length;

    const digitosAntesCursor = valorOriginal
      .slice(0, cursorAntes)
      .replace(/\D+/g, "").length;

    const formateado = formatearEnteroComas(valorOriginal);
    if (formateado !== valorOriginal) {
      inputEl.value = formateado;
    }

    if (preservarCursor && document.activeElement === inputEl) {
      let digitosVistos = 0;
      let nuevaPos = formateado.length;
      for (let i = 0; i < formateado.length; i++) {
        if (digitosVistos === digitosAntesCursor) {
          nuevaPos = i;
          break;
        }
        if (/\d/.test(formateado[i])) {
          digitosVistos++;
        }
      }
      if (digitosAntesCursor === 0) nuevaPos = 0;
      try {
        inputEl.setSelectionRange(nuevaPos, nuevaPos);
      } catch (_e) {
        // ignorar si el input no soporta selección
      }
    }
  }

  aplicarFormato(false);
  inputEl.addEventListener("input", () => aplicarFormato(true));
  inputEl.addEventListener("blur", () => aplicarFormato(false));
}

/**
 * Formatea una cantidad de stock mostrando '-' cuando el valor es 0
 * para evitar tablas saturadas de '0.000'.
 *
 * @param {number|string|null|undefined} valor
 * @param {string} [textoFormateado]
 * @param {string} [unidad]
 * @returns {string}
 */
function formatearStockOCero(valor, textoFormateado = "", unidad = "") {
  const num = Number(valor) || 0;
  if (Math.abs(num) < 0.000001) {
    return "-";
  }
  if (textoFormateado) {
    return textoFormateado;
  }
  return formatearNumeroDesglose(num, unidad);
}

/**
 * Formatea el costo unitario en dólares con 3 decimales (ej. '$1.475') o '-' si no existe.
 *
 * @param {number|string|null|undefined} valor
 * @param {string} [textoFormateado]
 * @returns {string}
 */
function formatearCostoDolar(valor, textoFormateado = "") {
  if (valor === null || valor === undefined || valor === "") {
    return "-";
  }
  const num = Number(valor);
  if (!Number.isFinite(num) || num <= 0) {
    return "-";
  }
  if (textoFormateado && textoFormateado !== "-" && textoFormateado !== "—") {
    return textoFormateado;
  }
  return (
    "$" +
    num.toLocaleString("en-US", {
      minimumFractionDigits: 3,
      maximumFractionDigits: 3,
    })
  );
}

// Confirmación SweetAlert al cerrar sesión (Salir) en todas las vistas
document.addEventListener("click", function (e) {
  const enlaceLogout = e.target.closest
    ? e.target.closest('a.btn-logout, a[href*="logout.php"]')
    : null;
  if (!enlaceLogout || typeof Swal === "undefined") return;

  e.preventDefault();
  const destino = enlaceLogout.getAttribute("href");
  if (!destino) return;

  swalConfirmar({
    title: "¿Cerrar sesión?",
    text: "¿Estás seguro de que deseas salir del sistema?",
    icon: "warning",
    confirmButtonColor: "#dc2626",
    confirmButtonText: "Sí, salir",
  }).then((res) => {
    if (res.isConfirmed) {
      window.location.href = destino;
    }
  });
});
