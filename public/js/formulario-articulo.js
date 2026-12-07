// JavaScript compartido para formularios de artículos (crear.php y editar.php)
// Conserva selectores, validaciones, autocompletado y catálogo interactivo.

let consultaArticuloAbortController = null;

/**
 * Renderiza en el DOM la información de stock, clasificación y estado de un artículo.
 *
 * @param {Object|null} data Datos devueltos por consultar_articulo.php
 * @param {Object} [opciones] Configuración opcional
 */
function renderInfoArticulo(data, opciones = {}) {
  const infoContainer = document.getElementById("info_articulo");
  const sufijoUme = document.getElementById("sufijo-unidad-minimo");
  const esPorCategoria = Boolean(
    opciones.esPorCategoria || (data && data.modo_monitoreo === "categoria"),
  );

  const inputCat = document.getElementById("art_categoria");
  const inputFam = document.getElementById("art_familia");
  const inputTfa = document.getElementById("art_tipo_familia");

  if (!data || !infoContainer) {
    if (infoContainer) infoContainer.innerHTML = "";
    if (sufijoUme) sufijoUme.textContent = "";
    if (inputCat) inputCat.value = "";
    if (inputFam) inputFam.value = "";
    if (inputTfa) inputTfa.value = "";
    return;
  }

  if (!data.encontrado) {
    const msgNoEncontrado = esPorCategoria
      ? "Esta categoría no existe en el catálogo maestro (mae_linea)."
      : "Este artículo no existe en el catálogo maestro.";
    infoContainer.innerHTML =
      '<span class="badge badge-alerta badge-sm">No encontrado</span>' +
      (opciones.modo === "editar"
        ? ` <span class="alerta-articulo-error">${msgNoEncontrado}</span>`
        : "");
    if (sufijoUme) sufijoUme.textContent = "";
    if (inputCat) inputCat.value = "";
    if (inputFam) inputFam.value = "";
    if (inputTfa) inputTfa.value = "";
    return;
  }

  if (inputCat) inputCat.value = data.categoria || "";
  if (inputFam) inputFam.value = data.fam_nombre || "";
  if (inputTfa) inputTfa.value = data.tfa_nombre || "";

  const umeTexto = data.unidad_medida || "";
  if (sufijoUme) sufijoUme.textContent = umeTexto;

  const nombreHtml = `<span class="articulo-nombre-destacado">${escapeHtml(data.art_nombre || "")}</span>`;
  const stockTexto =
    data.stock_actual_formateado ||
    (data.stock_actual !== null && data.stock_actual !== undefined
      ? formatearNumeroDesglose(data.stock_actual, data.unidad_medida || "")
      : "0");
  const cantArticulos = Number(data.cant_articulos) || 0;
  const sufijoCant = esPorCategoria
    ? ` (${cantArticulos} ${cantArticulos === 1 ? "artículo" : "artículos"})`
    : "";
  const stockHtml = `<span class="articulo-stock-tag">Stock real: <strong>${escapeHtml(stockTexto)}</strong>${escapeHtml(sufijoCant)}</span>`;

  let estadoBadge = "";
  if (
    opciones.modo === "editar" &&
    opciones.codigoOriginal &&
    data.art_codigo === opciones.codigoOriginal
  ) {
    estadoBadge =
      '<span class="badge badge-activo badge-sm">En uso actualmente</span>';
  } else if (data.registrado) {
    if (data.disponible === 1) {
      estadoBadge = `<span class="badge badge-alerta badge-sm">${esPorCategoria ? "Ya está registrada" : "Ya está registrado"}</span>`;
    } else {
      const txt =
        opciones.modo === "crear"
          ? esPorCategoria
            ? "Inactiva (se reactivará)"
            : "Inactivo (se reactivará)"
          : esPorCategoria
            ? "Ya registrada (Inactiva)"
            : "Ya registrado (Inactivo)";
      estadoBadge = `<span class="badge badge-inactivo badge-sm">${txt}</span>`;
    }
  }

  infoContainer.innerHTML = `
        <div class="info-articulo-fila">
            ${estadoBadge}
            ${nombreHtml}
            ${stockHtml}
        </div>
    `;
}

/**
 * Consulta un artículo o categoría al backend (consultar_articulo.php) y actualiza la vista.
 *
 * @param {string} codigo Código de artículo o categoría
 * @param {string} almCodigo Código del almacén activo
 * @param {Object} [opciones]
 * @returns {Promise<Object|null>}
 */
function consultarArticulo(codigo, almCodigo, opciones = {}) {
  codigo = (codigo || "").trim();
  const esPorCategoria = Boolean(opciones.esPorCategoria);
  const infoContainer = document.getElementById("info_articulo");
  const artInput = document.getElementById("art_codigo");

  if (!codigo) {
    if (consultaArticuloAbortController) {
      consultaArticuloAbortController.abort();
      consultaArticuloAbortController = null;
    }
    renderInfoArticulo(null, opciones);
    if (opciones.onData) opciones.onData(null);
    return Promise.resolve(null);
  }

  if (infoContainer) {
    infoContainer.innerHTML = `<span class="texto-buscando">${esPorCategoria ? "Buscando categoría..." : "Buscando artículo..."}</span>`;
  }

  if (consultaArticuloAbortController) {
    consultaArticuloAbortController.abort();
  }
  consultaArticuloAbortController = new AbortController();

  const url = `consultar_articulo.php?codigo=${encodeURIComponent(codigo)}&alm=${encodeURIComponent(almCodigo || "")}`;

  return fetch(url, { signal: consultaArticuloAbortController.signal })
    .then((res) => res.json())
    .then((data) => {
      if (artInput && artInput.value.trim() !== codigo) {
        return null;
      }
      renderInfoArticulo(data, opciones);
      if (opciones.onData) opciones.onData(data);
      return data;
    })
    .catch((err) => {
      if (err && err.name === "AbortError") {
        return null;
      }
      if (infoContainer) infoContainer.innerHTML = "";
      if (opciones.onData) opciones.onData(null);
      return null;
    });
}

/**
 * Abre el modal interactivo de catálogo de artículos con búsqueda en BD (debounce 300ms),
 * filtro de artículos únicamente con stock, ordenamiento y paginación.
 *
 * @param {string} almCodigo Código del almacén
 * @param {string} almNombre Nombre descriptivo del almacén
 */
function mostrarModalCatalogo(
  almCodigo,
  almNombre,
  almEtiqueta = "",
  esPorCategoria = false,
) {
  if (typeof Swal === "undefined") return;

  const etiquetaMostrar = (almEtiqueta || almCodigo || "").trim();
  const prefijoAlmacen = etiquetaMostrar.includes(",")
    ? "Almacenes"
    : "Almacén";
  const tituloCatalogo = esPorCategoria
    ? "Catálogo de Categorías"
    : "Catálogo de Artículos";
  const subtituloCatalogo = esPorCategoria
    ? "Buscar categoría por código o nombre"
    : "Buscar artículo por código o nombre";
  const placeholderCatalogo = esPorCategoria
    ? "044 | MB COLORES"
    : "020100149 | AMARILLO HUEVO";
  const titleSoloStock = esPorCategoria
    ? "Mostrar únicamente categorías con stock físico mayor a cero"
    : "Mostrar únicamente artículos con stock físico mayor a cero";
  const textoCargando = esPorCategoria
    ? "Cargando categorías..."
    : "Cargando artículos...";

  let paginaActual = 1;
  let porPaginaActual = 10;
  let soloConStock = false;
  let ordenStock = "defecto";
  let busquedaConsultada = "";
  let timerBusqueda = null;
  let abortController = null;
  let controladorDesglose = null;
  let itemsPaginaActual = [];

  const htmlVistaDesglose = esPorCategoria
    ? `
            <div id="swal-vista-desglose" class="catalogo-desglose-vista" style="display: none;">
                <div class="catalogo-desglose-barra-top">
                    <div class="catalogo-desglose-barra-izq">
                        <button type="button" id="swal-cat-desglose-volver" class="btn btn-secundario btn-desglose-volver">
                            ← Volver al catálogo
                        </button>
                        <div id="swal-cat-desglose-titulo" class="catalogo-desglose-titulo"></div>
                    </div>
                    <div id="swal-cat-desglose-accion"></div>
                </div>
                ${construirHtmlPanelDesglose("swal-cat-desglose")}
            </div>
        `
    : "";

  Swal.fire({
    title: `${tituloCatalogo} (${prefijoAlmacen} ${escapeHtml(etiquetaMostrar)} - ${escapeHtml(almNombre)})`,
    html: `
            <div class="catalogo-modal">
                <div id="swal-vista-catalogo">
                    <p class="catalogo-subtitulo">
                        ${subtituloCatalogo}
                    </p>
                    <div class="catalogo-controles">
                        <input type="search" id="swal-buscador-catalogo" class="swal2-input catalogo-buscador" placeholder="${placeholderCatalogo}" autocomplete="off">
                        <button type="button" id="swal-btn-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false" title="${titleSoloStock}">
                            Solo con stock
                        </button>
                        <div class="catalogo-orden">
                            <label for="swal-orden-stock" class="catalogo-orden-label">Ordenar:</label>
                            <select id="swal-orden-stock" class="catalogo-orden-select">
                                <option value="defecto">Por defecto (Código)</option>
                                <option value="desc">Stock: mayor a menor (↓)</option>
                                <option value="asc">Stock: menor a mayor (↑)</option>
                            </select>
                        </div>
                    </div>
                    <div id="swal-lista-catalogo" class="catalogo-lista">
                        <div class="catalogo-cargando">
                            ${textoCargando}
                        </div>
                    </div>
                    <div id="swal-paginacion-catalogo"></div>
                </div>
                ${htmlVistaDesglose}
            </div>
        `,
    width: "min(1160px, 96vw)",
    customClass: { popup: "swal-catalogo-ancho" },
    showConfirmButton: false,
    showCloseButton: true,
    didClose: () => {
      clearTimeout(timerBusqueda);
      if (abortController) {
        abortController.abort();
        abortController = null;
      }
      if (controladorDesglose) {
        controladorDesglose.cancelar();
        controladorDesglose = null;
      }
    },
    didOpen: () => {
      const vistaCatalogo = document.getElementById("swal-vista-catalogo");
      const vistaDesglose = document.getElementById("swal-vista-desglose");
      const buscador = document.getElementById("swal-buscador-catalogo");
      const btnSoloStock = document.getElementById("swal-btn-solo-stock");
      const lista = document.getElementById("swal-lista-catalogo");
      const paginacionContenedor = document.getElementById(
        "swal-paginacion-catalogo",
      );
      const selectorOrden = document.getElementById("swal-orden-stock");
      const btnVolverDesglose = document.getElementById(
        "swal-cat-desglose-volver",
      );
      const desgloseTituloEl = document.getElementById(
        "swal-cat-desglose-titulo",
      );
      const desgloseAccionEl = document.getElementById(
        "swal-cat-desglose-accion",
      );
      controladorDesglose = esPorCategoria
        ? crearControladorDesgloseCategoria("swal-cat-desglose", {
            usarCache: true,
          })
        : null;

      function renderizarTabla(items) {
        itemsPaginaActual = Array.isArray(items) ? items : [];

        if (itemsPaginaActual.length === 0) {
          const tieneFiltros =
            soloConStock || (buscador && buscador.value.trim() !== "");
          const mensajeVacio = esPorCategoria
            ? tieneFiltros
              ? "No se encontraron categorías que coincidan con los filtros aplicados."
              : "No hay categorías pendientes de configurar en este almacén."
            : tieneFiltros
              ? "No se encontraron artículos que coincidan con los filtros aplicados."
              : "No hay artículos pendientes de configurar en este almacén.";
          lista.innerHTML = `<div class="catalogo-vacio">${mensajeVacio}</div>`;
          return;
        }

        const codigoActualEnFormulario = (
          document.getElementById("art_codigo")?.value || ""
        ).trim();

        const thColumnaIntermedia = esPorCategoria
          ? '<th class="catalogo-th-articulos">Artículos</th>'
          : '<th class="catalogo-th-clasificacion">Clasificación</th>';

        let html = '<table class="catalogo-tabla">';
        html += `
                    <thead>
                        <tr>
                            <th class="catalogo-th-codigo">Código</th>
                            <th>${esPorCategoria ? "Categoría" : "Artículo"}</th>
                            ${thColumnaIntermedia}
                            <th class="catalogo-th-stock">
                                <span class="catalogo-th-stock-wrap">
                                    <span>Stock real</span>
                                    <button type="button" id="th-sort-stock-modal" class="catalogo-btn-orden-stock" title="Ordenar por stock real">
                                        <svg class="icono-filtro" viewBox="0 0 16 16" width="12" height="12" fill="currentColor">
                                            <path d="M1.5 2.5a.5.5 0 0 1 .5-.5h12a.5.5 0 0 1 .38.82L9 8.24V13.5a.5.5 0 0 1-.76.42l-2-1.25A.5.5 0 0 1 6 12.25V8.24L1.62 2.82a.5.5 0 0 1-.12-.32z"></path>
                                        </svg>
                                    </button>
                                </span>
                            </th>
                            <th class="catalogo-th-accion">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                `;

        itemsPaginaActual.forEach((art) => {
          const esEnUso =
            codigoActualEnFormulario !== "" &&
            art.codigo === codigoActualEnFormulario;
          const cantArt = Number(art.cant_articulos) || 0;
          const celdaIntermedia = esPorCategoria
            ? cantArt > 0
              ? `<button type="button" class="btn btn-desglose js-ver-desglose-catalogo" data-codigo="${escapeHtml(art.codigo)}" data-nombre="${escapeHtml(art.nombre)}" title="Ver los ${cantArt} ${cantArt === 1 ? "artículo" : "artículos"} incluidos en esta categoría">Ver artículos (${cantArt})</button>`
              : '<span class="badge badge-sin-datos" title="Sin movimientos registrados">0 artículos</span>'
            : `<div class="catalogo-meta">
                   <div class="catalogo-meta-fila"><span class="catalogo-meta-clave">Categoría:</span> <strong class="catalogo-meta-valor">${escapeHtml(art.categoria || "-")}</strong></div>
                   <div class="catalogo-meta-fila"><span class="catalogo-meta-clave">Familia:</span> <strong class="catalogo-meta-valor">${escapeHtml(art.fam_nombre || "-")}</strong></div>
                   <div class="catalogo-meta-fila"><span class="catalogo-meta-clave">Tipo fam:</span> <strong class="catalogo-meta-valor">${escapeHtml(art.tfa_nombre || "-")}</strong></div>
               </div>`;
          const claseCeldaIntermedia = esPorCategoria
            ? "catalogo-celda-articulos"
            : "catalogo-celda-clasificacion";

          html += `
                        <tr class="fila-catalogo-modal">
                            <td class="catalogo-celda-codigo">
                                ${escapeHtml(art.codigo)}
                            </td>
                            <td class="catalogo-celda-nombre">
                                ${escapeHtml(art.nombre)}
                            </td>
                            <td class="${claseCeldaIntermedia}">
                                ${celdaIntermedia}
                            </td>
                            <td class="catalogo-celda-stock">
                                <span class="articulo-stock-tag">
                                    ${escapeHtml(formatearStockOCero(art.stock_actual, art.stock_formateado || "", art.unidad_medida || ""))}
                                </span>
                            </td>
                            <td class="catalogo-celda-accion">
                                ${
                                  esEnUso
                                    ? `<span class="badge badge-activo badge-sm">En uso</span>`
                                    : `<button type="button" class="btn btn-primario btn-elegir-art" data-codigo="${escapeHtml(art.codigo)}">Elegir</button>`
                                }
                            </td>
                        </tr>
                    `;
        });

        html += "</tbody></table>";
        lista.innerHTML = html;
      }

      function seleccionarElementoCatalogo(cod) {
        if (!cod) return;
        const inp = document.getElementById("art_codigo");
        const artObj = itemsPaginaActual.find((x) => x.codigo === cod) || null;
        if (artObj) {
          const inputCat = document.getElementById("art_categoria");
          const inputFam = document.getElementById("art_familia");
          const inputTfa = document.getElementById("art_tipo_familia");
          if (inputCat) inputCat.value = artObj.categoria || "";
          if (inputFam) inputFam.value = artObj.fam_nombre || "";
          if (inputTfa) inputTfa.value = artObj.tfa_nombre || "";
        }
        if (inp) {
          inp.value = cod;
          inp.dispatchEvent(new Event("input", { bubbles: true }));
          const inpStock = document.getElementById("stock_minimo");
          if (inpStock) inpStock.focus();
        }
        Swal.close();
      }

      function volverAlCatalogo() {
        if (controladorDesglose) {
          controladorDesglose.cancelar();
        }
        if (vistaDesglose) vistaDesglose.style.display = "none";
        if (vistaCatalogo) vistaCatalogo.style.display = "";
        if (buscador) {
          setTimeout(() => buscador.focus(), 40);
        }
      }

      function abrirVistaDesglose(linCodigo, linNombre) {
        if (
          !esPorCategoria ||
          !vistaCatalogo ||
          !vistaDesglose ||
          !linCodigo ||
          !controladorDesglose
        )
          return;

        vistaCatalogo.style.display = "none";
        vistaDesglose.style.display = "";

        if (desgloseTituloEl) {
          desgloseTituloEl.textContent = linNombre
            ? `Artículos de ${linNombre} (${linCodigo})`
            : `Artículos de la categoría ${linCodigo}`;
        }

        const codigoActualEnFormulario = (
          document.getElementById("art_codigo")?.value || ""
        ).trim();
        const esEnUso =
          codigoActualEnFormulario !== "" &&
          linCodigo === codigoActualEnFormulario;

        if (desgloseAccionEl) {
          desgloseAccionEl.innerHTML = esEnUso
            ? '<span class="badge badge-activo badge-sm">En uso</span>'
            : `<button type="button" id="swal-cat-desglose-elegir" class="btn btn-primario btn-elegir-art" data-codigo="${escapeHtml(linCodigo)}">Elegir esta categoría</button>`;
        }

        controladorDesglose.cargar(linCodigo, almCodigo || "");
      }

      function cargarCatalogo(opciones = {}) {
        const termino = buscador ? buscador.value.trim() : "";

        if (abortController) {
          abortController.abort();
        }
        abortController = new AbortController();

        if (!lista.querySelector("table")) {
          lista.innerHTML = `<div class="catalogo-cargando">${textoCargando}</div>`;
        } else {
          lista.classList.add("catalogo-cargando-estado");
        }

        const params = new URLSearchParams({
          catalogo: "1",
          alm: almCodigo || "",
          q: termino,
          solo_stock: soloConStock ? "1" : "0",
          orden: ordenStock,
          pagina: String(paginaActual),
          por_pagina: String(porPaginaActual),
        });

        fetch(`consultar_articulo.php?${params.toString()}`, {
          signal: abortController.signal,
        })
          .then((r) => r.json())
          .then((res) => {
            if (!res || !res.exito || !Array.isArray(res.articulos)) {
              throw new Error(
                (res && res.error) || "No se pudo cargar el catálogo.",
              );
            }

            busquedaConsultada = termino;
            paginaActual = Number(res.pagina) || 1;
            porPaginaActual = Number(res.por_pagina) || porPaginaActual;

            renderizarTabla(res.articulos);

            if (
              paginacionContenedor &&
              typeof construirHtmlPaginacion === "function"
            ) {
              paginacionContenedor.innerHTML = construirHtmlPaginacion({
                pagina: paginaActual,
                totalPaginas: Number(res.total_paginas) || 1,
                total: Number(res.total) || 0,
                porPagina: porPaginaActual,
                etiquetaItem: esPorCategoria ? "categorías" : "artículos",
                sufijoExtra: soloConStock ? "(solo con stock)" : "",
              });
            }

            if (opciones.scrollArriba) {
              lista.scrollTop = 0;
            }
          })
          .catch((err) => {
            if (err && err.name === "AbortError") {
              return;
            }
            lista.innerHTML = `<div class="catalogo-error">Error: ${escapeHtml((err && err.message) || "No se pudo cargar el catálogo.")}</div>`;
            if (paginacionContenedor) {
              paginacionContenedor.innerHTML = "";
            }
          })
          .finally(() => {
            lista.classList.remove("catalogo-cargando-estado");
          });
      }

      lista.addEventListener("click", function (e) {
        const thSort = e.target.closest
          ? e.target.closest("#th-sort-stock-modal")
          : null;
        if (thSort) {
          if (ordenStock === "defecto") {
            ordenStock = "desc";
          } else if (ordenStock === "desc") {
            ordenStock = "asc";
          } else {
            ordenStock = "defecto";
          }
          if (selectorOrden) selectorOrden.value = ordenStock;
          paginaActual = 1;
          cargarCatalogo({ scrollArriba: true });
          return;
        }

        const btnDesglose = e.target.closest
          ? e.target.closest(".js-ver-desglose-catalogo")
          : null;
        if (btnDesglose) {
          const codCat = btnDesglose.getAttribute("data-codigo") || "";
          const nomCat = btnDesglose.getAttribute("data-nombre") || "";
          abrirVistaDesglose(codCat, nomCat);
          return;
        }

        const btnElegir = e.target.closest
          ? e.target.closest(".btn-elegir-art")
          : null;
        if (btnElegir) {
          seleccionarElementoCatalogo(btnElegir.getAttribute("data-codigo"));
        }
      });

      if (btnVolverDesglose) {
        btnVolverDesglose.addEventListener("click", volverAlCatalogo);
      }

      if (desgloseAccionEl) {
        desgloseAccionEl.addEventListener("click", function (e) {
          const btnElegirCat = e.target.closest
            ? e.target.closest("#swal-cat-desglose-elegir")
            : null;
          if (btnElegirCat) {
            seleccionarElementoCatalogo(
              btnElegirCat.getAttribute("data-codigo"),
            );
          }
        });
      }

      if (paginacionContenedor) {
        paginacionContenedor.addEventListener("click", function (e) {
          const btn = e.target.closest
            ? e.target.closest(".js-paginacion-btn[data-pagina]")
            : null;
          if (!btn || btn.disabled) return;
          paginaActual = Number(btn.dataset.pagina) || 1;
          cargarCatalogo({ scrollArriba: true });
        });

        paginacionContenedor.addEventListener("change", function (e) {
          if (e.target && e.target.classList.contains("js-paginacion-tamano")) {
            porPaginaActual = Number(e.target.value) || 10;
            paginaActual = 1;
            cargarCatalogo({ scrollArriba: true });
          }
        });
      }

      if (btnSoloStock) {
        btnSoloStock.addEventListener("click", function () {
          soloConStock = !soloConStock;
          btnSoloStock.classList.toggle("activo", soloConStock);
          btnSoloStock.setAttribute(
            "aria-pressed",
            soloConStock ? "true" : "false",
          );
          btnSoloStock.textContent = soloConStock
            ? "✓ Solo con stock"
            : "Solo con stock";
          paginaActual = 1;
          cargarCatalogo({ scrollArriba: true });
        });
      }

      if (selectorOrden) {
        selectorOrden.value = ordenStock;
        selectorOrden.addEventListener("change", function () {
          ordenStock = this.value;
          paginaActual = 1;
          cargarCatalogo({ scrollArriba: true });
        });
      }

      if (buscador) {
        buscador.addEventListener("input", function () {
          clearTimeout(timerBusqueda);
          timerBusqueda = setTimeout(() => {
            const nuevoQ = buscador.value.trim();
            if (nuevoQ === busquedaConsultada) {
              return;
            }
            paginaActual = 1;
            cargarCatalogo({ scrollArriba: true });
          }, 300);
        });

        buscador.addEventListener("search", function () {
          clearTimeout(timerBusqueda);
          const nuevoQ = buscador.value.trim();
          if (nuevoQ !== busquedaConsultada) {
            paginaActual = 1;
            cargarCatalogo({ scrollArriba: true });
          }
        });

        buscador.addEventListener("keydown", function (e) {
          if (e.key === "Enter") {
            e.preventDefault();
            clearTimeout(timerBusqueda);
            const nuevoQ = buscador.value.trim();
            if (nuevoQ !== busquedaConsultada) {
              paginaActual = 1;
              cargarCatalogo({ scrollArriba: true });
            }
          }
        });

        setTimeout(() => buscador.focus(), 80);
      }

      cargarCatalogo();
    },
  });
}

/**
 * Inicializa el comportamiento de un formulario de artículo (crear o editar).
 *
 * @param {Object} config
 * @param {'crear'|'editar'} config.modo
 * @param {string} config.almCodigo Código del almacén actual
 * @param {string} [config.almNombre] Nombre descriptivo del almacén
 * @param {string} [config.artOriginal] Código original del artículo (en edición)
 * @param {string} [config.artNombre] Nombre original del artículo (en edición)
 */
function iniciarFormularioArticulo(config) {
  const modo = config.modo || "crear";
  const almCodigo = config.almCodigo || "";
  const almEtiqueta = config.almEtiqueta || almCodigo;
  const almNombre = config.almNombre || "";
  const artOriginal = config.artOriginal || "";
  const nombreOriginal = config.artNombre || "";
  const esPorCategoria = Boolean(config.esPorCategoria);

  // Si la página tiene botón para el modal de catálogo, vincular función global
  window.abrirModalCatalogo = function () {
    mostrarModalCatalogo(almCodigo, almNombre, almEtiqueta, esPorCategoria);
  };

  const form = document.querySelector(".formulario");
  const artInput = document.getElementById("art_codigo");
  let debounceTimer = null;
  let currentArtData = null;

  function crearSelectorArticulosFormulario() {
    const bloqueEl = document.getElementById("bloque-articulos-categoria");
    const listaEl = document.getElementById("lista-articulos-cat-form");
    const resumenEl = document.getElementById("form-articulos-resumen");
    const filtroEl = document.getElementById("filtro-articulos-cat-form");
    const btnTodosEl = document.getElementById("btn-form-arts-todos");
    const btnNingunoEl = document.getElementById("btn-form-arts-ninguno");
    const hiddenEnviada = document.getElementById(
      "articulos_seleccion_enviada",
    );
    const hiddenJson = document.getElementById("articulos_seleccion_json");

    if (!esPorCategoria || !bloqueEl || !listaEl) {
      return null;
    }

    let articulosLista = [];
    let linActual = "";
    let controlExistente = false;
    let unidadCategoria = "";
    let seleccionMapa = new Map();
    let abortCtrl = null;

    function sincronizarCamposOcultos() {
      if (!hiddenEnviada || !hiddenJson) return;
      if (!linActual || articulosLista.length === 0) {
        hiddenEnviada.value = "0";
        hiddenJson.value = "[]";
        return;
      }
      const payload = articulosLista.map((a) => ({
        lin_codigo: linActual,
        art_codigo: String(a.codigo || ""),
        estado: seleccionMapa.get(String(a.codigo || ""))
          ? "ACTIVO"
          : "EXCLUIDO",
      }));
      hiddenEnviada.value = "1";
      hiddenJson.value = JSON.stringify(payload);
    }

    function renderizar() {
      const q = filtroEl
        ? String(filtroEl.value || "")
            .trim()
            .toLowerCase()
        : "";
      let marcados = 0;
      let stockSel = 0;
      const umesSel = new Set();
      const umesTodas = new Set();

      articulosLista.forEach((a) => {
        const u = String(a.unidad_medida || "");
        if (u) umesTodas.add(u);
        if (seleccionMapa.get(String(a.codigo || ""))) {
          marcados++;
          stockSel += Number(a.stock_actual) || 0;
          if (u) umesSel.add(u);
        }
      });

      const umeMostrar =
        umesSel.size === 1
          ? Array.from(umesSel)[0]
          : umesSel.size === 0 && umesTodas.size === 1
            ? Array.from(umesTodas)[0]
            : unidadCategoria !== "MIX"
              ? unidadCategoria
              : "";

      if (resumenEl) {
        const stockFmt = formatearStockOCero(stockSel, "", umeMostrar);
        resumenEl.innerHTML = `Contando <strong>${marcados}</strong> de ${articulosLista.length} · Stock seleccionado: <strong>${escapeHtml(stockFmt)}</strong>`;
      }

      const filtrados = articulosLista.filter((a) => {
        if (!q) return true;
        return (
          String(a.codigo || "")
            .toLowerCase()
            .includes(q) ||
          String(a.nombre || "")
            .toLowerCase()
            .includes(q)
        );
      });

      if (filtrados.length === 0) {
        listaEl.innerHTML =
          '<div class="form-articulos-vacio">No hay artículos que coincidan con el filtro.</div>';
      } else {
        listaEl.innerHTML = filtrados
          .map((a) => {
            const cod = String(a.codigo || "");
            const checked = Boolean(seleccionMapa.get(cod));
            const est = String(a.estado_articulo || "").toUpperCase();
            let badgeHtml = "";
            if (controlExistente) {
              if (est === "PENDIENTE") {
                badgeHtml =
                  '<span class="badge-art-estado badge-art-pendiente">Pendiente</span>';
              } else if (est === "EXCLUIDO") {
                badgeHtml =
                  '<span class="badge-art-estado badge-art-excluido">Excluido</span>';
              } else {
                badgeHtml =
                  '<span class="badge-art-estado badge-art-activo">Activo</span>';
              }
            }
            const stockTxt = formatearStockOCero(
              Number(a.stock_actual) || 0,
              a.stock_formateado || "",
              a.unidad_medida || "",
            );
            return `
              <label class="form-articulos-item${checked ? "" : " form-articulos-item-off"}">
                <input type="checkbox" class="chk-art-contar js-form-chk-art" data-art="${escapeHtml(cod)}" ${checked ? "checked" : ""}>
                <span class="form-articulos-cod">${escapeHtml(cod)}</span>
                <span class="form-articulos-nom">${escapeHtml(a.nombre || "")}</span>
                ${badgeHtml}
                <span class="form-articulos-stock">${escapeHtml(stockTxt)}</span>
              </label>
            `;
          })
          .join("");
      }

      sincronizarCamposOcultos();
    }

    function limpiar() {
      if (abortCtrl) {
        abortCtrl.abort();
        abortCtrl = null;
      }
      articulosLista = [];
      linActual = "";
      seleccionMapa = new Map();
      bloqueEl.style.display = "none";
      listaEl.innerHTML = "";
      if (resumenEl) resumenEl.innerHTML = "";
      if (filtroEl) filtroEl.value = "";
      sincronizarCamposOcultos();
    }

    function cargar(linCodigo) {
      const cod = String(linCodigo || "").trim();
      if (!cod) {
        limpiar();
        return;
      }
      if (abortCtrl) abortCtrl.abort();
      abortCtrl = new AbortController();

      linActual = cod;
      bloqueEl.style.display = "block";
      if (resumenEl)
        resumenEl.textContent = "Cargando artículos de la categoría...";
      listaEl.innerHTML = '<div class="form-articulos-vacio">Cargando...</div>';

      const params = new URLSearchParams({
        desglose: "1",
        alm: almCodigo,
        codigo: cod,
      });

      fetch(`consultar_articulo.php?${params.toString()}`, {
        headers: {
          Accept: "application/json",
          "X-Requested-With": "XMLHttpRequest",
        },
        signal: abortCtrl.signal,
      })
        .then((r) => r.json())
        .then((data) => {
          if (!data || !data.exito || !data.tabla_articulos_disponible) {
            limpiar();
            return;
          }

          articulosLista = Array.isArray(data.articulos) ? data.articulos : [];
          controlExistente = Boolean(data.control_articulos_activo);
          unidadCategoria = String(data.unidad_medida || "");

          if (articulosLista.length === 0) {
            limpiar();
            return;
          }

          seleccionMapa = new Map();
          articulosLista.forEach((a) => {
            const c = String(a.codigo || "");
            if (!c) return;
            if (controlExistente) {
              seleccionMapa.set(
                c,
                String(a.estado_articulo || "").toUpperCase() === "ACTIVO",
              );
            } else {
              seleccionMapa.set(c, true);
            }
          });

          if (filtroEl) filtroEl.value = "";
          renderizar();
        })
        .catch((err) => {
          if (err && err.name === "AbortError") return;
          limpiar();
        });
    }

    listaEl.addEventListener("change", function (ev) {
      const chk = ev.target.closest
        ? ev.target.closest(".js-form-chk-art")
        : null;
      if (!chk) return;
      const c = String(chk.dataset.art || "");
      if (c) {
        seleccionMapa.set(c, Boolean(chk.checked));
        renderizar();
      }
    });

    if (filtroEl) {
      filtroEl.addEventListener("input", renderizar);
      filtroEl.addEventListener("search", renderizar);
    }

    if (btnTodosEl) {
      btnTodosEl.addEventListener("click", function () {
        articulosLista.forEach((a) => {
          const c = String(a.codigo || "");
          if (c) seleccionMapa.set(c, true);
        });
        renderizar();
      });
    }

    if (btnNingunoEl) {
      btnNingunoEl.addEventListener("click", function () {
        articulosLista.forEach((a) => {
          const c = String(a.codigo || "");
          if (c) seleccionMapa.set(c, false);
        });
        renderizar();
      });
    }

    return { cargar, limpiar };
  }

  const selectorArticulosForm = crearSelectorArticulosFormulario();

  if (artInput && modo === "crear") {
    artInput.addEventListener("input", function () {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(() => {
        consultarArticulo(artInput.value, almCodigo, {
          modo,
          codigoOriginal: artOriginal,
          esPorCategoria,
          onData: (d) => {
            currentArtData = d;
            if (selectorArticulosForm) {
              if (d && d.encontrado && d.art_codigo) {
                selectorArticulosForm.cargar(d.art_codigo);
              } else {
                selectorArticulosForm.limpiar();
              }
            }
          },
        });
      }, 300);
    });

    if (artInput.value.trim() !== "") {
      consultarArticulo(artInput.value, almCodigo, {
        modo,
        codigoOriginal: artOriginal,
        esPorCategoria,
        onData: (d) => {
          currentArtData = d;
          if (selectorArticulosForm) {
            if (d && d.encontrado && d.art_codigo) {
              selectorArticulosForm.cargar(d.art_codigo);
            } else {
              selectorArticulosForm.limpiar();
            }
          }
        },
      });
    }
  } else if (modo === "editar" && selectorArticulosForm && artOriginal) {
    selectorArticulosForm.cargar(artOriginal);
  }

  // Formateo automático con separador de miles en Stock mínimo (crear y editar)
  const selectGrupo = document.getElementById("id_grupo");
  const inputStockMin = document.getElementById("stock_minimo");
  const avisoGrupo = document.getElementById("aviso-stock-grupo");

  if (inputStockMin && typeof vincularInputEnteroConComas === "function") {
    vincularInputEnteroConComas(inputStockMin);
  }

  // Sincronización compartida: si se elige un grupo en crear.php o editar.php,
  // deshabilitar el campo Stock mínimo porque lo controla el grupo.
  if (selectGrupo && inputStockMin) {
    let stockIndividualPrevio = inputStockMin.value;

    function sincronizarEstadoStockPorGrupo() {
      const tieneGrupo = selectGrupo.value !== "";
      if (tieneGrupo) {
        if (!inputStockMin.disabled) {
          stockIndividualPrevio = inputStockMin.value;
        }
        const opt = selectGrupo.options[selectGrupo.selectedIndex];
        const rawGrpStock =
          opt && opt.dataset.stockMinimo
            ? opt.dataset.stockMinimo
            : stockIndividualPrevio || "0";
        inputStockMin.value =
          typeof formatearEnteroComas === "function"
            ? formatearEnteroComas(rawGrpStock)
            : rawGrpStock;
        inputStockMin.disabled = true;
        inputStockMin.required = false;
        if (avisoGrupo) avisoGrupo.style.display = "block";
      } else {
        inputStockMin.disabled = false;
        inputStockMin.required = true;
        inputStockMin.value =
          typeof formatearEnteroComas === "function"
            ? formatearEnteroComas(stockIndividualPrevio)
            : stockIndividualPrevio;
        if (avisoGrupo) avisoGrupo.style.display = "none";
      }
    }

    selectGrupo.addEventListener("change", sincronizarEstadoStockPorGrupo);
    sincronizarEstadoStockPorGrupo();
  }

  if (!form) return;

  let confirmado = false;

  form.addEventListener("submit", function (e) {
    if (confirmado) return;

    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }

    e.preventDefault();

    const artCodigo = artInput ? artInput.value.trim() : "";

    if (modo === "editar") {
      // En modo edición: el código es readonly y su nombre original ya vino renderizado
      if (nombreOriginal === "") {
        swalEntendido(
          "error",
          esPorCategoria ? "Categoría no encontrada" : "Artículo no encontrado",
          esPorCategoria
            ? `La categoría <strong>${escapeHtml(artCodigo)}</strong> no existe en el catálogo maestro (mae_linea).<br><br>No se puede asociar una alerta a una categoría inexistente.`
            : `El artículo <strong>${escapeHtml(artCodigo)}</strong> no existe en el catálogo maestro.<br><br>No se puede asociar una alerta a un artículo inexistente.`,
        );
        return;
      }

      const detalleArticulo = `<br><span class="swal-articulo-subtitulo">${escapeHtml(nombreOriginal)}</span>`;
      const textoObjetivoEdit = esPorCategoria ? "la categoría" : "el artículo";

      Swal.fire({
        title: "¿Guardar cambios?",
        html: `¿Estás seguro de que deseas actualizar la configuración para ${textoObjetivoEdit} <strong>${escapeHtml(artCodigo)}</strong>?${detalleArticulo}`,
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: COLOR_BTN_PRIMARIO,
        cancelButtonColor: "#64748b",
        confirmButtonText: "Sí, guardar cambios",
        cancelButtonText: "Cancelar",
        reverseButtons: true,
        focusCancel: true,
      }).then((result) => {
        if (result.isConfirmed) {
          confirmado = true;
          mostrarGuardando(
            "Actualizando registro...",
            "Guardando los cambios en la base de datos.",
          );
          form.submit();
        }
      });
      return;
    }

    // Modo CREAR
    const procesarConfirmacion = (data) => {
      if (
        !data ||
        typeof data !== "object" ||
        typeof data.encontrado !== "boolean"
      ) {
        Swal.fire({
          icon: "error",
          title: esPorCategoria
            ? "No se pudo consultar la categoría"
            : "No se pudo consultar el artículo",
          text: "No se recibió una respuesta válida del servidor. Intenta nuevamente.",
          confirmButtonText: "Entendido",
        });
        return;
      }

      const artNombre =
        data.encontrado && data.art_nombre ? data.art_nombre : "";

      const estaRegistrado = data.registrado;
      const disponible = data.disponible;
      const noEncontrado = !data.encontrado;

      // 1. Ya registrado y activo en cfg_alerta_stock_articulo / cfg_alerta_stock_categoria
      if (estaRegistrado && disponible === 1) {
        Swal.fire({
          icon: "warning",
          title: esPorCategoria
            ? "Categoría ya registrada"
            : "Artículo ya registrado",
          html: `${esPorCategoria ? "La categoría" : "El artículo"} <strong>${escapeHtml(artCodigo)}</strong>${artNombre ? `<br><small class="swal-articulo-subtitulo">${escapeHtml(artNombre)}</small>` : ""}<br><br><span class="swal-articulo-alerta">Ya cuenta con una configuración activa registrada.</span>`,
          confirmButtonColor: COLOR_BTN_PRIMARIO,
          confirmButtonText: "Entendido",
        });
        return;
      }

      // 2. Ya registrado pero inactivo (reactivación o mantener inactivo)
      if (estaRegistrado && disponible === 0) {
        const dispSelect = document.getElementById("disponible");
        const seraActivo = dispSelect ? dispSelect.value === "1" : true;
        const accionTexto = seraActivo
          ? esPorCategoria
            ? "reactivarla como <strong>activa</strong>"
            : "reactivarlo como <strong>activo</strong>"
          : esPorCategoria
            ? "actualizarla manteniéndola como <strong>inactiva</strong>"
            : "actualizarlo manteniéndolo como <strong>inactivo</strong>";

        Swal.fire({
          title: seraActivo
            ? "¿Reactivar configuración?"
            : "¿Actualizar configuración?",
          html: `${esPorCategoria ? "La categoría" : "El artículo"} <strong>${escapeHtml(artCodigo)}</strong>${artNombre ? `<br><small class="swal-articulo-subtitulo">${escapeHtml(artNombre)}</small>` : ""}<br><br>Ya se encuentra ${esPorCategoria ? "registrada pero está <strong>inactiva</strong>" : "registrado pero está <strong>inactivo</strong>"}.<br>¿Deseas ${accionTexto} con el nuevo stock mínimo?`,
          icon: "question",
          showCancelButton: true,
          confirmButtonColor: COLOR_BTN_PRIMARIO,
          cancelButtonColor: "#64748b",
          confirmButtonText: seraActivo ? "Sí, reactivar" : "Sí, guardar",
          cancelButtonText: "Cancelar",
          reverseButtons: true,
          focusCancel: true,
        }).then((result) => {
          if (result.isConfirmed) {
            ejecutarEnvio();
          }
        });
        return;
      }

      // 3. No encontrado en el catálogo maestro
      if (noEncontrado) {
        Swal.fire({
          icon: "error",
          title: esPorCategoria
            ? "Categoría no encontrada"
            : "Artículo no encontrado",
          html: `${esPorCategoria ? "La categoría" : "El artículo"} <strong>${escapeHtml(artCodigo)}</strong> no existe en el catálogo.<br><br>No se puede registrar una configuración de stock mínimo para ${esPorCategoria ? "una categoría inexistente" : "un artículo inexistente"}.<br>Utiliza el botón <strong>"Buscar en catálogo"</strong> para seleccionar ${esPorCategoria ? "una categoría válida" : "un artículo válido"}.`,
          confirmButtonColor: COLOR_BTN_PRIMARIO,
          confirmButtonText: "Entendido",
        });
        return;
      }

      // 4. Caso normal: encontrado y no registrado
      const detalleArticulo = artNombre
        ? `<span class="swal-articulo-destacado">${escapeHtml(artNombre)}</span>`
        : "";

      Swal.fire({
        title: "¿Guardar nuevo registro?",
        html: `¿Estás seguro de que deseas registrar esta configuración para ${esPorCategoria ? "la categoría" : "el artículo"} <strong>${detalleArticulo}<br>${escapeHtml(artCodigo)}</strong>?`,
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: COLOR_BTN_PRIMARIO,
        cancelButtonColor: "#64748b",
        confirmButtonText: "Sí, guardar",
        cancelButtonText: "Cancelar",
        reverseButtons: true,
        focusCancel: true,
      }).then((result) => {
        if (result.isConfirmed) {
          ejecutarEnvio();
        }
      });
    };

    function ejecutarEnvio() {
      confirmado = true;
      mostrarGuardando(
        "Guardando registro...",
        `Registrando ${esPorCategoria ? "categoría" : "artículo"} y stock mínimo en la base de datos.`,
      );
      form.submit();
    }

    if (currentArtData && currentArtData.art_codigo === artCodigo) {
      procesarConfirmacion(currentArtData);
    } else {
      consultarArticulo(artCodigo, almCodigo, {
        modo,
        codigoOriginal: artOriginal,
        esPorCategoria,
      }).then((data) => {
        currentArtData = data;
        procesarConfirmacion(data);
      });
    }
  });
}
