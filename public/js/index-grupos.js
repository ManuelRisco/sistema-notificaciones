// Modal de creación/edición de grupos de categorías y catálogo embebido (index.php).

function crearAbrirModalGrupoIndex(ctx) {
  const {
    almCodigoActivo,
    csrfTokenIndex,
    actualizarIndicadoresPendientes,
    enviarPeticionEstadoArticulos,
    cargarTablaIndex,
  } = ctx;

    function abrirModalGrupo(idGrupoEditar = null, preseleccionarLin = "") {
      const esEdicion = Boolean(idGrupoEditar);
      swalCargando(esEdicion ? "Cargando grupo..." : "Cargando categorías...");

      const params = new URLSearchParams({
        accion: "datos_modal_grupo",
        alm: almCodigoActivo,
      });
      if (esEdicion) {
        params.set("id_grupo", String(idGrupoEditar));
      }

      fetchJson(
        appUrl(`api/gestionar_grupos.php?${params.toString()}`),
        {},
        "No se pudieron cargar los datos del grupo.",
      )
        .then((data) => {
          const grupo = data.grupo || null;
          const categorias = Array.isArray(data.categorias)
            ? data.categorias
            : [];

          const nombreInit = grupo ? String(grupo.nombre || "").trim() : "";
          const stockMinInit = grupo
            ? String(grupo.stock_minimo || "0").trim()
            : "";
          const dispInit = grupo ? Number(grupo.disponible) : 1;
          const catsIniciales = categorias
            .filter((c) => Boolean(c.seleccionada))
            .map((c) => String(c.lin_codigo || "").trim())
            .sort();

          const normalizarNumeroComparacion = (val) => {
            const n = Number(String(val ?? "").trim());
            return Number.isFinite(n)
              ? String(Math.round(n))
              : String(val ?? "").trim();
          };

          let listaCatsHtml = "";
          if (categorias.length === 0) {
            listaCatsHtml =
              '<div class="modal-grupo-vacio">No hay categorías libres configuradas en este almacén. Primero registra categorías con "+ Nuevo registro".</div>';
          } else {
            listaCatsHtml = categorias
              .map((cat) => {
                const checked =
                  Boolean(cat.seleccionada) ||
                  (preseleccionarLin !== "" &&
                    cat.lin_codigo === preseleccionarLin);
                const textoBusqueda =
                  `${cat.lin_codigo} ${cat.lin_nombre}`.toLowerCase();
                const badgeEstado = cat.seleccionada
                  ? '<span class="badge-cat-en-grupo">En el grupo</span>'
                  : '<span class="badge-cat-sin-grupo">Sin grupo</span>';
                const stockNum = Number(cat.stock_actual) || 0;
                const stockTxt = formatearStockOCero(
                  stockNum,
                  cat.stock_formateado || "",
                  cat.unidad_medida || "",
                );
                return `
                            <label class="modal-grupo-cat-item" data-texto="${escapeHtml(textoBusqueda)}">
                                <input type="checkbox" class="js-chk-cat-grupo" value="${escapeHtml(cat.lin_codigo)}" data-stock="${stockNum}" data-unidad="${escapeHtml(cat.unidad_medida || "")}" ${checked ? "checked" : ""}>
                                <span class="modal-grupo-cat-cod">${escapeHtml(cat.lin_codigo)}</span>
                                <span class="modal-grupo-cat-nom">${escapeHtml(cat.lin_nombre)} ${badgeEstado}</span>
                                <button type="button" class="btn btn-desglose js-grp-ver-arts-lista" data-codigo="${escapeHtml(cat.lin_codigo)}" data-nombre="${escapeHtml(cat.lin_nombre)}" style="height:26px;padding:0 9px;font-size:11.5px;flex-shrink:0;" title="Elegir qué artículos contar en esta categoría">Seleccionar artículos</button>
                                <span class="modal-grupo-cat-stock">${escapeHtml(stockTxt)}</span>
                            </label>
                        `;
              })
              .join("");
          }

          let catAbortController = null;
          let catTimerBusqueda = null;
          let catPagina = 1;
          let catPorPagina = 10;
          let catSoloStock = false;
          let catOrden = "defecto";
          let catUltimaBusqueda = "";
          let catItemsPagina = [];
          let controladorDesgloseCat = null;
          const seleccionesPendientesGrupo = new Map();

          Swal.fire({
            title: esEdicion
              ? `Editar grupo: ${escapeHtml(nombreInit)}`
              : "Crear nuevo grupo",
            width: "min(1100px, 96vw)",
            customClass: { popup: "swal-catalogo-ancho" },
            html: `
                        <div id="swal-grp-vista-form" class="modal-grupo-form">
                            <div class="modal-grupo-campo">
                                <label for="swal-grp-nombre">Nombre del grupo</label>
                                <input type="text" id="swal-grp-nombre" maxlength="50" value="${escapeHtml(nombreInit)}" placeholder="Ej. USO PESADO" autocomplete="off">
                            </div>
                            <div class="modal-grupo-fila-2">
                                <div class="modal-grupo-campo">
                                    <label for="swal-grp-minimo">Stock mínimo del grupo</label>
                                    <input type="text" inputmode="numeric" id="swal-grp-minimo" maxlength="11" autocomplete="off" value="${escapeHtml(typeof formatearEnteroComas === "function" ? formatearEnteroComas(stockMinInit) : stockMinInit)}" placeholder="0">
                                </div>
                                <div class="modal-grupo-campo">
                                    <label for="swal-grp-disponible">Estado</label>
                                    <select id="swal-grp-disponible">
                                        <option value="1" ${dispInit === 1 ? "selected" : ""}>Disponible (Activo)</option>
                                        <option value="0" ${dispInit === 0 ? "selected" : ""}>No disponible (Inactivo)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="modal-grupo-campo">
                                <div class="modal-grupo-cats-header">
                                    <label for="swal-grp-buscar-cat">Categorías asignadas al grupo</label>
                                    <div class="modal-grupo-cats-acciones">
                                        <span id="swal-grp-contador" class="modal-grupo-contador"></span>
                                        <button type="button" id="swal-grp-btn-catalogo" class="btn btn-secundario btn-grp-catalogo" title="Buscar y agregar categorías directamente desde el catálogo maestro">
                                            + Buscar en catálogo
                                        </button>
                                    </div>
                                </div>
                                <input type="search" id="swal-grp-buscar-cat" class="modal-grupo-buscador" placeholder="Filtrar categoría por código o nombre..." autocomplete="off">
                                <div id="swal-grp-lista-cats" class="modal-grupo-cats-lista">
                                    ${listaCatsHtml}
                                </div>
                                <div id="swal-grp-resumen-total" class="desglose-grupo-resumen" style="margin-top:6px;margin-bottom:0;justify-content:space-between;">
                                    <span>TOTAL: <strong id="swal-grp-total-cats">0 categorías</strong></span>
                                    <span>Stock consolidado: <strong id="swal-grp-total-stock">-</strong></span>
                                </div>
                            </div>
                        </div>
                        <div id="swal-grp-vista-catalogo" class="catalogo-modal" style="display:none;text-align:left;">
                            <div class="catalogo-desglose-barra-top" style="margin-bottom:10px;">
                                <div class="catalogo-desglose-barra-izq">
                                    <button type="button" id="swal-grp-volver-form" class="btn btn-secundario btn-desglose-volver">
                                        ← Volver al grupo
                                    </button>
                                    <div class="catalogo-desglose-titulo">Catálogo de Categorías</div>
                                </div>
                            </div>
                            <div class="catalogo-controles">
                                <input type="search" id="swal-grp-cat-buscador" class="swal2-input catalogo-buscador" placeholder="044 | MB COLORES" autocomplete="off">
                                <button type="button" id="swal-grp-cat-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false">
                                    Solo con stock
                                </button>
                                <div class="catalogo-orden">
                                    <label for="swal-grp-cat-orden" class="catalogo-orden-label">Ordenar:</label>
                                    <select id="swal-grp-cat-orden" class="catalogo-orden-select">
                                        <option value="defecto">Por defecto (Código)</option>
                                        <option value="desc">Stock: mayor a menor (↓)</option>
                                        <option value="asc">Stock: menor a mayor (↑)</option>
                                    </select>
                                </div>
                            </div>
                            <div id="swal-grp-cat-lista" class="catalogo-lista">
                                <div class="catalogo-cargando">Cargando categorías...</div>
                            </div>
                            <div id="swal-grp-cat-paginacion"></div>
                        </div>
                        <div id="swal-grp-vista-desglose" class="catalogo-desglose-vista" style="display:none;text-align:left;">
                            <div class="catalogo-desglose-barra-top" style="margin-bottom:10px;">
                                <div class="catalogo-desglose-barra-izq">
                                    <button type="button" id="swal-grp-desglose-volver" class="btn btn-secundario btn-desglose-volver">
                                        ← Volver al catálogo
                                    </button>
                                    <div id="swal-grp-desglose-titulo" class="catalogo-desglose-titulo"></div>
                                </div>
                                <div id="swal-grp-desglose-accion"></div>
                            </div>
                            ${construirHtmlPanelDesglose("swal-grp-cat-desglose")}
                        </div>
                    `,
            showCancelButton: true,
            confirmButtonColor: COLOR_BTN_PRIMARIO,
            cancelButtonColor: "#64748b",
            confirmButtonText: esEdicion ? "Guardar cambios" : "Crear grupo",
            cancelButtonText: "Cancelar",
            reverseButtons: true,
            didClose: () => {
              clearTimeout(catTimerBusqueda);
              if (catAbortController) {
                catAbortController.abort();
                catAbortController = null;
              }
              if (controladorDesgloseCat) {
                controladorDesgloseCat.cancelar();
                controladorDesgloseCat = null;
              }
            },
            didOpen: () => {
              const vistaForm = document.getElementById("swal-grp-vista-form");
              const vistaCatalogo = document.getElementById(
                "swal-grp-vista-catalogo",
              );
              const vistaDesglose = document.getElementById(
                "swal-grp-vista-desglose",
              );
              const accionesSwal = Swal.getActions();
              const inpNom = document.getElementById("swal-grp-nombre");
              const inpBusq = document.getElementById("swal-grp-buscar-cat");
              const lista = document.getElementById("swal-grp-lista-cats");
              const contador = document.getElementById("swal-grp-contador");
              const totalCatsEl = document.getElementById(
                "swal-grp-total-cats",
              );
              const totalStockEl = document.getElementById(
                "swal-grp-total-stock",
              );
              const btnAbrirCat = document.getElementById(
                "swal-grp-btn-catalogo",
              );
              const btnVolverForm = document.getElementById(
                "swal-grp-volver-form",
              );
              const btnVolverCatDesglose = document.getElementById(
                "swal-grp-desglose-volver",
              );
              const desgloseTituloEl = document.getElementById(
                "swal-grp-desglose-titulo",
              );
              const desgloseAccionEl = document.getElementById(
                "swal-grp-desglose-accion",
              );

              const catBuscador = document.getElementById(
                "swal-grp-cat-buscador",
              );
              const catBtnSoloStock = document.getElementById(
                "swal-grp-cat-solo-stock",
              );
              const catSelectOrden =
                document.getElementById("swal-grp-cat-orden");
              const catLista = document.getElementById("swal-grp-cat-lista");
              const catPag = document.getElementById("swal-grp-cat-paginacion");

              function actualizarStockFilaCategoriaEnGrupo(
                linCod,
                stockValor,
                unidadStr,
              ) {
                if (!lista) return;
                const chkCat = lista.querySelector(
                  `.js-chk-cat-grupo[value="${CSS.escape(linCod)}"]`,
                );
                if (!chkCat) return;
                chkCat.dataset.stock = String(stockValor);
                if (unidadStr) chkCat.dataset.unidad = unidadStr;
                const filaLabel = chkCat.closest(".modal-grupo-cat-item");
                const stockSpan = filaLabel
                  ? filaLabel.querySelector(".modal-grupo-cat-stock")
                  : null;
                if (stockSpan) {
                  stockSpan.textContent = formatearStockOCero(
                    stockValor,
                    "",
                    unidadStr || chkCat.dataset.unidad || "",
                  );
                }
                actualizarContador();
              }

              controladorDesgloseCat = crearControladorDesgloseCategoria(
                "swal-grp-cat-desglose",
                {
                  usarCache: false,
                  permitirGestionEstado: () => origenDesglose === "form",
                  permitirSinControlPersistido: true,
                  obtenerSeleccionInicial: (linCod) =>
                    seleccionesPendientesGrupo.get(linCod) || null,
                  alGuardarSeleccion: async (seleccion, datosDesg) => {
                    if (!Array.isArray(seleccion) || seleccion.length === 0) {
                      return;
                    }
                    const linCod = String(
                      (datosDesg && datosDesg.lin_codigo) ||
                        (seleccion[0] && seleccion[0].lin_codigo) ||
                        "",
                    ).trim();
                    const mapaArts = new Map();
                    ((datosDesg && datosDesg.articulos) || []).forEach((a) => {
                      mapaArts.set(String(a.codigo || ""), a);
                    });

                    let nuevoStockCat = 0;
                    const umesSel = new Set();
                    const mapaBool = new Map();
                    seleccion.forEach((it) => {
                      const esActivo =
                        String(it.estado || "").toUpperCase() === "ACTIVO";
                      mapaBool.set(String(it.art_codigo || ""), esActivo);
                      if (esActivo) {
                        const objA = mapaArts.get(String(it.art_codigo || ""));
                        if (objA) {
                          nuevoStockCat += Number(objA.stock_actual) || 0;
                          if (objA.unidad_medida)
                            umesSel.add(String(objA.unidad_medida));
                        }
                      }
                    });
                    const umeCat =
                      umesSel.size === 1
                        ? Array.from(umesSel)[0]
                        : datosDesg &&
                            datosDesg.unidad_medida &&
                            datosDesg.unidad_medida !== "MIX"
                          ? String(datosDesg.unidad_medida)
                          : "";

                    if (datosDesg && datosDesg.control_articulos_activo) {
                      if (desgloseAccionEl) {
                        desgloseAccionEl.innerHTML =
                          '<span class="badge badge-inactivo badge-sm">Guardando...</span>';
                      }
                      try {
                        const fd = new FormData();
                        fd.append("csrf_token", csrfTokenIndex);
                        fd.append("accion", "guardar_seleccion");
                        fd.append("almacen", almCodigoActivo);
                        fd.append("seleccion", JSON.stringify(seleccion));

                        const resp = await enviarPeticionEstadoArticulos(fd);
                        seleccionesPendientesGrupo.delete(linCod);
                        actualizarStockFilaCategoriaEnGrupo(
                          linCod,
                          nuevoStockCat,
                          umeCat,
                        );
                        if (resp.conteos) {
                          actualizarIndicadoresPendientes(resp.conteos);
                        }
                        cargarTablaIndex();
                        controladorDesgloseCat.recargar();
                        if (desgloseAccionEl) {
                          desgloseAccionEl.innerHTML =
                            '<span class="badge badge-activo badge-sm">✓ Selección guardada</span>';
                        }
                      } catch (err) {
                        if (desgloseAccionEl) {
                          desgloseAccionEl.innerHTML = `<span class="badge badge-alerta badge-sm">${escapeHtml((err && err.message) || "Error al guardar")}</span>`;
                        }
                      }
                    } else {
                      seleccionesPendientesGrupo.set(linCod, mapaBool);
                      actualizarStockFilaCategoriaEnGrupo(
                        linCod,
                        nuevoStockCat,
                        umeCat,
                      );
                      if (desgloseAccionEl) {
                        desgloseAccionEl.innerHTML =
                          '<span class="badge badge-activo badge-sm">✓ Se guardará con el grupo</span>';
                      }
                    }
                  },
                },
              );

              function actualizarContador() {
                if (!lista) return;
                const marcadas = Array.from(
                  lista.querySelectorAll(".js-chk-cat-grupo:checked"),
                );
                const n = marcadas.length;
                if (contador) {
                  contador.textContent = `${n} ${n === 1 ? "seleccionada" : "seleccionadas"}`;
                }

                let sumaStock = 0;
                const unidades = new Set();
                marcadas.forEach((el) => {
                  sumaStock += Number(el.dataset.stock) || 0;
                  const u = String(el.dataset.unidad || "").trim();
                  if (u && u !== "MIX") unidades.add(u);
                });
                const unidadTotal =
                  unidades.size === 1 ? Array.from(unidades)[0] : "";

                if (totalCatsEl) {
                  totalCatsEl.textContent = `${n} ${n === 1 ? "categoría" : "categorías"}`;
                }
                if (totalStockEl) {
                  totalStockEl.textContent = formatearStockOCero(
                    sumaStock,
                    "",
                    unidadTotal,
                  );
                }
              }

              function obtenerCodigosEnLista() {
                const set = new Set();
                if (!lista) return set;
                lista
                  .querySelectorAll(".js-chk-cat-grupo:checked")
                  .forEach((el) => set.add(el.value));
                return set;
              }

              function agregarCategoriaDesdeCatalogo(catObj) {
                if (!lista || !catObj || !catObj.codigo) return;
                const stockNum = Number(catObj.stock_actual) || 0;
                const ume = String(catObj.unidad_medida || "").trim();
                const stockTxt = formatearStockOCero(
                  stockNum,
                  catObj.stock_formateado || "",
                  ume,
                );
                const existente = lista.querySelector(
                  `.js-chk-cat-grupo[value="${CSS.escape(catObj.codigo)}"]`,
                );
                if (existente) {
                  existente.checked = true;
                  existente.dataset.stock = String(stockNum);
                  existente.dataset.unidad = ume;
                } else {
                  const vacio = lista.querySelector(".modal-grupo-vacio");
                  if (vacio) vacio.remove();
                  const textoBusqueda =
                    `${catObj.codigo} ${catObj.nombre}`.toLowerCase();
                  const itemHtml = `
                                    <label class="modal-grupo-cat-item" data-texto="${escapeHtml(textoBusqueda)}">
                                        <input type="checkbox" class="js-chk-cat-grupo" value="${escapeHtml(catObj.codigo)}" data-stock="${stockNum}" data-unidad="${escapeHtml(ume)}" checked>
                                        <span class="modal-grupo-cat-cod">${escapeHtml(catObj.codigo)}</span>
                                        <span class="modal-grupo-cat-nom">${escapeHtml(catObj.nombre)} <span class="badge-cat-nueva">Catálogo</span></span>
                                        <button type="button" class="btn btn-desglose js-grp-ver-arts-lista" data-codigo="${escapeHtml(catObj.codigo)}" data-nombre="${escapeHtml(catObj.nombre)}" style="height:26px;padding:0 9px;font-size:11.5px;flex-shrink:0;" title="Elegir qué artículos contar en esta categoría">Seleccionar artículos</button>
                                        <span class="modal-grupo-cat-stock">${escapeHtml(stockTxt)}</span>
                                    </label>
                                `;
                  lista.insertAdjacentHTML("afterbegin", itemHtml);
                }
                actualizarContador();
              }

              let origenDesglose = "catalogo";

              function abrirDesgloseCatGrupo(catObj, origen = "catalogo") {
                if (
                  !catObj ||
                  !catObj.codigo ||
                  !vistaDesglose ||
                  !controladorDesgloseCat
                ) {
                  return;
                }
                origenDesglose = origen;
                if (vistaForm) vistaForm.style.display = "none";
                if (vistaCatalogo) vistaCatalogo.style.display = "none";
                if (accionesSwal) accionesSwal.style.display = "none";
                vistaDesglose.style.display = "block";

                if (btnVolverCatDesglose) {
                  btnVolverCatDesglose.textContent =
                    origen === "form"
                      ? "← Volver al grupo"
                      : "← Volver al catálogo";
                }
                if (desgloseTituloEl) {
                  desgloseTituloEl.textContent = catObj.nombre
                    ? `Artículos de ${catObj.nombre} (${catObj.codigo})`
                    : `Artículos de la categoría ${catObj.codigo}`;
                }
                if (desgloseAccionEl) {
                  if (origen === "form") {
                    desgloseAccionEl.innerHTML = "";
                  } else {
                    const yaAgregada = obtenerCodigosEnLista().has(
                      catObj.codigo,
                    );
                    desgloseAccionEl.innerHTML = yaAgregada
                      ? '<span class="badge badge-activo badge-sm">✓ Agregada</span>'
                      : `<button type="button" id="swal-grp-desglose-agregar" class="btn btn-primario btn-elegir-art" data-codigo="${escapeHtml(catObj.codigo)}">Agregar al grupo</button>`;
                  }
                }
                controladorDesgloseCat.cargar(
                  catObj.codigo,
                  almCodigoActivo || "",
                );
              }

              function volverDeDesgloseACatalogo() {
                if (controladorDesgloseCat) controladorDesgloseCat.cancelar();
                if (vistaDesglose) vistaDesglose.style.display = "none";
                if (origenDesglose === "form") {
                  if (vistaForm) vistaForm.style.display = "flex";
                  if (accionesSwal) accionesSwal.style.display = "";
                } else {
                  if (vistaCatalogo) vistaCatalogo.style.display = "block";
                  renderizarCatalogoGrupo(catItemsPagina);
                  if (catBuscador) setTimeout(() => catBuscador.focus(), 40);
                }
              }

              function renderizarCatalogoGrupo(items) {
                catItemsPagina = Array.isArray(items) ? items : [];
                if (!catLista) return;

                if (catItemsPagina.length === 0) {
                  catLista.innerHTML =
                    '<div class="catalogo-vacio">No se encontraron categorías disponibles en el catálogo.</div>';
                  return;
                }

                const seleccionadasSet = obtenerCodigosEnLista();
                let html = `
                                <table class="catalogo-tabla">
                                    <thead>
                                        <tr>
                                            <th class="catalogo-th-codigo">Código</th>
                                            <th>Categoría</th>
                                            <th class="catalogo-th-articulos">Artículos</th>
                                            <th class="catalogo-th-stock">Stock real</th>
                                            <th class="catalogo-th-accion">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                            `;

                catItemsPagina.forEach((cat) => {
                  const yaAgregada = seleccionadasSet.has(cat.codigo);
                  const cantArt = Number(cat.cant_articulos) || 0;
                  const celdaArticulos =
                    cantArt > 0
                      ? `<button type="button" class="btn btn-desglose js-grp-ver-desglose-cat" data-codigo="${escapeHtml(cat.codigo)}" title="Ver los ${cantArt} ${cantArt === 1 ? "artículo" : "artículos"} incluidos en esta categoría">Ver artículos (${cantArt})</button>`
                      : '<span class="badge badge-sin-datos" title="Sin movimientos registrados">0 artículos</span>';
                  const stockCatTxt = formatearStockOCero(
                    cat.stock_actual,
                    cat.stock_formateado || "",
                    cat.unidad_medida || "",
                  );
                  html += `
                                    <tr class="fila-catalogo-modal">
                                        <td class="catalogo-celda-codigo">${escapeHtml(cat.codigo)}</td>
                                        <td class="catalogo-celda-nombre">${escapeHtml(cat.nombre)}</td>
                                        <td class="catalogo-celda-articulos">${celdaArticulos}</td>
                                        <td class="catalogo-celda-stock"><span class="articulo-stock-tag">${escapeHtml(stockCatTxt)}</span></td>
                                        <td class="catalogo-celda-accion">
                                            ${
                                              yaAgregada
                                                ? '<span class="badge badge-activo badge-sm">✓ Agregada</span>'
                                                : `<button type="button" class="btn btn-primario btn-elegir-art js-elegir-cat-para-grupo" data-codigo="${escapeHtml(cat.codigo)}">Agregar</button>`
                                            }
                                        </td>
                                    </tr>
                                `;
                });

                html += "</tbody></table>";
                catLista.innerHTML = html;
              }

              function cargarCatalogoGrupo(scrollArriba = false) {
                if (!catLista) return;
                const termino = catBuscador ? catBuscador.value.trim() : "";

                if (catAbortController) catAbortController.abort();
                catAbortController = new AbortController();

                if (!catLista.querySelector("table")) {
                  catLista.innerHTML =
                    '<div class="catalogo-cargando">Cargando categorías...</div>';
                } else {
                  catLista.classList.add("catalogo-cargando-estado");
                }

                const paramsCat = new URLSearchParams({
                  catalogo: "1",
                  alm: almCodigoActivo || "",
                  q: termino,
                  solo_stock: catSoloStock ? "1" : "0",
                  orden: catOrden,
                  pagina: String(catPagina),
                  por_pagina: String(catPorPagina),
                });

                fetchJson(
                  appUrl(`api/consultar_articulo.php?${paramsCat.toString()}`),
                  { signal: catAbortController.signal },
                  "No se pudo cargar el catálogo.",
                )
                  .then((res) => {
                    if (!Array.isArray(res.articulos)) {
                      throw new Error("No se pudo cargar el catálogo.");
                    }
                    catUltimaBusqueda = termino;
                    catPagina = Number(res.pagina) || 1;
                    catPorPagina = Number(res.por_pagina) || catPorPagina;
                    renderizarCatalogoGrupo(res.articulos);

                    if (
                      catPag &&
                      typeof construirHtmlPaginacion === "function"
                    ) {
                      catPag.innerHTML = construirHtmlPaginacion({
                        pagina: catPagina,
                        totalPaginas: Number(res.total_paginas) || 1,
                        total: Number(res.total) || 0,
                        porPagina: catPorPagina,
                        etiquetaItem: "categorías",
                        sufijoExtra: catSoloStock ? "(solo con stock)" : "",
                      });
                    }
                    if (scrollArriba) catLista.scrollTop = 0;
                  })
                  .catch((err) => {
                    if (err && err.name === "AbortError") return;
                    catLista.innerHTML = `<div class="catalogo-error">Error: ${escapeHtml((err && err.message) || "No se pudo cargar el catálogo.")}</div>`;
                    if (catPag) catPag.innerHTML = "";
                  })
                  .finally(() => {
                    catLista.classList.remove("catalogo-cargando-estado");
                  });
              }

              if (lista) {
                lista.addEventListener("change", actualizarContador);
                lista.addEventListener("click", (ev) => {
                  const btnVer = ev.target.closest
                    ? ev.target.closest(".js-grp-ver-arts-lista")
                    : null;
                  if (!btnVer) return;
                  ev.preventDefault();
                  ev.stopPropagation();
                  const cod = btnVer.dataset.codigo || "";
                  const nom = btnVer.dataset.nombre || "";
                  if (cod) {
                    abrirDesgloseCatGrupo({ codigo: cod, nombre: nom }, "form");
                  }
                });
                actualizarContador();
              }

              if (inpBusq && lista) {
                inpBusq.addEventListener("input", () => {
                  const q = inpBusq.value.trim().toLowerCase();
                  lista
                    .querySelectorAll(".modal-grupo-cat-item")
                    .forEach((el) => {
                      const txt = el.dataset.texto || "";
                      el.style.display =
                        q === "" || txt.includes(q) ? "" : "none";
                    });
                });
              }

              if (btnAbrirCat && vistaForm && vistaCatalogo) {
                btnAbrirCat.addEventListener("click", () => {
                  vistaForm.style.display = "none";
                  vistaCatalogo.style.display = "block";
                  if (accionesSwal) accionesSwal.style.display = "none";
                  cargarCatalogoGrupo(true);
                  if (catBuscador) setTimeout(() => catBuscador.focus(), 60);
                });
              }

              if (btnVolverForm && vistaForm && vistaCatalogo) {
                btnVolverForm.addEventListener("click", () => {
                  if (catAbortController) catAbortController.abort();
                  if (controladorDesgloseCat) controladorDesgloseCat.cancelar();
                  if (vistaDesglose) vistaDesglose.style.display = "none";
                  vistaCatalogo.style.display = "none";
                  vistaForm.style.display = "flex";
                  if (accionesSwal) accionesSwal.style.display = "";
                });
              }

              if (btnVolverCatDesglose) {
                btnVolverCatDesglose.addEventListener(
                  "click",
                  volverDeDesgloseACatalogo,
                );
              }

              if (desgloseAccionEl) {
                desgloseAccionEl.addEventListener("click", (ev) => {
                  const btnAg = ev.target.closest
                    ? ev.target.closest("#swal-grp-desglose-agregar")
                    : null;
                  if (!btnAg) return;
                  const cod = btnAg.dataset.codigo || "";
                  const catObj = catItemsPagina.find((x) => x.codigo === cod);
                  if (catObj) {
                    agregarCategoriaDesdeCatalogo(catObj);
                    desgloseAccionEl.innerHTML =
                      '<span class="badge badge-activo badge-sm">✓ Agregada</span>';
                  }
                });
              }

              if (catLista) {
                catLista.addEventListener("click", (ev) => {
                  const btnVer = ev.target.closest
                    ? ev.target.closest(".js-grp-ver-desglose-cat")
                    : null;
                  if (btnVer) {
                    const cod = btnVer.dataset.codigo || "";
                    const catObj = catItemsPagina.find((x) => x.codigo === cod);
                    if (catObj) abrirDesgloseCatGrupo(catObj);
                    return;
                  }

                  const btnEl = ev.target.closest
                    ? ev.target.closest(".js-elegir-cat-para-grupo")
                    : null;
                  if (!btnEl) return;
                  const cod = btnEl.dataset.codigo || "";
                  const catObj = catItemsPagina.find((x) => x.codigo === cod);
                  if (catObj) {
                    agregarCategoriaDesdeCatalogo(catObj);
                    renderizarCatalogoGrupo(catItemsPagina);
                  }
                });
              }

              if (catBtnSoloStock) {
                catBtnSoloStock.addEventListener("click", () => {
                  catSoloStock = !catSoloStock;
                  catBtnSoloStock.classList.toggle("activo", catSoloStock);
                  catBtnSoloStock.setAttribute(
                    "aria-pressed",
                    catSoloStock ? "true" : "false",
                  );
                  catBtnSoloStock.textContent = catSoloStock
                    ? "✓ Solo con stock"
                    : "Solo con stock";
                  catPagina = 1;
                  cargarCatalogoGrupo(true);
                });
              }

              if (catSelectOrden) {
                catSelectOrden.addEventListener("change", () => {
                  catOrden = catSelectOrden.value;
                  catPagina = 1;
                  cargarCatalogoGrupo(true);
                });
              }

              if (catBuscador) {
                catBuscador.addEventListener("input", () => {
                  clearTimeout(catTimerBusqueda);
                  catTimerBusqueda = setTimeout(() => {
                    const nuevoQ = catBuscador.value.trim();
                    if (nuevoQ === catUltimaBusqueda) return;
                    catPagina = 1;
                    cargarCatalogoGrupo(true);
                  }, 300);
                });
                catBuscador.addEventListener("search", () => {
                  clearTimeout(catTimerBusqueda);
                  const nuevoQ = catBuscador.value.trim();
                  if (nuevoQ !== catUltimaBusqueda) {
                    catPagina = 1;
                    cargarCatalogoGrupo(true);
                  }
                });
              }

              if (catPag) {
                catPag.addEventListener("click", (ev) => {
                  const b = ev.target.closest
                    ? ev.target.closest(".js-paginacion-btn[data-pagina]")
                    : null;
                  if (!b || b.disabled) return;
                  catPagina = Number(b.dataset.pagina) || 1;
                  cargarCatalogoGrupo(true);
                });
                catPag.addEventListener("change", (ev) => {
                  if (
                    ev.target &&
                    ev.target.classList.contains("js-paginacion-tamano")
                  ) {
                    catPorPagina = Number(ev.target.value) || 10;
                    catPagina = 1;
                    cargarCatalogoGrupo(true);
                  }
                });
              }

              const inpMinGrp = document.getElementById("swal-grp-minimo");
              if (
                inpMinGrp &&
                typeof vincularInputEnteroConComas === "function"
              ) {
                vincularInputEnteroConComas(inpMinGrp);
              }
              if (inpNom) inpNom.focus();
            },
            preConfirm: () => {
              const nombre = (
                document.getElementById("swal-grp-nombre")?.value || ""
              ).trim();
              const minimoRaw = (
                document.getElementById("swal-grp-minimo")?.value || ""
              ).trim();
              const minimo =
                typeof limpiarEnteroComas === "function"
                  ? limpiarEnteroComas(minimoRaw)
                  : minimoRaw.replace(/,/g, "");
              const disponible =
                document.getElementById("swal-grp-disponible")?.value || "1";
              const seleccionadas = Array.from(
                document.querySelectorAll(
                  "#swal-grp-lista-cats .js-chk-cat-grupo:checked",
                ),
              ).map((el) => el.value);

              if (!nombre) {
                Swal.showValidationMessage("Ingresa el nombre del grupo.");
                return false;
              }
              if (nombre.length > 50) {
                Swal.showValidationMessage(
                  "El nombre admite máximo 50 caracteres.",
                );
                return false;
              }
              if (minimo === "" || !/^\d{1,9}$/.test(minimo)) {
                Swal.showValidationMessage(
                  "Ingresa un stock mínimo válido (entero positivo o cero).",
                );
                return false;
              }

              return {
                nombre,
                minimo,
                disponible,
                categorias: seleccionadas,
                seleccionesPendientes: Array.from(
                  seleccionesPendientesGrupo.entries(),
                ).flatMap(([linCod, mapaBool]) => {
                  if (!seleccionadas.includes(linCod)) return [];
                  return Array.from(mapaBool.entries()).map(
                    ([artCod, act]) => ({
                      lin_codigo: linCod,
                      art_codigo: artCod,
                      estado: act ? "ACTIVO" : "EXCLUIDO",
                    }),
                  );
                }),
              };
            },
          }).then((res) => {
            if (!res.isConfirmed || !res.value) return;

            const datos = res.value;
            const catsNuevasOrdenadas = [...datos.categorias]
              .map((c) => String(c).trim())
              .sort();

            // Detectar si realmente hubo cambios al editar un grupo
            if (esEdicion) {
              const mismoNombre = datos.nombre === nombreInit;
              const mismoMinimo =
                normalizarNumeroComparacion(datos.minimo) ===
                normalizarNumeroComparacion(stockMinInit);
              const mismoEstado = Number(datos.disponible) === dispInit;
              const mismasCategorias =
                catsNuevasOrdenadas.length === catsIniciales.length &&
                catsNuevasOrdenadas.every((cod, i) => cod === catsIniciales[i]);

              const haySeleccionesPendientes =
                Array.isArray(datos.seleccionesPendientes) &&
                datos.seleccionesPendientes.length > 0;

              if (
                mismoNombre &&
                mismoMinimo &&
                mismoEstado &&
                mismasCategorias &&
                !haySeleccionesPendientes
              ) {
                Swal.fire({
                  icon: "info",
                  title: "Sin cambios",
                  text: "No se realizaron modificaciones en el grupo.",
                  timer: 2800,
                  timerProgressBar: true,
                  confirmButtonColor: COLOR_BTN_PRIMARIO,
                  confirmButtonText: "Aceptar",
                });
                return;
              }
            }

            const cantCats = datos.categorias.length;
            const etiquetaCats = `${cantCats} ${cantCats === 1 ? "categoría" : "categorías"}`;
            const tituloConfirm = esEdicion
              ? "¿Guardar cambios del grupo?"
              : "¿Crear nuevo grupo?";
            const minimoFmtConfirm =
              typeof formatearEnteroComas === "function"
                ? formatearEnteroComas(datos.minimo)
                : datos.minimo;
            const htmlConfirm = esEdicion
              ? `¿Estás seguro de actualizar el grupo <strong>${escapeHtml(datos.nombre)}</strong>?<br><small style="color:var(--color-texto-muted);">Stock mínimo: <strong>${escapeHtml(minimoFmtConfirm)}</strong> · ${etiquetaCats}</small>`
              : `¿Estás seguro de crear el grupo <strong>${escapeHtml(datos.nombre)}</strong>?<br><small style="color:var(--color-texto-muted);">Stock mínimo: <strong>${escapeHtml(minimoFmtConfirm)}</strong> · ${etiquetaCats}</small>`;

            swalConfirmar({
              title: tituloConfirm,
              html: htmlConfirm,
              confirmButtonText: esEdicion
                ? "Sí, guardar cambios"
                : "Sí, crear grupo",
            }).then((confirmRes) => {
              if (!confirmRes.isConfirmed) return;

              swalCargando(
                esEdicion ? "Guardando grupo..." : "Creando grupo...",
              );

              const fd = new FormData();
              fd.append("accion", esEdicion ? "editar_grupo" : "crear_grupo");
              fd.append("csrf_token", csrfTokenIndex);
              fd.append("almacen", almCodigoActivo);
              if (esEdicion) fd.append("id_grupo", String(idGrupoEditar));
              fd.append("nombre", datos.nombre);
              fd.append("stock_minimo", datos.minimo);
              fd.append("disponible", datos.disponible);
              datos.categorias.forEach((cod) => fd.append("categorias[]", cod));
              if (
                Array.isArray(datos.seleccionesPendientes) &&
                datos.seleccionesPendientes.length > 0
              ) {
                fd.append(
                  "selecciones_articulos",
                  JSON.stringify(datos.seleccionesPendientes),
                );
              }

              fetchJson(
                appUrl("api/gestionar_grupos.php"),
                { method: "POST", body: fd },
                "No se pudo guardar el grupo.",
              )
                .then((data) => {
                  swalExitoAuto(
                    esEdicion ? "¡Grupo actualizado!" : "¡Grupo creado!",
                    data.mensaje || "Operación completada.",
                  ).then(() => window.location.reload());
                })
                .catch((err) => {
                  swalError(
                    "Error",
                    (err && err.message) ||
                      "No se pudo completar la operación.",
                  );
                });
            });
          });
        })
        .catch((err) => {
          swalError(
            "Error",
            (err && err.message) || "No se pudo abrir el formulario de grupo.",
          );
        });
    }

  return abrirModalGrupo;
}

window.crearAbrirModalGrupoIndex = crearAbrirModalGrupoIndex;
