// Modal unificado de Crear y Editar configuración de stock (artículos y categorías) sobre index.php.

function iniciarModalConfiguracionIndex(ctx) {
  const { almCodigoActivo, csrfTokenIndex, cargarTablaIndex } = ctx;

  function construirInfoElementoHtml(nombre, stockFmt, modoCat, cantArts, avisoInactivo = false) {
    const badgeCant = modoCat
      ? `<span class="badge badge-inactivo badge-sm">${pluralizar(Number(cantArts) || 0, "artículo", "artículos")}</span>`
      : "";
    const avisoHtml = avisoInactivo
      ? '<div class="alerta-articulo-aviso" style="width:100%;">Ya existe como inactivo: al guardar se reactivará o actualizará.</div>'
      : "";
    return `
      <div class="info-articulo-fila">
        <span class="articulo-nombre-destacado">${escapeHtml(nombre)}</span>
        <span class="articulo-stock-tag">Stock real: <strong>${escapeHtml(stockFmt || "0")}</strong></span>
        ${badgeCant}
      </div>${avisoHtml}`;
  }

  function abrirModalConfiguracion(opciones = {}) {
    if (typeof Swal === "undefined") return;

    const esEdicion = Boolean(opciones.artCodigo);
    const empObjetivo = String(opciones.empCodigo || "001").trim();
    const artObjetivo = String(opciones.artCodigo || "").trim();
    const almObjetivo = String(opciones.almCodigo || almCodigoActivo || "").trim();

    swalCargando(esEdicion ? "Cargando registro..." : "Preparando formulario...");

    const paramsInit = new URLSearchParams({ alm: almObjetivo });
    if (esEdicion) {
      paramsInit.set("emp", empObjetivo);
      paramsInit.set("art", artObjetivo);
    }

    fetchJson(
      appUrl(`api/almacenes/configuraciones/modal?${paramsInit.toString()}`),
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
        const stockMinInit = reg ? String(reg.stock_minimo || "") : "";
        const dispInit = reg ? Number(reg.disponible) : 1;
        const idGrupoInit = reg && reg.id_grupo !== null && reg.id_grupo !== undefined ? String(reg.id_grupo) : "";
        const stockMinFmtInit = stockMinInit !== "" ? formatearEnteroComas(stockMinInit) : "";

        const opcionesGrupoHtml = grupos
          .map(
            (g) =>
              `<option value="${Number(g.id_grupo)}" data-stock-minimo="${escapeHtml(String(g.stock_minimo || "0"))}" ${idGrupoInit === String(g.id_grupo) ? "selected" : ""}>${escapeHtml(g.nombre)}</option>`,
          )
          .join("");

        let infoInicialHtml = "";
        if (esEdicion) {
          infoInicialHtml =
            artNombreInit !== ""
              ? construirInfoElementoHtml(artNombreInit, reg.stock_actual_formateado, modoCat, reg.cant_articulos)
              : `<span class="badge badge-alerta badge-sm">No encontrado</span><span class="alerta-articulo-error">${modoCat ? "Esta categoría no existe en el catálogo maestro (mae_linea)." : "Este artículo no existe en el catálogo maestro."}</span>`;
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
            </div>`
          : "";

        const bloqueGrupoHtml = modoCat
          ? `
            <div class="campo">
              <label for="swal-cfg-id-grupo">Grupo (opcional)</label>
              <select id="swal-cfg-id-grupo"><option value="">No aplica</option>${opcionesGrupoHtml}</select>
              <small id="swal-cfg-aviso-grupo" class="campo-ayuda-grupo" style="display:none;">El stock mínimo se controla directamente desde el grupo seleccionado.</small>
            </div>`
          : "";

        const bloqueClasificacionHtml = !modoCat
          ? `
            <div class="modal-cfg-fila-3">
              <div class="campo"><label for="swal-cfg-categoria">Categoría</label><input type="text" id="swal-cfg-categoria" value="${escapeHtml(reg ? String(reg.categoria || "") : "")}" readonly placeholder="-"></div>
              <div class="campo"><label for="swal-cfg-familia">Familia</label><input type="text" id="swal-cfg-familia" value="${escapeHtml(reg ? String(reg.fam_nombre || "") : "")}" readonly placeholder="-"></div>
              <div class="campo"><label for="swal-cfg-tfa">Tipo familia</label><input type="text" id="swal-cfg-tfa" value="${escapeHtml(reg ? String(reg.tfa_nombre || "") : "")}" readonly placeholder="-"></div>
            </div>`
          : "";

        const campoCodigoHtml = esEdicion
          ? `<input type="text" id="swal-cfg-codigo" maxlength="${maxLen}" value="${escapeHtml(artCodigoInit)}" readonly autocomplete="off">`
          : `<div class="campo-con-boton">
              <input type="text" id="swal-cfg-codigo" maxlength="${maxLen}" value="" readonly autocomplete="off" placeholder="${modoCat ? "Selecciona una categoría..." : "Selecciona un artículo..."}">
              <button type="button" id="swal-cfg-btn-catalogo" class="btn btn-secundario btn-catalogo">Buscar en catálogo</button>
            </div>`;

        const vistaCatalogoHtml = !esEdicion
          ? construirHtmlVistaCatalogo({
              prefijoId: "swal-cfg",
              textoVolver: "← Volver al formulario",
              titulo: modoCat
                ? `Catálogo de Categorías (Almacenes ${almEtiqueta} - ${almNombre})`
                : `Catálogo de Artículos (Almacén ${almEtiqueta} - ${almNombre})`,
              placeholder: modoCat
                ? "Buscar por código o nombre de categoría..."
                : "Buscar por código, nombre, categoría o familia...",
            }) +
            (modoCat
              ? `
                <div id="swal-cfg-vista-desglose" class="catalogo-desglose-vista" style="display:none;text-align:left;">
                  <div class="catalogo-desglose-barra-top" style="margin-bottom:10px;">
                    <div class="catalogo-desglose-barra-izq">
                      <button type="button" id="swal-cfg-desglose-volver" class="btn btn-secundario btn-desglose-volver">← Volver al catálogo</button>
                      <div id="swal-cfg-desglose-titulo" class="catalogo-desglose-titulo"></div>
                    </div>
                    <div id="swal-cfg-desglose-accion"></div>
                  </div>
                  ${construirHtmlPanelDesglose("swal-cfg-desg")}
                </div>`
              : "")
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
                  <input type="text" inputmode="numeric" id="swal-cfg-stock-min" maxlength="11" autocomplete="off" placeholder="${esEdicion ? "" : "20"}" value="${escapeHtml(stockMinFmtInit)}">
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
          </div>${vistaCatalogoHtml}`;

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
        let controladorCatalogo = null;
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
            if (controladorCatalogo) controladorCatalogo.cancelar();
            if (controladorDesglose) controladorDesglose.cancelar();
          },
          didOpen: () => {
            const $id = (id) => document.getElementById(id);
            const popupEl = Swal.getPopup();
            const accionesSwal = Swal.getActions();
            const vistaForm = $id("swal-cfg-vista-form");
            const vistaCatalogo = $id("swal-cfg-vista-catalogo");
            const vistaDesglose = $id("swal-cfg-vista-desglose");
            const inpCodigo = $id("swal-cfg-codigo");
            const infoEl = $id("swal-cfg-info");
            const inpStockMin = $id("swal-cfg-stock-min");
            const sufijoUnidad = $id("swal-cfg-sufijo-unidad");
            const selGrupo = $id("swal-cfg-id-grupo");
            const avisoGrupo = $id("swal-cfg-aviso-grupo");
            const inpCat = $id("swal-cfg-categoria");
            const inpFam = $id("swal-cfg-familia");
            const inpTfa = $id("swal-cfg-tfa");
            const bloqueArts = $id("swal-cfg-bloque-articulos");
            const resumenArts = $id("swal-cfg-arts-resumen");
            const filtroArts = $id("swal-cfg-filtro-arts");
            const listaArts = $id("swal-cfg-lista-arts");

            if (inpStockMin) vincularInputEnteroConComas(inpStockMin);

            // Sincronización de Stock mínimo cuando hay grupo seleccionado
            let stockIndividualPrevio = inpStockMin ? inpStockMin.value : "";
            function sincronizarStockPorGrupo() {
              if (!selGrupo || !inpStockMin) return;
              if (selGrupo.value !== "") {
                if (!inpStockMin.disabled) stockIndividualPrevio = inpStockMin.value;
                const opt = selGrupo.options[selGrupo.selectedIndex];
                inpStockMin.value = formatearEnteroComas(
                  (opt && opt.dataset.stockMinimo) || stockIndividualPrevio || "0",
                );
                inpStockMin.disabled = true;
                if (avisoGrupo) avisoGrupo.style.display = "block";
              } else {
                inpStockMin.disabled = false;
                inpStockMin.value = formatearEnteroComas(stockIndividualPrevio);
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
              const q = filtroArts ? filtroArts.value.trim().toLowerCase() : "";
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

              const umeRes = resolverUnidadDesglose(unidades, null, artsUnidadCat);
              resumenArts.innerHTML = `Contando <strong>${marcados}</strong> de ${artsCategoriaLista.length} · Stock seleccionado: <strong>${escapeHtml(formatearStockOCero(sumaStock, "", umeRes))}</strong>`;

              const visibles = filtrarArticulosDesglose(artsCategoriaLista, q, false);
              if (visibles.length === 0) {
                listaArts.innerHTML = '<div class="form-articulos-vacio">Sin artículos que coincidan con el filtro.</div>';
                return;
              }

              listaArts.innerHTML = visibles
                .map((a) => {
                  const cod = String(a.codigo || "");
                  const marcado = Boolean(artsSeleccionMapa.get(cod));
                  const stockTxt = formatearStockOCero(a.stock_actual, a.stock_formateado || "", a.unidad_medida || "");
                  const badgePend =
                    String(a.estado_articulo || "").toUpperCase() === "PENDIENTE"
                      ? '<span class="badge-art-estado badge-art-pendiente">Nuevo</span>'
                      : "";
                  return `
                    <label class="form-articulos-item${marcado ? "" : " form-articulos-item-off"}">
                      <input type="checkbox" class="chk-art-contar js-swal-cfg-art-chk" data-art="${escapeHtml(cod)}" ${marcado ? "checked" : ""}>
                      <span class="form-articulos-cod">${escapeHtml(cod)}</span>
                      <span class="form-articulos-nom" title="${escapeHtml(a.nombre || "")}">${escapeHtml(a.nombre || "")}</span>
                      ${badgePend}
                      <span class="form-articulos-stock">${escapeHtml(stockTxt)}</span>
                    </label>`;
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
              if (resumenArts) resumenArts.textContent = "Cargando artículos de la categoría...";
              listaArts.innerHTML = '<div class="form-articulos-vacio">Cargando...</div>';
              artsSeleccionCargada = false;

              const p = new URLSearchParams({ alm: almObjetivo });
              fetchJson(
                appUrl(`api/almacenes/catalogo/desglose/categoria/${encodeURIComponent(cod)}?${p.toString()}`),
                { signal: artsAbortCtrl.signal },
              )
                .then((data) => {
                  artsCategoriaLista = Array.isArray(data.articulos) ? data.articulos : [];
                  if (!data.tabla_articulos_disponible || artsCategoriaLista.length === 0) {
                    bloqueArts.style.display = "none";
                    return;
                  }
                  artsUnidadCat = String(data.unidad_medida || "");
                  const controlExist = Boolean(data.control_articulos_activo);
                  artsSeleccionMapa = new Map();
                  artsInicialMapa = new Map();
                  artsCategoriaLista.forEach((a) => {
                    const c = String(a.codigo || "");
                    if (!c) return;
                    const est = String(a.estado_articulo || "").toUpperCase();
                    artsSeleccionMapa.set(c, controlExist ? est === "ACTIVO" : true);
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
                if (!chk || !chk.dataset.art) return;
                artsSeleccionMapa.set(String(chk.dataset.art), Boolean(chk.checked));
                renderListaArtsCategoria();
              });
            }
            if (filtroArts) {
              filtroArts.addEventListener("input", renderListaArtsCategoria);
              filtroArts.addEventListener("search", renderListaArtsCategoria);
            }
            const marcarTodosArts = (valor) => {
              artsCategoriaLista.forEach((a) => artsSeleccionMapa.set(String(a.codigo || ""), valor));
              renderListaArtsCategoria();
            };
            const btnArtsTodos = $id("swal-cfg-arts-todos");
            const btnArtsNinguno = $id("swal-cfg-arts-ninguno");
            if (btnArtsTodos) btnArtsTodos.addEventListener("click", () => marcarTodosArts(true));
            if (btnArtsNinguno) btnArtsNinguno.addEventListener("click", () => marcarTodosArts(false));

            if (esEdicion && modoCat && artCodigoInit !== "") cargarArticulosCategoria(artCodigoInit);

            // Vista embebida de Catálogo (solo en modo Crear)
            if (!esEdicion && vistaCatalogo) {
              const desgTituloEl = $id("swal-cfg-desglose-titulo");
              const desgAccionEl = $id("swal-cfg-desglose-accion");
              if (modoCat) {
                controladorDesglose = crearControladorDesgloseCategoria("swal-cfg-desg", {
                  usarCache: true,
                  soloConStockInicial: true,
                });
              }

              function mostrarVista(vista) {
                if (vistaForm) vistaForm.style.display = vista === "form" ? "flex" : "none";
                if (vistaCatalogo) vistaCatalogo.style.display = vista === "catalogo" ? "block" : "none";
                if (vistaDesglose) vistaDesglose.style.display = vista === "desglose" ? "block" : "none";
                if (accionesSwal) accionesSwal.style.display = vista === "form" ? "" : "none";
                if (popupEl) popupEl.style.width = vista === "form" ? "min(760px, 96vw)" : "min(1180px, 96vw)";
                Swal.resetValidationMessage();
              }

              function seleccionarElementoDelCatalogo(item) {
                if (!item) return;
                const cod = String(item.codigo || "").trim();
                const nom = String(item.nombre || "").trim();
                const ume = String(item.unidad_medida || "").trim();
                const registrado = item.disponible !== null && item.disponible !== undefined;
                const disp = registrado ? Number(item.disponible) : null;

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
                  registrado,
                  disponible: disp,
                };

                if (infoEl) {
                  infoEl.innerHTML = construirInfoElementoHtml(
                    nom,
                    item.stock_formateado,
                    modoCat,
                    item.cant_articulos,
                    registrado && disp === 0,
                  );
                }
                if (modoCat) cargarArticulosCategoria(cod);
                mostrarVista("form");
                if (inpStockMin && !inpStockMin.disabled) setTimeout(() => inpStockMin.focus(), 60);
              }

              controladorCatalogo = crearControladorCatalogoPaginado({
                prefijoId: "swal-cfg",
                almCodigo: almObjetivo,
                etiquetaItem: modoCat ? "categorías" : "artículos",
                textoCargando: "Cargando catálogo...",
                renderTabla: (lista, listaEl) => {
                  if (!lista || lista.length === 0) {
                    listaEl.innerHTML = '<div class="catalogo-vacio">No se encontraron resultados.</div>';
                    return;
                  }
                  const tarjetas = [];
                  const filas = lista
                    .map((art) => {
                      const badgeInac =
                        art.disponible === 0 ? ' <span class="badge badge-inactivo badge-sm">Inactivo</span>' : "";
                      const codEsc = escapeHtml(art.codigo);
                      const nomEsc = escapeHtml(art.nombre);
                      const stockEsc = escapeHtml(art.stock_formateado || "0");
                      let colMedio;
                      let resumenExtraCard;
                      let detalleCardHtml;
                      let menuCardHtml = `<button type="button" class="tarjeta-menu-item js-cfg-elegir" data-codigo="${codEsc}" role="menuitem">Elegir</button>`;

                      if (modoCat) {
                        const cantTot = Number(art.cant_articulos) || 0;
                        const cantConStock = Number(art.cant_articulos_con_stock ?? cantTot) || 0;
                        const cantSinStock = Math.max(0, cantTot - cantConStock);
                        const lblArts = `Ver artículos (${cantConStock} stock | ${cantSinStock} sin stock)`;
                        colMedio = `<td class="catalogo-celda-articulos"><button type="button" class="btn btn-desglose js-cfg-ver-desg" data-codigo="${codEsc}" title="Ver artículos (${cantConStock} con stock y ${cantSinStock} sin stock)">${lblArts}</button></td>`;
                        resumenExtraCard = construirMetricaTarjetaHtml(
                          "Artículos",
                          `${cantConStock} stock | ${cantSinStock} sin stock`,
                        );
                        menuCardHtml += `<div class="tarjeta-menu-divisor"></div><button type="button" class="tarjeta-menu-item js-cfg-ver-desg" data-codigo="${codEsc}" role="menuitem">${lblArts}</button>`;
                        detalleCardHtml = `
                          <div class="tarjeta-detalle-item tarjeta-detalle-completo">
                            <span class="tarjeta-detalle-clave">Artículos</span>
                            <div class="tarjeta-detalle-articulos">
                              <button type="button" class="btn btn-desglose js-cfg-ver-desg" data-codigo="${codEsc}">${lblArts}</button>
                            </div>
                          </div>
                          <div class="tarjeta-detalle-item tarjeta-detalle-completo">
                            <button type="button" class="btn btn-primario btn-elegir-art modal-tarjeta-btn-full js-cfg-elegir" data-codigo="${codEsc}">Elegir esta categoría</button>
                          </div>`;
                      } else {
                        const metas = [
                          ["Cat.:", art.categoria],
                          ["Fam.:", art.fam_nombre],
                          ["Tipo:", art.tfa_nombre],
                        ]
                          .filter(([, val]) => Boolean(val))
                          .map(
                            ([k, v]) =>
                              `<div class="catalogo-meta-fila"><span class="catalogo-meta-clave">${k}</span><span class="catalogo-meta-valor">${escapeHtml(v)}</span></div>`,
                          );
                        colMedio = `<td class="catalogo-celda-clasificacion">${metas.length ? `<div class="catalogo-meta">${metas.join("")}</div>` : "-"}</td>`;
                        resumenExtraCard = construirMetricaTarjetaHtml("Categoría", art.categoria || "-");
                        detalleCardHtml = `
                          <div class="tarjeta-detalle-item"><span class="tarjeta-detalle-clave">Categoría</span><span class="tarjeta-detalle-valor">${escapeHtml(art.categoria || "-")}</span></div>
                          <div class="tarjeta-detalle-item"><span class="tarjeta-detalle-clave">Familia</span><span class="tarjeta-detalle-valor">${escapeHtml(art.fam_nombre || "-")}</span></div>
                          <div class="tarjeta-detalle-item"><span class="tarjeta-detalle-clave">Tipo familia</span><span class="tarjeta-detalle-valor">${escapeHtml(art.tfa_nombre || "-")}</span></div>
                          <div class="tarjeta-detalle-item tarjeta-detalle-completo">
                            <button type="button" class="btn btn-primario btn-elegir-art modal-tarjeta-btn-full js-cfg-elegir" data-codigo="${codEsc}">Elegir este artículo</button>
                          </div>`;
                      }

                      tarjetas.push(
                        construirTarjetaExpandibleHtml({
                          claseExtra: art.disponible === 0 ? "tarjeta-inactiva" : "",
                          titulo: art.nombre || "",
                          badgeHtml: badgeInac,
                          subcodigo: art.codigo || "",
                          menuHtml: construirBotonMenuTresPuntosHtml(menuCardHtml),
                          metricasHtml:
                            construirMetricaTarjetaHtml("Stock físico", art.stock_formateado || "0", true) +
                            resumenExtraCard,
                          detalleHtml: detalleCardHtml,
                        }),
                      );

                      return `<tr class="fila-catalogo-modal"><td class="catalogo-celda-codigo">${codEsc}</td><td class="catalogo-celda-nombre">${nomEsc}${badgeInac}</td>${colMedio}<td class="catalogo-celda-stock"><strong>${stockEsc}</strong></td><td class="catalogo-celda-accion"><button type="button" class="btn btn-primario btn-elegir-art js-cfg-elegir" data-codigo="${codEsc}">Elegir</button></td></tr>`;
                    })
                    .join("");

                  listaEl.innerHTML = `
                    <table class="catalogo-tabla">
                      <thead><tr>
                        <th class="catalogo-th-codigo">Código</th>
                        <th class="catalogo-th-nombre">${modoCat ? "Categoría" : "Artículo"}</th>
                        ${modoCat ? '<th class="catalogo-th-articulos">Artículos</th>' : '<th class="catalogo-th-clasificacion">Clasificación</th>'}
                        <th class="catalogo-th-stock">Stock físico</th>
                        <th class="catalogo-th-accion">Acción</th>
                      </tr></thead>
                      <tbody>${filas}</tbody>
                    </table>
                    <div class="modal-tarjetas-movil">${tarjetas.join("")}</div>`;
                },
                alClickLista: (ev, items) => {
                  const btnEl = ev.target.closest && ev.target.closest(".js-cfg-elegir");
                  if (btnEl) {
                    const obj = items.find((x) => x.codigo === btnEl.dataset.codigo);
                    if (obj) seleccionarElementoDelCatalogo(obj);
                    return;
                  }
                  const btnDesg = ev.target.closest && ev.target.closest(".js-cfg-ver-desg");
                  if (btnDesg && modoCat && controladorDesglose) {
                    const obj = items.find((x) => x.codigo === btnDesg.dataset.codigo);
                    if (!obj) return;
                    if (desgTituloEl) desgTituloEl.textContent = `Artículos de ${obj.nombre} (${obj.codigo})`;
                    if (desgAccionEl) {
                      desgAccionEl.innerHTML = `<button type="button" id="swal-cfg-desg-elegir" class="btn btn-primario btn-elegir-art" data-codigo="${escapeHtml(obj.codigo)}">Elegir esta categoría</button>`;
                    }
                    mostrarVista("desglose");
                    controladorDesglose.cargar(obj.codigo, almObjetivo);
                  }
                },
              });

              const btnAbrirCat = $id("swal-cfg-btn-catalogo");
              if (btnAbrirCat) {
                btnAbrirCat.addEventListener("click", () => {
                  mostrarVista("catalogo");
                  controladorCatalogo.cargar(controladorCatalogo.obtenerItems().length === 0, true);
                  controladorCatalogo.enfocarBuscador();
                });
              }
              const btnVolverForm = $id("swal-cfg-volver-form");
              if (btnVolverForm) btnVolverForm.addEventListener("click", () => mostrarVista("form"));
              const btnDesgVolver = $id("swal-cfg-desglose-volver");
              if (btnDesgVolver) {
                btnDesgVolver.addEventListener("click", () => {
                  if (controladorDesglose) controladorDesglose.cancelar();
                  mostrarVista("catalogo");
                });
              }
              if (desgAccionEl) {
                desgAccionEl.addEventListener("click", (ev) => {
                  const b = ev.target.closest && ev.target.closest("#swal-cfg-desg-elegir");
                  if (!b) return;
                  const obj = controladorCatalogo.obtenerItems().find((x) => x.codigo === b.dataset.codigo);
                  if (obj) seleccionarElementoDelCatalogo(obj);
                });
              }
            }
          },
          preConfirm: () => {
            const inpStock = document.getElementById("swal-cfg-stock-min");
            const artCodigo = (document.getElementById("swal-cfg-codigo")?.value || "").trim();
            const stockDisabled = Boolean(inpStock?.disabled);
            const stockLimpio = limpiarEnteroComas((inpStock?.value || "").trim());
            const disponible = document.getElementById("swal-cfg-disponible")?.value || "1";
            const idGrupo = modoCat ? document.getElementById("swal-cfg-id-grupo")?.value || "" : "";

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
            if (!stockDisabled && (stockLimpio === "" || !/^\d{1,9}$/.test(stockLimpio))) {
              Swal.showValidationMessage("Ingresa un stock mínimo entero válido (positivo o cero).");
              return false;
            }

            const seleccionArticulos = [];
            let articulosCambiaron = false;
            if (modoCat && artsSeleccionCargada && artsCategoriaLista.length > 0) {
              artsCategoriaLista.forEach((a) => {
                const c = String(a.codigo || "");
                if (!c) return;
                const estNuevo = artsSeleccionMapa.get(c) ? "ACTIVO" : "EXCLUIDO";
                seleccionArticulos.push({ art_codigo: c, estado: estNuevo });
                if (artsInicialMapa.get(c) !== estNuevo) articulosCambiaron = true;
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
          const nomMostrar = (datosElementoActual && datosElementoActual.art_nombre) || artNombreInit || "";

          if (esEdicion) {
            const mismoStock = v.stockDisabled || Number(v.stockMinimo || 0) === Number(stockMinInit || 0);
            if (mismoStock && v.disponible === dispInit && (!modoCat || v.idGrupo === idGrupoInit) && !v.articulosCambiaron) {
              swalInfoAuto("Sin cambios", "No se realizaron modificaciones en el registro.", 2600);
              return;
            }
          }

          const etiquetaObj = modoCat ? "la categoría" : "el artículo";
          const subtituloHtml = nomMostrar ? `<br><span class="swal-articulo-subtitulo">${escapeHtml(nomMostrar)}</span>` : "";
          const esReactivar = !esEdicion && datosElementoActual && datosElementoActual.registrado && datosElementoActual.disponible === 0;

          let tituloConf;
          let htmlConf;
          let btnConf;
          if (esEdicion) {
            tituloConf = "¿Guardar cambios?";
            htmlConf = `¿Estás seguro de que deseas actualizar la configuración para ${etiquetaObj} <strong>${escapeHtml(v.artCodigo)}</strong>?${subtituloHtml}`;
            btnConf = "Sí, guardar cambios";
          } else if (esReactivar) {
            const seraAct = v.disponible === 1;
            tituloConf = seraAct ? "¿Reactivar configuración?" : "¿Actualizar configuración?";
            htmlConf = `${modoCat ? "La categoría" : "El artículo"} <strong>${escapeHtml(v.artCodigo)}</strong>${subtituloHtml}<br><br>Ya se encuentra ${modoCat ? "registrada pero inactiva" : "registrado pero inactivo"}. ¿Deseas ${seraAct ? "activarla" : "actualizarla"} con el nuevo stock mínimo?`;
            btnConf = seraAct ? "Sí, reactivar" : "Sí, guardar";
          } else {
            tituloConf = "¿Guardar nuevo registro?";
            htmlConf = `¿Estás seguro de que deseas registrar esta configuración para ${etiquetaObj} <strong>${escapeHtml(v.artCodigo)}</strong>?${subtituloHtml}`;
            btnConf = "Sí, guardar";
          }

          swalConfirmar({ title: tituloConf, html: htmlConf, confirmButtonText: btnConf }).then((confRes) => {
            if (!confRes.isConfirmed) return;
            swalCargando(esEdicion ? "Actualizando registro..." : "Guardando registro...");

            const payloadCfg = {
              almacen: almObjetivo,
              art_codigo: v.artCodigo,
              stock_minimo: v.stockMinimo,
              disponible: v.disponible,
            };
            if (modoCat) {
              payloadCfg.id_grupo = v.idGrupo;
              payloadCfg.articulos_seleccion_enviada = v.articulosEnviada ? "1" : "0";
              payloadCfg.articulos_seleccion_json = v.seleccionArticulos;
            }
            if (esEdicion) {
              payloadCfg.emp_original = empObjetivo;
              payloadCfg.art_original = artObjetivo;
              payloadCfg.alm_original = almObjetivo;
            }

            const urlCfg = esEdicion
              ? appUrl(`api/almacenes/configuraciones/${encodeURIComponent(artObjetivo)}`)
              : appUrl("api/almacenes/configuraciones");

            fetchJsonRest(
              urlCfg,
              esEdicion ? "PUT" : "POST",
              payloadCfg,
              csrfTokenIndex,
              "No se pudo guardar la configuración.",
            )
              .then((resp) => {
                if (resp.sin_cambios) {
                  swalInfoAuto("Sin cambios", resp.mensaje || "No se realizaron modificaciones.", 2600);
                  return;
                }
                if (typeof cargarTablaIndex === "function") cargarTablaIndex();
                swalExitoAuto(
                  esEdicion ? "¡Registro actualizado!" : "¡Registro guardado!",
                  resp.mensaje || "Operación completada.",
                  2200,
                );
              })
              .catch((err) => swalError("Error", (err && err.message) || "No se pudo guardar el registro."));
          });
        });
      })
      .catch((err) => swalError("Error", (err && err.message) || "No se pudo abrir el formulario."));
  }

  const btnNuevo = document.getElementById("btn-nuevo-registro");
  if (btnNuevo) btnNuevo.addEventListener("click", () => abrirModalConfiguracion());

  document.addEventListener("click", (e) => {
    const btnEdit = e.target.closest && e.target.closest(".js-editar-registro");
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
