// Utilidades compartidas por todas las páginas (diseño unificado negro/blanco).

const COLOR_BTN_PRIMARIO = "#111318";
const COLOR_BTN_CANCELAR = "#64748b";

function appUrl(ruta) {
  const base = typeof window.APP_BASE_URL === "string" ? window.APP_BASE_URL : "";
  return base + String(ruta || "").replace(/^\/+/, "");
}

// Sincronizar modo oscuro antes de renderizar para evitar parpadeos
(function () {
  try {
    const modo = localStorage.getItem("dark_mode");
    if (modo === "true") document.documentElement.classList.add("dark-mode");
    else if (modo === "false") document.documentElement.classList.remove("dark-mode");
  } catch (_) {}
})();

function toggleDarkMode(e) {
  if (e) e.preventDefault();
  const valor = document.documentElement.classList.toggle("dark-mode") ? "true" : "false";
  const path = window.location.pathname;
  const exp = "expires=Thu, 01 Jan 1970 00:00:00 UTC;";

  document.cookie = `dark_mode=; path=${path}; ${exp}`;
  const subpath = path.substring(0, path.lastIndexOf("/"));
  if (subpath) {
    document.cookie = `dark_mode=; path=${subpath}; ${exp}`;
    document.cookie = `dark_mode=; path=${subpath}/; ${exp}`;
  }
  document.cookie = `dark_mode=${valor}; path=/; max-age=2592000; SameSite=Lax`;
  try {
    localStorage.setItem("dark_mode", valor);
  } catch (_) {}
}

function escapeHtml(texto) {
  const div = document.createElement("div");
  div.textContent = texto || "";
  return div.innerHTML;
}

function pluralizar(n, singular, plural) {
  return `${n} ${n === 1 ? singular : plural}`;
}

function swalEntendido(icon, title, html) {
  return Swal.fire({
    icon,
    title,
    html,
    confirmButtonColor: COLOR_BTN_PRIMARIO,
    confirmButtonText: "Entendido",
  });
}

function swalError(titulo, mensaje) {
  return Swal.fire({
    icon: "error",
    title: titulo,
    text: mensaje,
    confirmButtonColor: COLOR_BTN_PRIMARIO,
    confirmButtonText: "Entendido",
  });
}

function swalExitoAuto(titulo, mensaje, timer = 2400) {
  return Swal.fire({
    icon: "success",
    title: titulo,
    text: mensaje,
    timer,
    timerProgressBar: true,
    showConfirmButton: false,
  });
}

function swalInfoAuto(titulo, mensaje, timer = 2600) {
  return Swal.fire({
    icon: "info",
    title: titulo,
    text: mensaje,
    timer,
    timerProgressBar: true,
    confirmButtonColor: COLOR_BTN_PRIMARIO,
    confirmButtonText: "Aceptar",
  });
}

function swalConfirmar(opts = {}) {
  return Swal.fire({
    icon: "question",
    showCancelButton: true,
    confirmButtonColor: COLOR_BTN_PRIMARIO,
    cancelButtonColor: COLOR_BTN_CANCELAR,
    cancelButtonText: "Cancelar",
    reverseButtons: true,
    focusCancel: true,
    ...opts,
  });
}

function swalCargando(titulo, html = "") {
  const cfg = {
    title: titulo,
    allowOutsideClick: false,
    allowEscapeKey: false,
    didOpen: () => Swal.showLoading(),
  };
  if (html) cfg.html = html;
  return Swal.fire(cfg);
}

function mostrarGuardando(titulo, detalle) {
  return swalCargando(
    titulo,
    `${detalle}<br><small style="color: #64748b;">Por favor espera un momento...</small>`,
  );
}

async function fetchJson(url, opciones = {}, mensajeError = "Error en la comunicación con el servidor.") {
  const { validarExito = true, headers = {}, ...restOpts } = opciones;
  const res = await fetch(url, {
    ...restOpts,
    headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest", ...headers },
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

function fetchJsonRest(url, method, payload = {}, csrfToken = "", mensajeError = "Error en la comunicación con el servidor.") {
  const headers = { "Content-Type": "application/json" };
  if (csrfToken) headers["X-CSRF-Token"] = csrfToken;
  return fetchJson(url, { method, headers, body: JSON.stringify(payload) }, mensajeError);
}

function calcularPaginasVisibles(actual, total) {
  if (total <= 7) return Array.from({ length: total }, (_, idx) => idx + 1);
  const paginas = [1];
  const inicio = Math.max(2, actual - 1);
  const fin = Math.min(total - 1, actual + 1);
  if (inicio > 2) paginas.push("...");
  for (let p = inicio; p <= fin; p++) paginas.push(p);
  if (fin < total - 1) paginas.push("...");
  paginas.push(total);
  return paginas;
}

function construirHtmlPaginacion(opts) {
  const pagina = Math.max(1, Number(opts.pagina) || 1);
  const totalPaginas = Math.max(1, Number(opts.totalPaginas) || 1);
  const total = Math.max(0, Number(opts.total) || 0);
  const porPagina = Math.max(1, Number(opts.porPagina) || 10);
  const etiqueta = opts.etiquetaItem || "registros";
  const sufijo = opts.sufijoExtra
    ? ` <span class="paginacion-sufijo">${escapeHtml(opts.sufijoExtra)}</span>`
    : "";
  const opciones = Array.isArray(opts.opcionesTamano) ? opts.opcionesTamano : [10, 15, 25, 50];
  const inicio = total === 0 ? 0 : (pagina - 1) * porPagina + 1;
  const fin = total === 0 ? 0 : Math.min(total, pagina * porPagina);

  const resumenHtml =
    total === 0
      ? `0 ${escapeHtml(etiqueta)}${sufijo}`
      : `Mostrando <strong>${inicio}–${fin}</strong> de <strong>${total}</strong> ${escapeHtml(etiqueta)}${sufijo}`;

  const selectHtml = `<label class="paginacion-tamano"><span>Por pág.:</span><select class="paginacion-select js-paginacion-tamano" aria-label="Registros por página">${opciones
    .map((n) => `<option value="${n}" ${n === porPagina ? "selected" : ""}>${n}</option>`)
    .join("")}</select></label>`;

  const botonesHtml = [
    `<button type="button" class="paginacion-btn js-paginacion-btn" data-pagina="${pagina - 1}" ${pagina <= 1 ? "disabled" : ""} aria-label="Página anterior">‹ Anterior</button>`,
    ...calcularPaginasVisibles(pagina, totalPaginas).map((item) => {
      if (item === "...") return '<span class="paginacion-ellipsis">…</span>';
      if (item === pagina) {
        return `<button type="button" class="paginacion-btn activo" data-pagina="${item}" aria-current="page">${item}</button>`;
      }
      return `<button type="button" class="paginacion-btn js-paginacion-btn" data-pagina="${item}">${item}</button>`;
    }),
    `<button type="button" class="paginacion-btn js-paginacion-btn" data-pagina="${pagina + 1}" ${pagina >= totalPaginas ? "disabled" : ""} aria-label="Página siguiente">Siguiente ›</button>`,
  ].join("");

  return `<div class="paginacion-contenedor paginacion-modal"><div class="paginacion-info"><span>${resumenHtml}</span>${selectHtml}</div><nav class="paginacion-controles" aria-label="Paginación">${botonesHtml}</nav></div>`;
}

function formatearNumeroDesglose(valor, unidad = "") {
  const fmt = Math.round(Number(valor) || 0).toLocaleString("en-US", {
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
  });
  return unidad ? `${fmt} ${unidad}` : fmt;
}

function limpiarEnteroComas(valor) {
  const soloDigitos = String(valor ?? "").replace(/\D+/g, "").slice(0, 9);
  return soloDigitos === "" ? "" : soloDigitos.replace(/^0+(?=\d)/, "");
}

function formatearEnteroComas(valor) {
  const limpio = limpiarEnteroComas(valor);
  return limpio === "" ? "" : limpio.replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

function vincularInputEnteroConComas(inputEl) {
  if (!inputEl || inputEl.dataset.comasBound === "1") return;
  inputEl.dataset.comasBound = "1";

  function aplicarFormato(preservarCursor) {
    const orig = String(inputEl.value || "");
    const posAntes = typeof inputEl.selectionStart === "number" ? inputEl.selectionStart : orig.length;
    const digitosAntes = orig.slice(0, posAntes).replace(/\D+/g, "").length;
    const formateado = formatearEnteroComas(orig);
    if (formateado !== orig) inputEl.value = formateado;

    if (preservarCursor && document.activeElement === inputEl) {
      let vistos = 0;
      let nuevaPos = digitosAntes === 0 ? 0 : formateado.length;
      if (digitosAntes > 0) {
        for (let i = 0; i < formateado.length; i++) {
          if (vistos === digitosAntes) {
            nuevaPos = i;
            break;
          }
          if (/\d/.test(formateado[i])) vistos++;
        }
      }
      try {
        inputEl.setSelectionRange(nuevaPos, nuevaPos);
      } catch (_) {}
    }
  }

  aplicarFormato(false);
  inputEl.addEventListener("input", () => aplicarFormato(true));
  inputEl.addEventListener("blur", () => aplicarFormato(false));
}

function formatearStockOCero(valor, textoFormateado = "", unidad = "") {
  const num = Number(valor) || 0;
  if (Math.abs(num) < 0.000001) return "-";
  return textoFormateado || formatearNumeroDesglose(num, unidad);
}

function formatearCostoDolar(valor, textoFormateado = "") {
  if (valor === null || valor === undefined || valor === "") return "-";
  const num = Number(valor);
  if (!Number.isFinite(num) || num <= 0) return "-";
  if (textoFormateado && textoFormateado !== "-" && textoFormateado !== "—") return textoFormateado;
  return "$" + num.toLocaleString("en-US", { minimumFractionDigits: 3, maximumFractionDigits: 3 });
}

// Vincula un botón toggle "Solo con stock" reutilizable en desgloses y catálogos
function vincularToggleSoloStock(btnEl, alCambiar, valorInicial = false) {
  let activo = Boolean(valorInicial);
  function actualizarVisual() {
    if (!btnEl) return;
    btnEl.classList.toggle("activo", activo);
    btnEl.setAttribute("aria-pressed", activo ? "true" : "false");
    btnEl.textContent = activo ? "✓ Solo con stock" : "Solo con stock";
  }
  actualizarVisual();
  if (btnEl) {
    btnEl.addEventListener("click", () => {
      activo = !activo;
      actualizarVisual();
      if (typeof alCambiar === "function") alCambiar(activo);
    });
  }
  return {
    obtener: () => activo,
    reiniciar: (nuevoValor = false) => {
      activo = Boolean(nuevoValor);
      actualizarVisual();
    },
  };
}

// HTML estándar de vista embebida de catálogo paginado (usada por modales de configuración y grupos)
function construirHtmlVistaCatalogo(opts) {
  const p = escapeHtml(opts.prefijoId);
  const claseExtra = opts.claseContenedor ? ` class="${escapeHtml(opts.claseContenedor)}"` : "";
  const opcionesOrden = opts.opcionesOrden || [
    ["defecto", "Por defecto"],
    ["desc", "Mayor stock ↓"],
    ["asc", "Menor stock ↑"],
  ];
  const contenidoLista = opts.textoInicial
    ? `<div class="catalogo-cargando">${escapeHtml(opts.textoInicial)}</div>`
    : "";

  return `
    <div id="${p}-vista-catalogo"${claseExtra} style="display:none;text-align:left;">
      <div class="catalogo-desglose-barra-top" style="margin-bottom:10px;">
        <div class="catalogo-desglose-barra-izq">
          <button type="button" id="${p}-volver-form" class="btn btn-secundario btn-desglose-volver">${escapeHtml(opts.textoVolver || "← Volver")}</button>
          <div class="catalogo-desglose-titulo">${escapeHtml(opts.titulo || "Catálogo")}</div>
        </div>
      </div>
      <div class="catalogo-controles">
        <input type="search" id="${p}-cat-buscador" class="swal2-input catalogo-buscador" placeholder="${escapeHtml(opts.placeholder || "Buscar...")}" autocomplete="off">
        <button type="button" id="${p}-cat-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false">Solo con stock</button>
        <div class="catalogo-orden">
          <label for="${p}-cat-orden" class="catalogo-orden-label">Ordenar:</label>
          <select id="${p}-cat-orden" class="catalogo-orden-select">
            ${opcionesOrden.map(([val, txt]) => `<option value="${escapeHtml(val)}">${escapeHtml(txt)}</option>`).join("")}
          </select>
        </div>
      </div>
      <div id="${p}-cat-lista" class="catalogo-lista">${contenidoLista}</div>
      <div id="${p}-cat-paginacion"></div>
    </div>`;
}

// Controlador reutilizable de catálogo paginado con búsqueda, filtro stock, orden y abort
function crearControladorCatalogoPaginado(opts) {
  const pref = opts.prefijoId;
  const buscador = document.getElementById(`${pref}-cat-buscador`);
  const btnSoloStock = document.getElementById(`${pref}-cat-solo-stock`);
  const selectOrden = document.getElementById(`${pref}-cat-orden`);
  const lista = document.getElementById(`${pref}-cat-lista`);
  const paginacion = document.getElementById(`${pref}-cat-paginacion`);

  let abortCtrl = null;
  let timer = null;
  let pagina = 1;
  let porPagina = 10;
  let orden = "defecto";
  let ultimaBusqueda = "";
  let items = [];

  const toggleStock = vincularToggleSoloStock(btnSoloStock, () => {
    pagina = 1;
    cargar(false, true);
  });

  function rerender() {
    if (lista && typeof opts.renderTabla === "function") opts.renderTabla(items, lista);
  }

  function cancelar() {
    clearTimeout(timer);
    if (abortCtrl) {
      abortCtrl.abort();
      abortCtrl = null;
    }
  }

  function cargar(mostrarLoader = false, scrollArriba = true) {
    if (!lista) return;
    const termino = buscador ? buscador.value.trim() : "";
    if (abortCtrl) abortCtrl.abort();
    abortCtrl = new AbortController();

    if (mostrarLoader || !lista.querySelector("table")) {
      lista.innerHTML = `<div class="catalogo-cargando">${escapeHtml(opts.textoCargando || "Cargando catálogo...")}</div>`;
    } else {
      lista.classList.add("catalogo-cargando-estado");
    }

    const soloStock = toggleStock.obtener();
    const params = new URLSearchParams({
      alm: String(opts.almCodigo || ""),
      q: termino,
      solo_stock: soloStock ? "1" : "0",
      orden,
      pagina: String(pagina),
      por_pagina: String(porPagina),
    });

    fetchJson(
      appUrl(`api/almacenes/catalogo?${params.toString()}`),
      { signal: abortCtrl.signal },
      "No se pudo cargar el catálogo.",
    )
      .then((res) => {
        if (!Array.isArray(res.articulos)) throw new Error("No se pudo cargar el catálogo.");
        ultimaBusqueda = termino;
        items = res.articulos;
        pagina = Number(res.pagina) || 1;
        porPagina = Number(res.por_pagina) || porPagina;
        rerender();
        if (paginacion) {
          paginacion.innerHTML = construirHtmlPaginacion({
            pagina,
            totalPaginas: Number(res.total_paginas) || 1,
            total: Number(res.total) || 0,
            porPagina,
            etiquetaItem: opts.etiquetaItem || "registros",
            sufijoExtra: opts.mostrarSufijoSoloStock && soloStock ? "(solo con stock)" : "",
          });
        }
        if (scrollArriba) lista.scrollTop = 0;
      })
      .catch((err) => {
        if (err && err.name === "AbortError") return;
        lista.innerHTML = `<div class="catalogo-error">${escapeHtml((err && err.message) || "Error al cargar catálogo.")}</div>`;
        if (paginacion) paginacion.innerHTML = "";
      })
      .finally(() => lista.classList.remove("catalogo-cargando-estado"));
  }

  if (buscador) {
    buscador.addEventListener("input", () => {
      clearTimeout(timer);
      timer = setTimeout(() => {
        const nuevoQ = buscador.value.trim();
        if (nuevoQ === ultimaBusqueda) return;
        pagina = 1;
        cargar(false, true);
      }, 280);
    });
    buscador.addEventListener("search", () => {
      clearTimeout(timer);
      if (buscador.value.trim() !== ultimaBusqueda) {
        pagina = 1;
        cargar(false, true);
      }
    });
  }

  if (selectOrden) {
    selectOrden.addEventListener("change", () => {
      orden = selectOrden.value || "defecto";
      pagina = 1;
      cargar(false, true);
    });
  }

  if (paginacion) {
    paginacion.addEventListener("click", (ev) => {
      const btn = ev.target.closest && ev.target.closest(".js-paginacion-btn[data-pagina]");
      if (!btn || btn.disabled) return;
      pagina = Number(btn.dataset.pagina) || 1;
      cargar(false, true);
    });
    paginacion.addEventListener("change", (ev) => {
      if (ev.target && ev.target.classList.contains("js-paginacion-tamano")) {
        porPagina = Number(ev.target.value) || 10;
        pagina = 1;
        cargar(false, true);
      }
    });
  }

  if (lista && typeof opts.alClickLista === "function") {
    lista.addEventListener("click", (ev) => opts.alClickLista(ev, items));
  }

  return {
    cargar,
    rerender,
    cancelar,
    obtenerItems: () => items,
    enfocarBuscador: () => {
      if (buscador) setTimeout(() => buscador.focus(), 60);
    },
  };
}

// Confirmación SweetAlert al cerrar sesión (Salir) en todas las vistas
document.addEventListener("click", function (e) {
  const enlaceLogout = e.target.closest && e.target.closest('a.btn-logout, a[href*="logout"]');
  if (!enlaceLogout || typeof Swal === "undefined") return;

  e.preventDefault();
  const destino = enlaceLogout.getAttribute("href");
  if (!destino) return;

  swalConfirmar({
    title: "¿Cerrar sesión?",
    text: "¿Estás seguro de que deseas cerrar sesión?",
    icon: "warning",
    confirmButtonColor: "#dc2626",
    confirmButtonText: "Sí, salir",
  }).then((res) => {
    if (res.isConfirmed) window.location.replace(destino);
  });
});
