// Modal unificado de Crear y Editar configuración de stock (artículos y categorías) sobre index.php.

function iniciarModalConfiguracionIndex(ctx) {
  const { almCodigoActivo, esPorCategoria, csrfTokenIndex, cargarTablaIndex } =
    ctx;

  function abrirModalConfiguracion(opciones = {}) {
    if (typeof Swal === "undefined") return;

    const esEdicion = Boolean(opciones.artCodigo);
    const empObjetivo = String(opciones.empCodigo || "001").trim();
    const artObjetivo = String(opciones.artCodigo || "").trim();
    const almObjetivo = String(
      opciones.almCodigo || almCodigoActivo || "",
    ).trim();

    swalCargando(
      esEdicion ? "Cargando registro..." : "Preparando formulario...",
    );

    const paramsInit = new URLSearchParams({
      accion: "datos_modal",
      alm: almObjetivo,
    });
    if (esEdicion) {
      paramsInit.set("emp", empObjetivo);
      paramsInit.set("art", artObjetivo);
    }

    fetchJson(
      appUrl(`api/gestionar_configuracion.php?${paramsInit.toString()}`),
      {},
      "No se pudieron cargar los datos del formulario.",
    )
      .then((initData) => {
        const modoCat = Boolean(initData.es_por_categoria);
        const almNombre = String(initData.alm_nombre || "");
        const almEtiqueta = String(initData.alm_etiqueta || almObjetivo);
        const maxLen = Number(initData.max_len_codigo) || (modoCat ? 3 : 30);
        const grupos = Array.isArray(initData.grupos) ? initData.grupos : [];
        const reg = initData.registro || null;

        const artCodigoInit = reg ? String(reg.art_codigo || "") : "";
        const artNombreInit = reg ? String(reg.art_nombre || "") : "";
        const unidadInit = reg ? String(reg.unidad_medida || "") : "";
        const catInit = reg ? String(reg.categoria || "") : "";
        const famInit = reg ? String(reg.fam_nombre || "") : "";
        const tfaInit = reg ? String(reg.tfa_nombre || "") : "";
        const stockMinInit = reg ? String(reg.stock_minimo || "") : "";
        const dispInit = reg ? Number(reg.disponible) : 1;
        const idGrupoInit =
          reg && reg.id_grupo !== null && reg.id_grupo !== undefined
            ? String(reg.id_grupo)
            : "";

        const stockMinFmtInit =
          stockMinInit !== "" && typeof formatearEnteroComas === "function"
            ? formatearEnteroComas(stockMinInit)
            : stockMinInit;

        const opcionesGrupoHtml = grupos
          .map(
            (g) => `
            <option
              value="${Number(g.id_grupo)}"
              data-stock-minimo="${escapeHtml(String(g.stock_minimo || "0"))}"
              ${idGrupoInit === String(g.id_grupo) ? "selected" : ""}
            >
              ${escapeHtml(g.nombre)}
            </option>`,
          )
          .join("");

        let infoInicialHtml = "";
        if (esEdicion) {
          if (artNombreInit !== "") {
            const badgeCant = modoCat
              ? `<span class="badge badge-inactivo badge-sm">${Number(reg.cant_articulos) || 0} ${(Number(reg.cant_articulos) || 0) === 1 ? "artículo" : "artículos"}</span>`
              : "";
            infoInicialHtml = `
              <div class="info-articulo-fila">
                <span class="articulo-nombre-destacado">${escapeHtml(artNombreInit)}</span>
                <span class="articulo-stock-tag">Stock real: <strong>${escapeHtml(reg.stock_actual_formateado || "0")}</strong></span>
                ${badgeCant}
              </div>
            `;
          } else {
            infoInicialHtml = `
              <span class="badge badge-alerta badge-sm">No encontrado</span>
              <span class="alerta-articulo-error">
                ${modoCat ? "Esta categoría no existe en el catálogo maestro (mae_linea)." : "Este artículo no existe en el catálogo maestro."}
              </span>
            `;
          }
        }

        const bloqueArticulosCatHtml = modoCat
          ? `
            <div class="campo" id="swal-cfg-bloque-articulos" style="display:none;">
              <div class="form-articulos-header">
                <label for="swal-cfg-filtro-arts">Artículos a contar en esta categoría</label>
                <div class="form-articulos-acciones">
                  <button type="button" id="swal-cfg-arts-todos" class="btn-art-estado btn-art-excluir">Todos</button>
                  <button type="button" id="swal-cfg-arts-ninguno" class="btn-art-estado btn-art-excluir">Ninguno</button>
                </div>
              </div>
              <div id="swal-cfg-arts-resumen" class="form-articulos-resumen"></div>
              <input type="search" id="swal-cfg-filtro-arts" class="form-articulos-buscador" placeholder="Filtrar artículo por código o nombre..." autocomplete="off">
              <div id="swal-cfg-lista-arts" class="form-articulos-lista"></div>
            </div>
          `
          : "";

        const bloqueGrupoHtml = modoCat
          ? `
            <div class="campo">
              <label for="swal-cfg-id-grupo">Grupo (opcional)</label>
              <select id="swal-cfg-id-grupo">
                <option value="">No aplica</option>
                ${opcionesGrupoHtml}
              </select>
              <small id="swal-cfg-aviso-grupo" class="campo-ayuda-grupo" style="display:none;">
                El stock mínimo se controla directamente desde el grupo seleccionado.
              </small>
            </div>
          `
          : "";

        const bloqueClasificacionHtml = !modoCat
          ? `
            <div class="modal-cfg-fila-3">
              <div class="campo">
                <label for="swal-cfg-categoria">Categoría</label>
                <input type="text" id="swal-cfg-categoria" value="${escapeHtml(catInit)}" readonly placeholder="-">
              </div>
              <div class="campo">
                <label for="swal-cfg-familia">Familia</label>
                <input type="text" id="swal-cfg-familia" value="${escapeHtml(famInit)}" readonly placeholder="-">
              </div>
              <div class="campo">
                <label for="swal-cfg-tfa">Tipo familia</label>
                <input type="text" id="swal-cfg-tfa" value="${escapeHtml(tfaInit)}" readonly placeholder="-">
              </div>
            </div>
          `
          : "";

        const campoCodigoHtml = esEdicion
          ? `
            <input
              type="text"
              id="swal-cfg-codigo"
              maxlength="${maxLen}"
              value="${escapeHtml(artCodigoInit)}"
              readonly
              autocomplete="off"
            >
          `
          : `
            <div class="campo-con-boton">
              <input
                type="text"
                id="swal-cfg-codigo"
                maxlength="${maxLen}"
                value=""
                readonly
                autocomplete="off"
                placeholder="${modoCat ? "Selecciona una categoría..." : "Selecciona un artículo..."}"
              >
              <button type="button" id="swal-cfg-btn-catalogo" class="btn btn-secundario btn-catalogo">
                Buscar en catálogo
              </button>
            </div>
          `;

        const vistaCatalogoHtml = !esEdicion
          ? `
            <div id="swal-cfg-vista-catalogo" style="display:none; text-align:left;">
              <div class="catalogo-desglose-barra-top" style="margin-bottom:10px;">
                <div class="catalogo-desglose-barra-izq">
                  <button type="button" id="swal-cfg-volver-form" class="btn btn-secundario btn-desglose-volver">
                    ← Volver al formulario
                  </button>
                  <div class="catalogo-desglose-titulo">
                    ${modoCat ? `Catálogo de Categorías (Almacenes ${escapeHtml(almEtiqueta)} - ${escapeHtml(almNombre)})` : `Catálogo de Artículos (Almacén ${escapeHtml(almEtiqueta)} - ${escapeHtml(almNombre)})`}
                  </div>
                </div>
              </div>
              <div class="catalogo-controles">
                <input type="search" id="swal-cfg-cat-buscador" class="swal2-input catalogo-buscador" placeholder="${modoCat ? "Buscar por código o nombre de categoría..." : "Buscar por código, nombre, categoría o familia..."}" autocomplete="off">
                <button type="button" id="swal-cfg-cat-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false">
                  Solo con stock
                </button>
                <div class="catalogo-orden">
                  <label for="swal-cfg-cat-orden" class="catalogo-orden-label">Ordenar:</label>
                  <select id="swal-cfg-cat-orden" class="catalogo-orden-select">
                    <option value="defecto">Por defecto</option>
                    <option value="desc">Mayor stock ↓</option>
                    <option value="asc">Menor stock ↑</option>
                  </select>
                </div>
              </div>
              <div id="swal-cfg-cat-lista" class="catalogo-lista"></div>
              <div id="swal-cfg-cat-paginacion"></div>
            </div>
            ${
              modoCat
                ? `
              <div id="swal-cfg-vista-desglose" class="catalogo-desglose-vista" style="display:none; text-align:left;">
                <div class="catalogo-desglose-barra-top" style="margin-bottom:10px;">
                  <div class="catalogo-desglose-barra-izq">
                    <button type="button" id="swal-cfg-desglose-volver" class="btn btn-secundario btn-desglose-volver">
                      ← Volver al catálogo
                    </button>
                    <div id="swal-cfg-desglose-titulo" class="catalogo-desglose-titulo"></div>
                  </div>
                  <div id="swal-cfg-desglose-accion"></div>
                </div>
                ${construirHtmlPanelDesglose("swal-cfg-desg")}
              </div>
            `
                : ""
            }
          `
          : "";

        const htmlModal = `
          <div id="swal-cfg-vista-form" class="modal-cfg-form">
            <div class="campo">
              <label for="swal-cfg-codigo">${modoCat ? "Código Categoría" : "Código Artículo"}</label>
              ${campoCodigoHtml}
              <div id="swal-cfg-info" class="info-articulo">${infoInicialHtml}</div>
            </div>

            ${bloqueArticulosCatHtml}
            ${bloqueGrupoHtml}
            ${bloqueClasificacionHtml}

            <div class="modal-cfg-fila-2">
              <div class="campo">
                <label for="swal-cfg-stock-min">Stock mínimo</label>
                <div class="campo-con-sufijo">
                  <input
                    type="text"
                    inputmode="numeric"
                    id="swal-cfg-stock-min"
                    maxlength="11"
                    autocomplete="off"
                    placeholder="${esEdicion ? "" : "20"}"
                    value="${escapeHtml(stockMinFmtInit)}"
                  >
                  <span id="swal-cfg-sufijo-unidad" class="sufijo-unidad">${escapeHtml(unidadInit)}</span>
                </div>
              </div>

              <div class="campo">
                <label for="swal-cfg-disponible">Disponibilidad</label>
                <select id="swal-cfg-disponible">
                  <option value="1" ${dispInit === 1 ? "selected" : ""}>Activo</option>
                  <option value="0" ${dispInit === 0 ? "selected" : ""}>Inactivo</option>
                </select>
              </div>
            </div>
          </div>
          ${vistaCatalogoHtml}
        `;

        // Estado reactivo del modal
        let datosElementoActual = esEdicion
          ? {
              encontrado: artNombreInit !== "",
              art_codigo: artCodigoInit,
              art_nombre: artNombreInit,
              unidad_medida: unidadInit,
              registrado: true,
              disponible: dispInit,
            }
          : null;

        let artsCategoriaLista = [];
        let artsSeleccionMapa = new Map();
        let artsInicialMapa = new Map();
        let artsSeleccionCargada = false;
        let artsUnidadCat = unidadInit;
        let artsAbortCtrl = null;
        let catAbortCtrl = null;
        let controladorDesglose = null;

        Swal.fire({
          title: esEdicion
            ? `Editar Stock Mínimo - ${escapeHtml(almNombre)}`
            : `Nuevo registro - ${escapeHtml(almNombre)}`,
          html: htmlModal,
          width: "min(760px, 96vw)",
          customClass: { popup: "swal-catalogo-ancho" },
          showCancelButton: true,
          showCloseButton: true,
          confirmButtonColor: COLOR_BTN_PRIMARIO,
          cancelButtonColor: COLOR_BTN_CANCELAR,
          confirmButtonText: esEdicion ? "Guardar cambios" : "Guardar registro",
          cancelButtonText: "Cancelar",
          reverseButtons: true,
          didClose: () => {
            if (artsAbortCtrl) artsAbortCtrl.abort();
            if (catAbortCtrl) catAbortCtrl.abort();
            if (controladorDesglose) controladorDesglose.cancelar();
          },
          didOpen: () => {
            const popupEl = Swal.getPopup();
            const accionesSwal = Swal.getActions();
            const vistaForm = document.getElementById("swal-cfg-vista-form");
            const vistaCatalogo = document.getElementById(
              "swal-cfg-vista-catalogo",
            );
            const vistaDesglose = document.getElementById(
              "swal-cfg-vista-desglose",
            );

            const inpCodigo = document.getElementById("swal-cfg-codigo");
            const infoEl = document.getElementById("swal-cfg-info");
            const inpStockMin = document.getElementById("swal-cfg-stock-min");
            const sufijoUnidad = document.getElementById(
              "swal-cfg-sufijo-unidad",
            );
            const selGrupo = document.getElementById("swal-cfg-id-grupo");
            const avisoGrupo = document.getElementById("swal-cfg-aviso-grupo");
            const inpCat = document.getElementById("swal-cfg-categoria");
            const inpFam = document.getElementById("swal-cfg-familia");
            const inpTfa = document.getElementById("swal-cfg-tfa");

            const bloqueArts = document.getElementById(
              "swal-cfg-bloque-articulos",
            );
            const resumenArts = document.getElementById(
              "swal-cfg-arts-resumen",
            );
            const filtroArts = document.getElementById("swal-cfg-filtro-arts");
            const listaArts = document.getElementById("swal-cfg-lista-arts");
            const btnArtsTodos = document.getElementById("swal-cfg-arts-todos");
            const btnArtsNinguno = document.getElementById(
              "swal-cfg-arts-ninguno",
            );

            if (
              inpStockMin &&
              typeof vincularInputEnteroConComas === "function"
            ) {
              vincularInputEnteroConComas(inpStockMin);
            }

            // Sincronización de Stock mínimo cuando hay grupo seleccionado
            let stockIndividualPrevio = inpStockMin ? inpStockMin.value : "";
            function sincronizarStockPorGrupo() {
              if (!selGrupo || !inpStockMin) return;
              const tieneGrupo = selGrupo.value !== "";
              if (tieneGrupo) {
                if (!inpStockMin.disabled) {
                  stockIndividualPrevio = inpStockMin.value;
                }
                const opt = selGrupo.options[selGrupo.selectedIndex];
                const rawGrpStock =
                  opt && opt.dataset.stockMinimo
                    ? opt.dataset.stockMinimo
                    : stockIndividualPrevio || "0";
                inpStockMin.value =
                  typeof formatearEnteroComas === "function"
                    ? formatearEnteroComas(rawGrpStock)
                    : rawGrpStock;
                inpStockMin.disabled = true;
                if (avisoGrupo) avisoGrupo.style.display = "block";
              } else {
                inpStockMin.disabled = false;
                inpStockMin.value =
                  typeof formatearEnteroComas === "function"
                    ? formatearEnteroComas(stockIndividualPrevio)
                    : stockIndividualPrevio;
                if (avisoGrupo) avisoGrupo.style.display = "none";
              }
            }
            if (selGrupo) {
              selGrupo.addEventListener("change", sincronizarStockPorGrupo);
              sincronizarStockPorGrupo();
            }

            // Selector de artículos de categoría (Materia Prima)
            function renderListaArtsCategoria() {
              if (!listaArts || !resumenArts) return;
              const q = filtroArts
                ? filtroArts.value.trim().toLowerCase()
                : "";
              let marcados = 0;
              let sumaStock = 0;
              const unidades = new Set();

              artsCategoriaLista.forEach((a) => {
                if (artsSeleccionMapa.get(String(a.codigo || ""))) {
                  marcados++;
                  sumaStock += Number(a.stock_actual) || 0;
                  if (a.unidad_medida) unidades.add(String(a.unidad_medida));
                }
              });

              const umeRes =
                unidades.size === 1
                  ? Array.from(unidades)[0]
                  : artsUnidadCat && artsUnidadCat !== "MIX"
                    ? artsUnidadCat
                    : "";
              resumenArts.innerHTML = `Contando <strong>${marcados}</strong> de ${artsCategoriaLista.length} · Stock seleccionado: <strong>${escapeHtml(formatearStockOCero(sumaStock, "", umeRes))}</strong>`;

              const visibles = artsCategoriaLista.filter((a) => {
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

              if (visibles.length === 0) {
                listaArts.innerHTML =
                  '<div class="form-articulos-vacio">Sin artículos que coincidan con el filtro.</div>';
                return;
              }

              listaArts.innerHTML = visibles
                .map((a) => {
                  const cod = String(a.codigo || "");
                  const marcado = Boolean(artsSeleccionMapa.get(cod));
                  const stockTxt = formatearStockOCero(
                    a.stock_actual,
                    a.stock_formateado || "",
                    a.unidad_medida || "",
                  );
                  const est = String(a.estado_articulo || "").toUpperCase();
                  const badgePend =
                    est === "PENDIENTE"
                      ? '<span class="badge-art-estado badge-art-pendiente">Nuevo</span>'
                      : "";
                  return `
                    <label class="form-articulos-item${marcado ? "" : " form-articulos-item-off"}">
                      <input type="checkbox" class="chk-art-contar js-swal-cfg-art-chk" data-art="${escapeHtml(cod)}" ${marcado ? "checked" : ""}>
                      <span class="form-articulos-cod">${escapeHtml(cod)}</span>
                      <span class="form-articulos-nom" title="${escapeHtml(a.nombre || "")}">${escapeHtml(a.nombre || "")}</span>
                      ${badgePend}
                      <span class="form-articulos-stock">${escapeHtml(stockTxt)}</span>
                    </label>
                  `;
                })
                .join("");
            }

            function cargarArticulosCategoria(linCod) {
              if (!modoCat || !bloqueArts || !listaArts) return;
              const cod = String(linCod || "").trim();
              if (!cod) {
                bloqueArts.style.display = "none";
                artsCategoriaLista = [];
                artsSeleccionMapa = new Map();
                artsInicialMapa = new Map();
                artsSeleccionCargada = false;
                return;
              }

              if (artsAbortCtrl) artsAbortCtrl.abort();
              artsAbortCtrl = new AbortController();

              bloqueArts.style.display = "block";
              if (resumenArts)
                resumenArts.textContent =
                  "Cargando artículos de la categoría...";
              listaArts.innerHTML =
                '<div class="form-articulos-vacio">Cargando...</div>';
              artsSeleccionCargada = false;

              const p = new URLSearchParams({
                desglose: "1",
                alm: almObjetivo,
                codigo: cod,
              });
              fetchJson(appUrl(`api/consultar_articulo.php?${p.toString()}`), {
                signal: artsAbortCtrl.signal,
              })
                .then((data) => {
                  if (!data.tabla_articulos_disponible) {
                    bloqueArts.style.display = "none";
                    return;
                  }
                  artsCategoriaLista = Array.isArray(data.articulos)
                    ? data.articulos
                    : [];
                  artsUnidadCat = String(data.unidad_medida || "");
                  const controlExist = Boolean(data.control_articulos_activo);

                  if (artsCategoriaLista.length === 0) {
                    bloqueArts.style.display = "none";
                    return;
                  }

                  artsSeleccionMapa = new Map();
                  artsInicialMapa = new Map();
                  artsCategoriaLista.forEach((a) => {
                    const c = String(a.codigo || "");
                    if (!c) return;
                    const est = String(a.estado_articulo || "").toUpperCase();
                    const marcado = controlExist ? est === "ACTIVO" : true;
                    artsSeleccionMapa.set(c, marcado);
                    artsInicialMapa.set(c, est);
                  });
                  artsSeleccionCargada = true;
                  if (filtroArts) filtroArts.value = "";
                  renderListaArtsCategoria();
                })
                .catch((err) => {
                  if (err && err.name === "AbortError") return;
                  bloqueArts.style.display = "none";
                });
            }

            if (listaArts) {
              listaArts.addEventListener("change", (ev) => {
                const chk = ev.target.closest(".js-swal-cfg-art-chk");
                if (!chk) return;
                const c = String(chk.dataset.art || "");
                if (c) {
                  artsSeleccionMapa.set(c, Boolean(chk.checked));
                  renderListaArtsCategoria();
                }
              });
            }
            if (filtroArts) {
              filtroArts.addEventListener("input", renderListaArtsCategoria);
              filtroArts.addEventListener("search", renderListaArtsCategoria);
            }
            if (btnArtsTodos) {
              btnArtsTodos.addEventListener("click", () => {
                artsCategoriaLista.forEach((a) =>
                  artsSeleccionMapa.set(String(a.codigo || ""), true),
                );
                renderListaArtsCategoria();
              });
            }
            if (btnArtsNinguno) {
              btnArtsNinguno.addEventListener("click", () => {
                artsCategoriaLista.forEach((a) =>
                  artsSeleccionMapa.set(String(a.codigo || ""), false),
                );
                renderListaArtsCategoria();
              });
            }

            if (esEdicion && modoCat && artCodigoInit !== "") {
              cargarArticulosCategoria(artCodigoInit);
            }

            // Vista embebida de Catálogo (solo en modo Crear)
            if (!esEdicion && vistaCatalogo) {
              const btnAbrirCat = document.getElementById(
                "swal-cfg-btn-catalogo",
              );
              const btnVolverForm = document.getElementById(
                "swal-cfg-volver-form",
              );
              const catBuscador = document.getElementById(
                "swal-cfg-cat-buscador",
              );
              const catBtnSoloStock = document.getElementById(
                "swal-cfg-cat-solo-stock",
              );
              const catSelectOrden =
                document.getElementById("swal-cfg-cat-orden");
              const catLista = document.getElementById("swal-cfg-cat-lista");
              const catPag = document.getElementById("swal-cfg-cat-paginacion");
              const btnDesgVolver = document.getElementById(
                "swal-cfg-desglose-volver",
              );
              const desgTituloEl = document.getElementById(
                "swal-cfg-desglose-titulo",
              );
              const desgAccionEl = document.getElementById(
                "swal-cfg-desglose-accion",
              );

              let catSoloStock = false;
              let catOrden = "defecto";
              let catPagina = 1;
              let catPorPagina = 10;
              let catItems = [];
              let catTimer = null;

              if (modoCat) {
                controladorDesglose = crearControladorDesgloseCategoria(
                  "swal-cfg-desg",
                  { usarCache: true },
                );
              }

              function mostrarVista(vista) {
                if (vistaForm)
                  vistaForm.style.display = vista === "form" ? "flex" : "none";
                if (vistaCatalogo)
                  vistaCatalogo.style.display =
                    vista === "catalogo" ? "block" : "none";
                if (vistaDesglose)
                  vistaDesglose.style.display =
                    vista === "desglose" ? "block" : "none";
                if (accionesSwal)
                  accionesSwal.style.display = vista === "form" ? "" : "none";
                if (popupEl) {
                  popupEl.style.width =
                    vista === "form"
                      ? "min(760px, 96vw)"
                      : "min(1180px, 96vw)";
                }
                Swal.resetValidationMessage();
              }

              function seleccionarElementoDelCatalogo(item) {
                if (!item) return;
                const cod = String(item.codigo || "").trim();
                const nom = String(item.nombre || "").trim();
                const ume = String(item.unidad_medida || "").trim();

                if (inpCodigo) inpCodigo.value = cod;
                if (sufijoUnidad) sufijoUnidad.textContent = ume;
                if (inpCat) inpCat.value = item.categoria || "";
                if (inpFam) inpFam.value = item.fam_nombre || "";
                if (inpTfa) inpTfa.value = item.tfa_nombre || "";

                datosElementoActual = {
                  encontrado: true,
                  art_codigo: cod,
                  art_nombre: nom,
                  unidad_medida: ume,
                  registrado:
                    item.disponible !== null && item.disponible !== undefined,
                  disponible:
                    item.disponible !== null && item.disponible !== undefined
                      ? Number(item.disponible)
                      : null,
                };

                if (infoEl) {
                  const badgeCant = modoCat
                    ? `<span class="badge badge-inactivo badge-sm">${Number(item.cant_articulos) || 0} ${(Number(item.cant_articulos) || 0) === 1 ? "artículo" : "artículos"}</span>`
                    : "";
                  const avisoInactivo =
                    datosElementoActual.registrado &&
                    datosElementoActual.disponible === 0
                      ? '<div class="alerta-articulo-aviso" style="width:100%;">Ya existe como inactivo: al guardar se reactivará o actualizará.</div>'
                      : "";
                  infoEl.innerHTML = `
                    <div class="info-articulo-fila">
                      <span class="articulo-nombre-destacado">${escapeHtml(nom)}</span>
                      <span class="articulo-stock-tag">Stock real: <strong>${escapeHtml(item.stock_formateado || "0")}</strong></span>
                      ${badgeCant}
                    </div>
                    ${avisoInactivo}
                  `;
                }

                if (modoCat) {
                  cargarArticulosCategoria(cod);
                }

                mostrarVista("form");
                if (inpStockMin && !inpStockMin.disabled) {
                  setTimeout(() => inpStockMin.focus(), 60);
                }
              }

              function renderTablaCatalogo(lista) {
                if (!catLista) return;
                if (!lista || lista.length === 0) {
                  catLista.innerHTML =
                    '<div class="catalogo-vacio">No se encontraron resultados.</div>';
                  return;
                }

                let html = '<table class="catalogo-tabla"><thead><tr>';
                html += '<th class="catalogo-th-codigo">Código</th>';
                html += `<th class="catalogo-th-nombre">${modoCat ? "Categoría" : "Artículo"}</th>`;
                if (modoCat) {
                  html += '<th class="catalogo-th-articulos">Artículos</th>';
                } else {
                  html +=
                    '<th class="catalogo-th-clasificacion">Clasificación</th>';
                }
                html += '<th class="catalogo-th-stock">Stock físico</th>';
                html += '<th class="catalogo-th-accion">Acción</th>';
                html += "</tr></thead><tbody>";

                lista.forEach((art) => {
                  const stockTxt = art.stock_formateado || "0";
                  const esInactivo = art.disponible === 0;
                  const badgeInac = esInactivo
                    ? ' <span class="badge badge-inactivo badge-sm">Inactivo</span>'
                    : "";

                  html += '<tr class="fila-catalogo-modal">';
                  html += `<td class="catalogo-celda-codigo">${escapeHtml(art.codigo)}</td>`;
                  html += `<td class="catalogo-celda-nombre">${escapeHtml(art.nombre)}${badgeInac}</td>`;
                  if (modoCat) {
                    const cantA = Number(art.cant_articulos) || 0;
                    html += `<td class="catalogo-celda-articulos"><button type="button" class="btn btn-desglose js-cfg-ver-desg" data-codigo="${escapeHtml(art.codigo)}">Ver artículos (${cantA})</button></td>`;
                  } else {
                    const metas = [];
                    if (art.categoria)
                      metas.push(
                        `<div class="catalogo-meta-fila"><span class="catalogo-meta-clave">Cat.:</span><span class="catalogo-meta-valor">${escapeHtml(art.categoria)}</span></div>`,
                      );
                    if (art.fam_nombre)
                      metas.push(
                        `<div class="catalogo-meta-fila"><span class="catalogo-meta-clave">Fam.:</span><span class="catalogo-meta-valor">${escapeHtml(art.fam_nombre)}</span></div>`,
                      );
                    if (art.tfa_nombre)
                      metas.push(
                        `<div class="catalogo-meta-fila"><span class="catalogo-meta-clave">Tipo:</span><span class="catalogo-meta-valor">${escapeHtml(art.tfa_nombre)}</span></div>`,
                      );
                    html += `<td class="catalogo-celda-clasificacion">${metas.length ? `<div class="catalogo-meta">${metas.join("")}</div>` : "-"}</td>`;
                  }
                  html += `<td class="catalogo-celda-stock"><strong>${escapeHtml(stockTxt)}</strong></td>`;
                  html += `<td class="catalogo-celda-accion"><button type="button" class="btn btn-primario btn-elegir-art js-cfg-elegir" data-codigo="${escapeHtml(art.codigo)}">Elegir</button></td>`;
                  html += "</tr>";
                });

                html += "</tbody></table>";
                catLista.innerHTML = html;
                catLista.scrollTop = 0;
              }

              function cargarCatalogo(mostrarLoader = false) {
                if (catAbortCtrl) catAbortCtrl.abort();
                catAbortCtrl = new AbortController();

                if (mostrarLoader && catLista) {
                  catLista.innerHTML =
                    '<div class="catalogo-cargando">Cargando catálogo...</div>';
                } else if (catLista) {
                  catLista.classList.add("catalogo-cargando-estado");
                }

                const p = new URLSearchParams({
                  catalogo: "1",
                  alm: almObjetivo,
                  q: catBuscador ? catBuscador.value.trim() : "",
                  solo_stock: catSoloStock ? "1" : "0",
                  orden: catOrden,
                  pagina: String(catPagina),
                  por_pagina: String(catPorPagina),
                });

                fetchJson(
                  appUrl(`api/consultar_articulo.php?${p.toString()}`),
                  { signal: catAbortCtrl.signal },
                  "No se pudo cargar el catálogo.",
                )
                  .then((res) => {
                    catItems = Array.isArray(res.articulos)
                      ? res.articulos
                      : [];
                    catPagina = Number(res.pagina) || 1;
                    catPorPagina = Number(res.por_pagina) || catPorPagina;
                    renderTablaCatalogo(catItems);
                    if (catPag) {
                      catPag.innerHTML = construirHtmlPaginacion({
                        pagina: catPagina,
                        totalPaginas: Number(res.total_paginas) || 1,
                        total: Number(res.total) || 0,
                        porPagina: catPorPagina,
                        etiquetaItem: modoCat ? "categorías" : "artículos",
                      });
                    }
                  })
                  .catch((err) => {
                    if (err && err.name === "AbortError") return;
                    if (catLista) {
                      catLista.innerHTML = `<div class="catalogo-error">${escapeHtml((err && err.message) || "Error al cargar catálogo.")}</div>`;
                    }
                  })
                  .finally(() => {
                    if (catLista)
                      catLista.classList.remove("catalogo-cargando-estado");
                  });
              }

              if (btnAbrirCat) {
                btnAbrirCat.addEventListener("click", () => {
                  mostrarVista("catalogo");
                  cargarCatalogo(catItems.length === 0);
                  if (catBuscador) setTimeout(() => catBuscador.focus(), 60);
                });
              }
              if (btnVolverForm) {
                btnVolverForm.addEventListener("click", () =>
                  mostrarVista("form"),
                );
              }
              if (btnDesgVolver) {
                btnDesgVolver.addEventListener("click", () => {
                  if (controladorDesglose) controladorDesglose.cancelar();
                  mostrarVista("catalogo");
                });
              }
              if (catBuscador) {
                catBuscador.addEventListener("input", () => {
                  clearTimeout(catTimer);
                  catTimer = setTimeout(() => {
                    catPagina = 1;
                    cargarCatalogo(false);
                  }, 280);
                });
                catBuscador.addEventListener("search", () => {
                  clearTimeout(catTimer);
                  catPagina = 1;
                  cargarCatalogo(false);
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
                  cargarCatalogo(false);
                });
              }
              if (catSelectOrden) {
                catSelectOrden.addEventListener("change", () => {
                  catOrden = catSelectOrden.value || "defecto";
                  catPagina = 1;
                  cargarCatalogo(false);
                });
              }
              if (catPag) {
                catPag.addEventListener("click", (ev) => {
                  const b = ev.target.closest(".js-paginacion-btn[data-pagina]");
                  if (!b || b.disabled) return;
                  catPagina = Number(b.dataset.pagina) || 1;
                  cargarCatalogo(false);
                });
                catPag.addEventListener("change", (ev) => {
                  if (
                    ev.target &&
                    ev.target.classList.contains("js-paginacion-tamano")
                  ) {
                    catPorPagina = Number(ev.target.value) || 10;
                    catPagina = 1;
                    cargarCatalogo(false);
                  }
                });
              }
              if (catLista) {
                catLista.addEventListener("click", (ev) => {
                  const btnEl = ev.target.closest(".js-cfg-elegir");
                  if (btnEl) {
                    const obj = catItems.find(
                      (x) => x.codigo === btnEl.dataset.codigo,
                    );
                    if (obj) seleccionarElementoDelCatalogo(obj);
                    return;
                  }
                  const btnDesg = ev.target.closest(".js-cfg-ver-desg");
                  if (btnDesg && modoCat && controladorDesglose) {
                    const obj = catItems.find(
                      (x) => x.codigo === btnDesg.dataset.codigo,
                    );
                    if (!obj) return;
                    if (desgTituloEl) {
                      desgTituloEl.textContent = `Artículos de ${obj.nombre} (${obj.codigo})`;
                    }
                    if (desgAccionEl) {
                      desgAccionEl.innerHTML = `<button type="button" id="swal-cfg-desg-elegir" class="btn btn-primario btn-elegir-art" data-codigo="${escapeHtml(obj.codigo)}">Elegir esta categoría</button>`;
                    }
                    mostrarVista("desglose");
                    controladorDesglose.cargar(obj.codigo, almObjetivo);
                  }
                });
              }
              if (desgAccionEl) {
                desgAccionEl.addEventListener("click", (ev) => {
                  const b = ev.target.closest("#swal-cfg-desg-elegir");
                  if (!b) return;
                  const obj = catItems.find(
                    (x) => x.codigo === b.dataset.codigo,
                  );
                  if (obj) seleccionarElementoDelCatalogo(obj);
                });
              }
            }
          },
          preConfirm: () => {
            const artCodigo = (
              document.getElementById("swal-cfg-codigo")?.value || ""
            ).trim();
            const stockRaw = (
              document.getElementById("swal-cfg-stock-min")?.value || ""
            ).trim();
            const stockDisabled = Boolean(
              document.getElementById("swal-cfg-stock-min")?.disabled,
            );
            const stockLimpio =
              typeof limpiarEnteroComas === "function"
                ? limpiarEnteroComas(stockRaw)
                : stockRaw.replace(/,/g, "");
            const disponible =
              document.getElementById("swal-cfg-disponible")?.value || "1";
            const idGrupo = modoCat
              ? document.getElementById("swal-cfg-id-grupo")?.value || ""
              : "";

            if (artCodigo === "") {
              Swal.showValidationMessage(
                modoCat
                  ? "Debes seleccionar una categoría usando 'Buscar en catálogo'."
                  : "Debes seleccionar un artículo usando 'Buscar en catálogo'.",
              );
              return false;
            }
            if (esEdicion && artNombreInit === "") {
              Swal.showValidationMessage(
                modoCat
                  ? "Esta categoría no existe en el catálogo maestro (mae_linea)."
                  : "Este artículo no existe en el catálogo maestro.",
              );
              return false;
            }
            if (
              !stockDisabled &&
              (stockLimpio === "" || !/^\d{1,9}$/.test(stockLimpio))
            ) {
              Swal.showValidationMessage(
                "Ingresa un stock mínimo entero válido (positivo o cero).",
              );
              return false;
            }

            const seleccionArticulos = [];
            let articulosCambiaron = false;
            if (modoCat && artsSeleccionCargada && artsCategoriaLista.length > 0) {
              artsCategoriaLista.forEach((a) => {
                const c = String(a.codigo || "");
                if (!c) return;
                const estNuevo = artsSeleccionMapa.get(c)
                  ? "ACTIVO"
                  : "EXCLUIDO";
                seleccionArticulos.push({ art_codigo: c, estado: estNuevo });
                if (artsInicialMapa.get(c) !== estNuevo) {
                  articulosCambiaron = true;
                }
              });
            }

            return {
              artCodigo,
              stockMinimo: stockDisabled ? "" : stockLimpio,
              stockDisabled,
              disponible: Number(disponible),
              idGrupo,
              seleccionArticulos,
              articulosEnviada: modoCat && artsSeleccionCargada,
              articulosCambiaron,
            };
          },
        }).then((res) => {
          if (!res.isConfirmed || !res.value) return;

          const v = res.value;
          const nomMostrar =
            (datosElementoActual && datosElementoActual.art_nombre) ||
            artNombreInit ||
            "";

          // En modo edición, detectar si realmente hubo cambios antes de pedir confirmación
          if (esEdicion) {
            const mismoStock =
              v.stockDisabled ||
              String(Number(v.stockMinimo || 0)) ===
                String(Number(stockMinInit || 0));
            const mismoDisp = v.disponible === dispInit;
            const mismoGrupo = !modoCat || v.idGrupo === idGrupoInit;

            if (
              mismoStock &&
              mismoDisp &&
              mismoGrupo &&
              !v.articulosCambiaron
            ) {
              Swal.fire({
                icon: "info",
                title: "Sin cambios",
                text: "No se realizaron modificaciones en el registro.",
                timer: 2600,
                timerProgressBar: true,
                confirmButtonColor: COLOR_BTN_PRIMARIO,
                confirmButtonText: "Aceptar",
              });
              return;
            }
          }

          const etiquetaObj = modoCat ? "la categoría" : "el artículo";
          const esReactivar =
            !esEdicion &&
            datosElementoActual &&
            datosElementoActual.registrado &&
            datosElementoActual.disponible === 0;

          let tituloConf;
          let htmlConf;
          let btnConf;

          if (esEdicion) {
            tituloConf = "¿Guardar cambios?";
            htmlConf = `¿Estás seguro de que deseas actualizar la configuración para ${etiquetaObj} <strong>${escapeHtml(v.artCodigo)}</strong>?${nomMostrar ? `<br><span class="swal-articulo-subtitulo">${escapeHtml(nomMostrar)}</span>` : ""}`;
            btnConf = "Sí, guardar cambios";
          } else if (esReactivar) {
            const seraAct = v.disponible === 1;
            tituloConf = seraAct
              ? "¿Reactivar configuración?"
              : "¿Actualizar configuración?";
            htmlConf = `${modoCat ? "La categoría" : "El artículo"} <strong>${escapeHtml(v.artCodigo)}</strong>${nomMostrar ? `<br><span class="swal-articulo-subtitulo">${escapeHtml(nomMostrar)}</span>` : ""}<br><br>Ya se encuentra ${modoCat ? "registrada pero inactiva" : "registrado pero inactivo"}. ¿Deseas ${seraAct ? "activarla" : "actualizarla"} con el nuevo stock mínimo?`;
            btnConf = seraAct ? "Sí, reactivar" : "Sí, guardar";
          } else {
            tituloConf = "¿Guardar nuevo registro?";
            htmlConf = `¿Estás seguro de que deseas registrar esta configuración para ${etiquetaObj} <strong>${escapeHtml(v.artCodigo)}</strong>?${nomMostrar ? `<br><span class="swal-articulo-subtitulo">${escapeHtml(nomMostrar)}</span>` : ""}`;
            btnConf = "Sí, guardar";
          }

          swalConfirmar({
            title: tituloConf,
            html: htmlConf,
            confirmButtonText: btnConf,
          }).then((confRes) => {
            if (!confRes.isConfirmed) return;

            swalCargando(
              esEdicion ? "Actualizando registro..." : "Guardando registro...",
            );

            const fd = new FormData();
            fd.append("csrf_token", csrfTokenIndex);
            fd.append("accion", esEdicion ? "editar" : "crear");
            fd.append("almacen", almObjetivo);
            fd.append("art_codigo", v.artCodigo);
            fd.append("stock_minimo", v.stockMinimo);
            fd.append("disponible", String(v.disponible));
            if (modoCat) {
              fd.append("id_grupo", v.idGrupo);
              fd.append(
                "articulos_seleccion_enviada",
                v.articulosEnviada ? "1" : "0",
              );
              fd.append(
                "articulos_seleccion_json",
                JSON.stringify(v.seleccionArticulos),
              );
            }
            if (esEdicion) {
              fd.append("emp_original", empObjetivo);
              fd.append("art_original", artObjetivo);
              fd.append("alm_original", almObjetivo);
            }

            fetchJson(
              appUrl("api/gestionar_configuracion.php"),
              { method: "POST", body: fd },
              "No se pudo guardar la configuración.",
            )
              .then((resp) => {
                if (resp.sin_cambios) {
                  Swal.fire({
                    icon: "info",
                    title: "Sin cambios",
                    text: resp.mensaje || "No se realizaron modificaciones.",
                    timer: 2600,
                    timerProgressBar: true,
                    confirmButtonColor: COLOR_BTN_PRIMARIO,
                    confirmButtonText: "Aceptar",
                  });
                  return;
                }
                if (typeof cargarTablaIndex === "function") {
                  cargarTablaIndex();
                }
                swalExitoAuto(
                  esEdicion ? "¡Registro actualizado!" : "¡Registro guardado!",
                  resp.mensaje || "Operación completada.",
                  2200,
                );
              })
              .catch((err) => {
                swalError(
                  "Error",
                  (err && err.message) || "No se pudo guardar el registro.",
                );
              });
          });
        });
      })
      .catch((err) => {
        swalError(
          "Error",
          (err && err.message) || "No se pudo abrir el formulario.",
        );
      });
  }

  const btnNuevo = document.getElementById("btn-nuevo-registro");
  if (btnNuevo) {
    btnNuevo.addEventListener("click", () => abrirModalConfiguracion());
  }

  document.addEventListener("click", function (e) {
    const btnEdit = e.target.closest
      ? e.target.closest(".js-editar-registro")
      : null;
    if (!btnEdit) return;
    abrirModalConfiguracion({
      empCodigo: btnEdit.dataset.emp || "001",
      artCodigo: btnEdit.dataset.art || "",
      almCodigo: btnEdit.dataset.alm || almCodigoActivo || "",
    });
  });

  return abrirModalConfiguracion;
}

window.iniciarModalConfiguracionIndex = iniciarModalConfiguracionIndex;
