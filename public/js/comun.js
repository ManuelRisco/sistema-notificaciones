// Utilidades compartidas por todas las páginas (diseño unificado negro/blanco).

const COLOR_BTN_PRIMARIO = "#111318";
const COLOR_BTN_CANCELAR = "#64748b";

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

/**
 * Resuelve el nombre descriptivo de un almacén desde el mapa devuelto por el backend.
 *
 * @param {string} codAlm
 * @param {Object} [mapaNombres]
 * @returns {string}
 */
function obtenerNombreAlmacenDesglose(codAlm, mapaNombres = {}) {
  if (!mapaNombres || typeof mapaNombres !== "object") return "";
  const nombre = mapaNombres[codAlm];
  return typeof nombre === "string" ? nombre.trim() : "";
}

/**
 * Inicializa acumuladores de stock y costo ponderado por almacén físico.
 *
 * @param {string[]} almacenes
 * @returns {{ stockPorAlm: Object, costoSumaPorAlm: Object, costoCntPorAlm: Object }}
 */
function crearAcumuladorAlmacenesDesglose(almacenes) {
  const stockPorAlm = {};
  const costoSumaPorAlm = {};
  const costoCntPorAlm = {};
  almacenes.forEach((codAlm) => {
    stockPorAlm[codAlm] = 0;
    costoSumaPorAlm[codAlm] = 0;
    costoCntPorAlm[codAlm] = 0;
  });
  return { stockPorAlm, costoSumaPorAlm, costoCntPorAlm };
}

/**
 * Construye los encabezados <th> de Stock y Prom. Costo para cada almacén físico.
 *
 * @param {string[]} almacenes
 * @param {Object} [mapaNombres]
 * @param {Object} [opciones]
 * @param {string} [opciones.claseCol]
 * @param {boolean} [opciones.dobleLinea]
 * @returns {string}
 */
function construirThAlmacenesDesglose(almacenes, mapaNombres = {}, opciones = {}) {
  const claseCol = opciones.claseCol || "desglose-col-num";
  const dobleLinea = opciones.dobleLinea !== false;

  return almacenes
    .map((codAlm) => {
      const nombreAlm = obtenerNombreAlmacenDesglose(codAlm, mapaNombres);
      if (!dobleLinea) {
        return (
          `<th class="${claseCol}">${escapeHtml(nombreAlm ? `${nombreAlm} (${codAlm})` : codAlm)}</th>` +
          `<th class="${claseCol}" title="Prom. Costo ${escapeHtml(nombreAlm || codAlm)} (${escapeHtml(codAlm)})">Prom. Costo (${escapeHtml(codAlm)})</th>`
        );
      }
      const thStock = !nombreAlm
        ? `<th class="${claseCol}">Stock ${escapeHtml(codAlm)}</th>`
        : `<th class="${claseCol} desglose-th-almacen" title="Stock ${escapeHtml(nombreAlm)} (${escapeHtml(codAlm)})">` +
          `<span class="desglose-th-alm-nombre">${escapeHtml(nombreAlm)}</span>` +
          `<span class="desglose-th-alm-cod">(${escapeHtml(codAlm)})</span>` +
          `</th>`;
      const thCosto =
        `<th class="${claseCol} desglose-th-almacen" title="Prom. Costo ${escapeHtml(nombreAlm || codAlm)} (${escapeHtml(codAlm)})">` +
        `<span class="desglose-th-alm-nombre">Prom. Costo</span>` +
        `<span class="desglose-th-alm-cod">(${escapeHtml(codAlm)})</span>` +
        `</th>`;
      return thStock + thCosto;
    })
    .join("");
}

/**
 * Construye las celdas <td> de Stock y Prom. Costo por almacén para un artículo,
 * y opcionalmente acumula los valores en el acumulador de totales.
 *
 * @param {Object} art
 * @param {string[]} almacenes
 * @param {Object} [opciones]
 * @param {string} [opciones.claseCol]
 * @param {Object|null} [opciones.acumulador]
 * @param {boolean} [opciones.sumar]
 * @returns {string}
 */
function construirCeldasAlmacenesDesglose(art, almacenes, opciones = {}) {
  const claseCol = opciones.claseCol || "desglose-col-num";
  const acum = opciones.acumulador || null;
  const sumar = Boolean(acum && opciones.sumar !== false);
  const ume = String(art.unidad_medida || "");

  return almacenes
    .map((codAlm) => {
      const infoAlm = art.stock_por_almacen && art.stock_por_almacen[codAlm];
      const valAlm = infoAlm ? Number(infoAlm.valor) || 0 : 0;
      const txtAlm = formatearStockOCero(
        valAlm,
        infoAlm && infoAlm.formateado ? infoAlm.formateado : "",
        ume,
      );
      const txtCostoAlm = formatearCostoDolar(
        infoAlm ? infoAlm.costo_dolar : null,
        infoAlm && infoAlm.costo_dolar_formateado
          ? infoAlm.costo_dolar_formateado
          : "",
      );
      if (sumar) {
        acum.stockPorAlm[codAlm] += valAlm;
        acum.costoSumaPorAlm[codAlm] += infoAlm
          ? Number(infoAlm.costo_dolar_suma) || 0
          : 0;
        acum.costoCntPorAlm[codAlm] += infoAlm
          ? Number(infoAlm.costo_dolar_cnt) || 0
          : 0;
      }
      const clsCero = Math.abs(valAlm) < 0.000001 ? " desglose-valor-cero" : "";
      const clsCeroCosto = txtCostoAlm === "-" ? " desglose-valor-cero" : "";
      return (
        `<td class="${claseCol}${clsCero}">${escapeHtml(txtAlm)}</td>` +
        `<td class="${claseCol}${clsCeroCosto}">${escapeHtml(txtCostoAlm)}</td>`
      );
    })
    .join("");
}

/**
 * Construye las celdas <td> del tfoot con stock total y Prom. Costo por almacén.
 *
 * @param {string[]} almacenes
 * @param {{ stockPorAlm: Object, costoSumaPorAlm: Object, costoCntPorAlm: Object }} acum
 * @param {string} [unidadFooter]
 * @param {string} [claseCol]
 * @returns {string}
 */
function construirTdsTotalesAlmacenesDesglose(
  almacenes,
  acum,
  unidadFooter = "",
  claseCol = "desglose-col-num",
) {
  return almacenes
    .map((codAlm) => {
      const promCostoAlm =
        acum.costoCntPorAlm[codAlm] > 0
          ? acum.costoSumaPorAlm[codAlm] / acum.costoCntPorAlm[codAlm]
          : null;
      return (
        `<td class="${claseCol}">${escapeHtml(formatearStockOCero(acum.stockPorAlm[codAlm], "", unidadFooter))}</td>` +
        `<td class="${claseCol}">${escapeHtml(formatearCostoDolar(promCostoAlm))}</td>`
      );
    })
    .join("");
}

/**
 * Renderiza la tabla HTML del desglose de artículos de una categoría dentro de un contenedor,
 * aplicando filtro de texto y el filtro booleano soloConStock.
 *
 * @param {HTMLElement|null} contenedorLista
 * @param {Object|null} datosDesglose
 * @param {Object} [opciones]
 * @param {string} [opciones.filtroTexto]
 * @param {boolean} [opciones.soloConStock]
 * @param {string} [opciones.linCodigo]
 * @param {boolean} [opciones.permitirGestionEstado]
 * @param {Map<string, boolean>} [opciones.seleccionMapa]
 * @param {function(): void} [opciones.alCambiarSeleccion]
 * @param {function(Array): void} [opciones.alGuardarSeleccion]
 */
function renderizarTablaDesgloseArticulos(
  contenedorLista,
  datosDesglose,
  opciones = {},
) {
  if (!contenedorLista || !datosDesglose) return;

  const almacenesLista = Array.isArray(datosDesglose.almacenes)
    ? datosDesglose.almacenes
    : [];
  const mapaNombres =
    datosDesglose.almacenes_nombres &&
    typeof datosDesglose.almacenes_nombres === "object"
      ? datosDesglose.almacenes_nombres
      : {};
  const articulosTodos = Array.isArray(datosDesglose.articulos)
    ? datosDesglose.articulos
    : [];
  const soloConStock = Boolean(opciones.soloConStock);
  const termino = String(opciones.filtroTexto || "")
    .trim()
    .toLowerCase();
  const controlActivo = Boolean(datosDesglose.control_articulos_activo);
  const tablaDisponible = Boolean(datosDesglose.tabla_articulos_disponible);
  const gestionSolicitada =
    typeof opciones.permitirGestionEstado === "function"
      ? Boolean(opciones.permitirGestionEstado())
      : Boolean(opciones.permitirGestionEstado);
  const permitirGestion =
    gestionSolicitada &&
    (controlActivo ||
      (Boolean(opciones.permitirSinControlPersistido) && tablaDisponible));
  const soloActivos =
    Boolean(opciones.soloActivos) && controlActivo && !permitirGestion;
  const mostrarColumnaEstado = controlActivo && !soloActivos;
  const articulosBase = soloActivos
    ? articulosTodos.filter(
        (art) => String(art.estado_articulo || "").toUpperCase() === "ACTIVO",
      )
    : articulosTodos;
  const linCodigoTabla = String(
    opciones.linCodigo || datosDesglose.lin_codigo || "",
  ).trim();
  const seleccionMapa =
    opciones.seleccionMapa instanceof Map ? opciones.seleccionMapa : null;

  function estaArticuloMarcado(art) {
    const cod = String(art.codigo || "");
    if (seleccionMapa && seleccionMapa.has(cod)) {
      return Boolean(seleccionMapa.get(cod));
    }
    return (
      !controlActivo ||
      String(art.estado_articulo || "").toUpperCase() === "ACTIVO"
    );
  }

  if (permitirGestion) {
    contenedorLista.__datosDesglose = datosDesglose;
    contenedorLista.__linCodigo = linCodigoTabla;
    contenedorLista.__seleccionMapa = seleccionMapa;
    contenedorLista.__alCambiarSeleccion =
      typeof opciones.alCambiarSeleccion === "function"
        ? opciones.alCambiarSeleccion
        : null;
    contenedorLista.__alGuardarSeleccion =
      typeof opciones.alGuardarSeleccion === "function"
        ? opciones.alGuardarSeleccion
        : null;

    if (contenedorLista.dataset.estadoBound !== "1") {
      contenedorLista.dataset.estadoBound = "1";

      contenedorLista.addEventListener("change", function (ev) {
        const mapa = contenedorLista.__seleccionMapa;
        if (!(mapa instanceof Map)) return;

        const chkUno = ev.target.closest(".js-chk-art-contar");
        if (chkUno) {
          const cod = String(chkUno.dataset.art || "");
          if (cod) {
            mapa.set(cod, Boolean(chkUno.checked));
            if (typeof contenedorLista.__alCambiarSeleccion === "function") {
              contenedorLista.__alCambiarSeleccion();
            }
          }
          return;
        }

        const chkTodos = ev.target.closest(".js-chk-art-todos");
        if (chkTodos) {
          const marcar = Boolean(chkTodos.checked);
          contenedorLista
            .querySelectorAll(".js-chk-art-contar")
            .forEach((el) => {
              const cod = String(el.dataset.art || "");
              if (cod) mapa.set(cod, marcar);
            });
          if (typeof contenedorLista.__alCambiarSeleccion === "function") {
            contenedorLista.__alCambiarSeleccion();
          }
        }
      });

      contenedorLista.addEventListener("click", function (ev) {
        const mapa = contenedorLista.__seleccionMapa;
        const datos = contenedorLista.__datosDesglose;
        const listaAll =
          datos && Array.isArray(datos.articulos) ? datos.articulos : [];

        const btnSelTodos = ev.target.closest(".js-sel-todos-desglose");
        if (btnSelTodos && mapa instanceof Map) {
          ev.preventDefault();
          listaAll.forEach((a) => {
            const c = String(a.codigo || "");
            if (c) mapa.set(c, true);
          });
          if (typeof contenedorLista.__alCambiarSeleccion === "function") {
            contenedorLista.__alCambiarSeleccion();
          }
          return;
        }

        const btnSelNinguno = ev.target.closest(".js-sel-ninguno-desglose");
        if (btnSelNinguno && mapa instanceof Map) {
          ev.preventDefault();
          listaAll.forEach((a) => {
            const c = String(a.codigo || "");
            if (c) mapa.set(c, false);
          });
          if (typeof contenedorLista.__alCambiarSeleccion === "function") {
            contenedorLista.__alCambiarSeleccion();
          }
          return;
        }

        const btnGuardar = ev.target.closest(".js-guardar-seleccion-desglose");
        if (
          btnGuardar &&
          typeof contenedorLista.__alGuardarSeleccion === "function"
        ) {
          ev.preventDefault();
          const linCod = contenedorLista.__linCodigo || "";
          const ctrlDatos = Boolean(datos && datos.control_articulos_activo);
          const seleccion = listaAll.map((a) => {
            const c = String(a.codigo || "");
            const marcado =
              mapa instanceof Map && mapa.has(c)
                ? Boolean(mapa.get(c))
                : !ctrlDatos ||
                  String(a.estado_articulo || "").toUpperCase() === "ACTIVO";
            return {
              lin_codigo: linCod,
              art_codigo: c,
              estado: marcado ? "ACTIVO" : "EXCLUIDO",
            };
          });
          contenedorLista.__alGuardarSeleccion(seleccion, datos);
        }
      });
    }
  } else {
    contenedorLista.__alCambiarSeleccion = null;
    contenedorLista.__alGuardarSeleccion = null;
  }

  const pendientesEnTabla = controlActivo
    ? articulosTodos.filter(
        (art) =>
          String(art.estado_articulo || "").toUpperCase() === "PENDIENTE",
      )
    : [];

  const filtrados = articulosBase.filter((art) => {
    if (soloConStock && (Number(art.stock_actual) || 0) <= 0) {
      return false;
    }
    if (termino !== "") {
      const cod = String(art.codigo || "").toLowerCase();
      const nom = String(art.nombre || "").toLowerCase();
      return cod.includes(termino) || nom.includes(termino);
    }
    return true;
  });

  if (filtrados.length === 0) {
    const msg =
      soloConStock || termino !== ""
        ? "No se encontraron artículos que coincidan con el filtro aplicado."
        : soloActivos
          ? "No hay artículos activos seleccionados en esta categoría."
          : "No hay artículos registrados en esta categoría.";
    contenedorLista.innerHTML = `<div class="catalogo-vacio">${msg}</div>`;
    return;
  }

  // Resumen global de selección sobre TODOS los artículos de la categoría (aunque haya filtro de texto)
  let totalMarcadosGlobal = 0;
  let stockMarcadoGlobal = 0;
  let hayCambiosPendientesGuardar = false;
  const unidadesGlobalMarcadas = new Set();
  const unidadesGlobalTodas = new Set();

  articulosTodos.forEach((art) => {
    const u = String(art.unidad_medida || "");
    if (u) unidadesGlobalTodas.add(u);
    const origActivo =
      String(art.estado_articulo || "").toUpperCase() === "ACTIVO";
    const marcado = permitirGestion
      ? estaArticuloMarcado(art)
      : !controlActivo || origActivo;
    if (marcado) {
      totalMarcadosGlobal++;
      stockMarcadoGlobal += Number(art.stock_actual) || 0;
      if (u) unidadesGlobalMarcadas.add(u);
    }
    if (
      permitirGestion &&
      (marcado !== origActivo ||
        String(art.estado_articulo || "").toUpperCase() === "PENDIENTE")
    ) {
      hayCambiosPendientesGuardar = true;
    }
  });

  const acumAlm = crearAcumuladorAlmacenesDesglose(almacenesLista);
  let sumaTotalVisible = 0;
  let sumaCostoVisible = 0;
  let cntCostoVisible = 0;
  let contadosVisibles = 0;
  const unidadesSet = new Set();
  const unidadesTodos = new Set();

  let filasHtml = "";
  filtrados.forEach((art) => {
    const ume = String(art.unidad_medida || "");
    const estadoArt = String(art.estado_articulo || "").toUpperCase();
    const estaMarcado = permitirGestion
      ? estaArticuloMarcado(art)
      : !controlActivo || estadoArt === "ACTIVO";

    if (ume) {
      unidadesTodos.add(ume);
      if (estaMarcado) {
        unidadesSet.add(ume);
      }
    }

    const stockTotalArt = Number(art.stock_actual) || 0;
    if (estaMarcado) {
      sumaTotalVisible += stockTotalArt;
      sumaCostoVisible += Number(art.costo_dolar_suma) || 0;
      cntCostoVisible += Number(art.costo_dolar_cnt) || 0;
      contadosVisibles++;
    }

    const celdasAlmHtml = construirCeldasAlmacenesDesglose(
      art,
      almacenesLista,
      { acumulador: acumAlm, sumar: estaMarcado },
    );

    const txtTotalArt = formatearStockOCero(
      stockTotalArt,
      art.stock_formateado || "",
      ume,
    );
    const claseCeroTot =
      Math.abs(stockTotalArt) < 0.000001 ? " desglose-valor-cero" : "";
    const valCostoArt = art.costo_dolar;
    const txtCostoArt = formatearCostoDolar(
      valCostoArt,
      art.costo_dolar_formateado || "",
    );
    const claseCeroCostoArt = txtCostoArt === "-" ? " desglose-valor-cero" : "";

    let celdaCheckHtml = "";
    let celdaEstadoHtml = "";
    let claseFilaEstado = "";

    if (permitirGestion) {
      celdaCheckHtml = `
                <td class="desglose-col-check">
                    <input
                        type="checkbox"
                        class="chk-art-contar js-chk-art-contar"
                        data-art="${escapeHtml(art.codigo || "")}"
                        ${estaMarcado ? "checked" : ""}
                        aria-label="Contar artículo ${escapeHtml(art.codigo || "")}"
                    >
                </td>
            `;
    }

    if (mostrarColumnaEstado) {
      if (estadoArt === "PENDIENTE") {
        claseFilaEstado = estaMarcado
          ? " fila-art-pendiente"
          : " fila-art-pendiente fila-art-no-contado";
        celdaEstadoHtml =
          '<td class="desglose-col-estado"><span class="badge-art-estado badge-art-pendiente">Pendiente</span></td>';
      } else if (estadoArt === "EXCLUIDO") {
        claseFilaEstado = estaMarcado ? "" : " fila-art-excluido";
        celdaEstadoHtml =
          '<td class="desglose-col-estado"><span class="badge-art-estado badge-art-excluido">Excluido</span></td>';
      } else {
        claseFilaEstado = estaMarcado ? "" : " fila-art-excluido";
        celdaEstadoHtml =
          '<td class="desglose-col-estado"><span class="badge-art-estado badge-art-activo">Activo</span></td>';
      }
    }

    filasHtml += `
            <tr class="fila-catalogo-modal${claseFilaEstado}">
                ${celdaCheckHtml}
                <td class="catalogo-celda-codigo">${escapeHtml(art.codigo)}</td>
                <td class="catalogo-celda-nombre">${escapeHtml(art.nombre)}</td>
                ${celdasAlmHtml}
                <td class="desglose-col-num desglose-col-total${claseCeroTot}">${escapeHtml(txtTotalArt)}</td>
                <td class="desglose-col-num${claseCeroCostoArt}">${escapeHtml(txtCostoArt)}</td>
                ${celdaEstadoHtml}
            </tr>
        `;
  });

  const unidadFooter =
    unidadesSet.size === 1
      ? Array.from(unidadesSet)[0]
      : unidadesSet.size === 0 && unidadesTodos.size === 1
        ? Array.from(unidadesTodos)[0]
        : datosDesglose.unidad_medida && datosDesglose.unidad_medida !== "MIX"
          ? datosDesglose.unidad_medida
          : "";

  const unidadGlobal =
    unidadesGlobalMarcadas.size === 1
      ? Array.from(unidadesGlobalMarcadas)[0]
      : unidadesGlobalMarcadas.size === 0 && unidadesGlobalTodas.size === 1
        ? Array.from(unidadesGlobalTodas)[0]
        : datosDesglose.unidad_medida && datosDesglose.unidad_medida !== "MIX"
          ? datosDesglose.unidad_medida
          : "";

  const thAlmacenesHtml = construirThAlmacenesDesglose(
    almacenesLista,
    mapaNombres,
  );
  const tdTotalesAlmHtml = construirTdsTotalesAlmacenesDesglose(
    almacenesLista,
    acumAlm,
    unidadFooter,
  );

  let etiquetaTotalVisibles;
  if (controlActivo && !soloActivos) {
    etiquetaTotalVisibles =
      contadosVisibles === 1 ? "1 contado" : `${contadosVisibles} contados`;
  } else {
    etiquetaTotalVisibles =
      filtrados.length === 1 ? "1 artículo" : `${filtrados.length} artículos`;
  }

  const todosVisiblesMarcados =
    permitirGestion &&
    filtrados.length > 0 &&
    contadosVisibles === filtrados.length;
  const thCheckHtml = permitirGestion
    ? `<th class="desglose-col-check" title="Seleccionar o desmarcar todos los visibles"><input type="checkbox" class="chk-art-contar js-chk-art-todos" ${todosVisiblesMarcados ? "checked" : ""} aria-label="Seleccionar todos los artículos visibles"></th>`
    : "";
  const thEstadoHtml = mostrarColumnaEstado
    ? '<th class="desglose-col-estado">Estado</th>'
    : "";
  const colspanInicioFooter = permitirGestion ? 3 : 2;
  const tdExtraFooter = mostrarColumnaEstado ? "<td></td>" : "";

  let barraSeleccionHtml = "";
  if (permitirGestion && linCodigoTabla !== "") {
    const cantP = pendientesEnTabla.length;
    const badgePend =
      cantP > 0
        ? `<span class="badge-art-estado badge-art-pendiente">${cantP} ${cantP === 1 ? "pendiente" : "pendientes"}</span>`
        : "";
    const stockSelTxt = formatearStockOCero(
      stockMarcadoGlobal,
      "",
      unidadGlobal,
    );
    const claseBtnGuardar = hayCambiosPendientesGuardar
      ? "btn-art-aprobar-todos btn-guardar-resaltado"
      : "btn-art-aprobar-todos";

    barraSeleccionHtml = `
            <div class="desglose-seleccion-barra">
                <div class="desglose-seleccion-info">
                    <span>Contando <strong>${totalMarcadosGlobal}</strong> de ${articulosTodos.length}</span>
                    <span>·</span>
                    <span>Stock seleccionado: <strong>${escapeHtml(stockSelTxt)}</strong></span>
                    ${badgePend}
                </div>
                <div class="desglose-seleccion-acciones">
                    <button type="button" class="btn-art-estado btn-art-excluir js-sel-todos-desglose">Todos</button>
                    <button type="button" class="btn-art-estado btn-art-excluir js-sel-ninguno-desglose">Ninguno</button>
                    <button type="button" class="btn-art-estado ${claseBtnGuardar} js-guardar-seleccion-desglose">
                        Guardar selección
                    </button>
                </div>
            </div>
        `;
  }

  const promCostoVisible =
    cntCostoVisible > 0 ? sumaCostoVisible / cntCostoVisible : null;
  const txtCostoFooter = formatearCostoDolar(promCostoVisible);

  contenedorLista.innerHTML = `
        ${barraSeleccionHtml}
        <table class="catalogo-tabla desglose-tabla">
            <thead>
                <tr>
                    ${thCheckHtml}
                    <th class="catalogo-th-codigo">Código</th>
                    <th class="catalogo-th-nombre">Artículo</th>
                    ${thAlmacenesHtml}
                    <th class="desglose-col-num">Stock Total</th>
                    <th class="desglose-col-num">Prom. Costo</th>
                    ${thEstadoHtml}
                </tr>
            </thead>
            <tbody>${filasHtml}</tbody>
            <tfoot>
                <tr class="desglose-footer-total">
                    <td colspan="${colspanInicioFooter}">TOTAL (${escapeHtml(etiquetaTotalVisibles)})</td>
                    ${tdTotalesAlmHtml}
                    <td class="desglose-col-num">${escapeHtml(formatearStockOCero(sumaTotalVisible, "", unidadFooter))}</td>
                    <td class="desglose-col-num">${escapeHtml(txtCostoFooter)}</td>
                    ${tdExtraFooter}
                </tr>
            </tfoot>
        </table>
    `;
}

/**
 * Construye el HTML base del panel de desglose (buscador, filtro "Solo con stock" y contenedor de tabla).
 *
 * @param {string} prefijoId Prefijo único para los IDs de controles del panel
 * @param {string} [textoInicial] Texto opcional inicial dentro del contenedor de tabla
 * @returns {string}
 */
function construirHtmlPanelDesglose(prefijoId, textoInicial = "") {
  const prefijo = escapeHtml(prefijoId);
  const contenidoInicial = textoInicial
    ? `<div class="catalogo-cargando">${escapeHtml(textoInicial)}</div>`
    : "";

  return `
        <div class="catalogo-controles">
            <input type="search" id="${prefijo}-buscador" class="swal2-input catalogo-buscador" placeholder="Buscar artículo por código o nombre..." autocomplete="off">
            <button type="button" id="${prefijo}-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false" title="Mostrar únicamente artículos con stock físico mayor a cero">
                Solo con stock
            </button>
        </div>
        <div id="${prefijo}-lista" class="catalogo-lista">${contenidoInicial}</div>
    `;
}

/**
 * Inicializa el controlador reutilizable del panel de desglose de artículos por categoría.
 * Gestiona eventos de búsqueda, toggle "Solo con stock", peticiones fetch y cancelación.
 *
 * @param {string} prefijoId Prefijo usado en construirHtmlPanelDesglose()
 * @param {Object} [opciones]
 * @param {boolean} [opciones.usarCache] Si true, memoriza resultados por código mientras viva la instancia
 * @returns {{ cargar: function(string, string): void, cancelar: function(): void }}
 */
function crearControladorDesgloseCategoria(prefijoId, opciones = {}) {
  const buscadorEl = document.getElementById(`${prefijoId}-buscador`);
  const btnSoloStockEl = document.getElementById(`${prefijoId}-solo-stock`);
  const listaEl = document.getElementById(`${prefijoId}-lista`);
  const cache = opciones.usarCache ? new Map() : null;

  let datosActuales = null;
  let soloConStock = false;
  let abortController = null;
  let ultimoCodigo = "";
  let ultimoAlmacen = "";
  let seleccionMapa = new Map();

  function inicializarSeleccion(data) {
    seleccionMapa = new Map();
    const arts = data && Array.isArray(data.articulos) ? data.articulos : [];
    const linCod = String(
      (data && data.lin_codigo) || ultimoCodigo || "",
    ).trim();
    const previa =
      typeof opciones.obtenerSeleccionInicial === "function"
        ? opciones.obtenerSeleccionInicial(linCod, data)
        : null;
    const ctrlAct = Boolean(data && data.control_articulos_activo);

    arts.forEach((art) => {
      const cod = String(art.codigo || "");
      if (!cod) return;
      if (previa instanceof Map && previa.has(cod)) {
        seleccionMapa.set(cod, Boolean(previa.get(cod)));
      } else if (ctrlAct) {
        seleccionMapa.set(
          cod,
          String(art.estado_articulo || "").toUpperCase() === "ACTIVO",
        );
      } else {
        seleccionMapa.set(cod, true);
      }
    });
  }

  function renderizar() {
    if (!datosActuales || !listaEl) return;
    renderizarTablaDesgloseArticulos(listaEl, datosActuales, {
      filtroTexto: buscadorEl ? buscadorEl.value : "",
      soloConStock,
      linCodigo: datosActuales.lin_codigo || ultimoCodigo,
      soloActivos: Boolean(opciones.soloActivos),
      permitirGestionEstado: opciones.permitirGestionEstado,
      permitirSinControlPersistido: Boolean(
        opciones.permitirSinControlPersistido,
      ),
      seleccionMapa,
      alCambiarSeleccion: renderizar,
      alGuardarSeleccion: opciones.alGuardarSeleccion,
    });
  }

  function reiniciarControles() {
    datosActuales = null;
    soloConStock = false;
    seleccionMapa = new Map();
    if (buscadorEl) {
      buscadorEl.value = "";
    }
    if (btnSoloStockEl) {
      btnSoloStockEl.classList.remove("activo");
      btnSoloStockEl.setAttribute("aria-pressed", "false");
      btnSoloStockEl.textContent = "Solo con stock";
    }
  }

  if (buscadorEl) {
    buscadorEl.addEventListener("input", renderizar);
    buscadorEl.addEventListener("search", renderizar);
  }

  if (btnSoloStockEl) {
    btnSoloStockEl.addEventListener("click", function () {
      soloConStock = !soloConStock;
      btnSoloStockEl.classList.toggle("activo", soloConStock);
      btnSoloStockEl.setAttribute(
        "aria-pressed",
        soloConStock ? "true" : "false",
      );
      btnSoloStockEl.textContent = soloConStock
        ? "✓ Solo con stock"
        : "Solo con stock";
      renderizar();
    });
  }

  function cancelar() {
    if (abortController) {
      abortController.abort();
      abortController = null;
    }
  }

  function cargar(linCodigo, almCodigo, forzarRecarga = false) {
    const codigo = String(linCodigo || "").trim();
    if (!codigo) return;

    ultimoCodigo = codigo;
    ultimoAlmacen = String(almCodigo || "");

    cancelar();
    if (!forzarRecarga) {
      reiniciarControles();
    } else {
      datosActuales = null;
    }

    if (!forzarRecarga && cache && cache.has(codigo)) {
      datosActuales = cache.get(codigo);
      inicializarSeleccion(datosActuales);
      renderizar();
      if (buscadorEl) {
        setTimeout(() => buscadorEl.focus(), 60);
      }
      return;
    }

    if (listaEl) {
      listaEl.innerHTML =
        '<div class="catalogo-cargando">Cargando artículos de la categoría...</div>';
    }

    const controller = new AbortController();
    abortController = controller;

    const params = new URLSearchParams({
      desglose: "1",
      alm: String(almCodigo || ""),
      codigo,
    });

    fetchJson(
      `consultar_articulo.php?${params.toString()}`,
      { signal: controller.signal },
      "No se pudo cargar el desglose de artículos.",
    )
      .then((data) => {
        if (controller.signal.aborted) return;
        if (abortController === controller) {
          abortController = null;
        }
        if (cache) {
          cache.set(codigo, data);
        }
        datosActuales = data;
        inicializarSeleccion(data);
        renderizar();
        if (buscadorEl) {
          setTimeout(() => buscadorEl.focus(), 60);
        }
      })
      .catch((err) => {
        if (err && err.name === "AbortError") return;
        if (abortController === controller) {
          abortController = null;
        }
        if (listaEl) {
          listaEl.innerHTML = `<div class="catalogo-error">Error: ${escapeHtml((err && err.message) || "No se pudo cargar el desglose.")}</div>`;
        }
      });
  }

  function recargar() {
    if (!ultimoCodigo) return;
    if (cache) {
      cache.delete(ultimoCodigo);
    }
    cargar(ultimoCodigo, ultimoAlmacen, true);
  }

  return {
    cargar,
    recargar,
    cancelar,
  };
}
