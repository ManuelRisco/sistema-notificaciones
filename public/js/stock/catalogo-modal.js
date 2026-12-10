// Modal interactivo de catálogo de artículos y categorías (usado en crear.php).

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

        fetchJson(
          appUrl(`api/consultar_articulo.php?${params.toString()}`),
          { signal: abortController.signal },
          "No se pudo cargar el catálogo.",
        )
          .then((res) => {
            if (!Array.isArray(res.articulos)) {
              throw new Error("No se pudo cargar el catálogo.");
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
