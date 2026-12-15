// Modal de creación/edición de grupos de categorías y catálogo embebido (index.php).

function crearAbrirModalGrupoIndex(ctx) {
  const { almCodigoActivo, csrfTokenIndex } = ctx;

  function construirItemCategoriaGrupoHtml(cod, nombre, stockNum, stockFmt, unidad, checked, badgeHtml) {
    const codEsc = escapeHtml(cod);
    const nomEsc = escapeHtml(nombre);
    const stockTxt = formatearStockOCero(stockNum, stockFmt || "", unidad || "");
    return `
      <label class="modal-grupo-cat-item" data-texto="${escapeHtml(`${cod} ${nombre}`.toLowerCase())}">
        <input type="checkbox" class="js-chk-cat-grupo" value="${codEsc}" data-stock="${stockNum}" data-unidad="${escapeHtml(unidad || "")}" ${checked ? "checked" : ""}>
        <span class="modal-grupo-cat-cod">${codEsc}</span>
        <span class="modal-grupo-cat-nom">${nomEsc} ${badgeHtml}</span>
        <button type="button" class="btn btn-desglose js-grp-ver-arts-lista" data-codigo="${codEsc}" data-nombre="${nomEsc}" style="height:26px;padding:0 9px;font-size:11.5px;flex-shrink:0;" title="Elegir qué artículos contar en esta categoría">Seleccionar artículos</button>
        <span class="modal-grupo-cat-stock">${escapeHtml(stockTxt)}</span>
      </label>`;
  }

  function abrirModalGrupo(idGrupoEditar = null, preseleccionarLin = "") {
    const esEdicion = Boolean(idGrupoEditar);
    swalCargando(esEdicion ? "Cargando grupo..." : "Cargando categorías...");

    const params = new URLSearchParams({ accion: "datos_modal_grupo", alm: almCodigoActivo });
    if (esEdicion) params.set("id_grupo", String(idGrupoEditar));

    fetchJson(
      appUrl(`api/gestionar_grupos.php?${params.toString()}`),
      {},
      "No se pudieron cargar los datos del grupo.",
    )
      .then((data) => {
        const grupo = data.grupo || null;
        const categorias = Array.isArray(data.categorias) ? data.categorias : [];
        const nombreInit = grupo ? String(grupo.nombre || "").trim() : "";
        const stockMinInit = grupo ? String(grupo.stock_minimo || "0").trim() : "";
        const dispInit = grupo ? Number(grupo.disponible) : 1;
        const catsIniciales = categorias
          .filter((c) => Boolean(c.seleccionada))
          .map((c) => String(c.lin_codigo || "").trim())
          .sort();

        const normalizarNum = (val) => {
          const n = Number(String(val ?? "").trim());
          return Number.isFinite(n) ? String(Math.round(n)) : String(val ?? "").trim();
        };

        const listaCatsHtml =
          categorias.length === 0
            ? '<div class="modal-grupo-vacio">No hay categorías libres configuradas en este almacén. Primero registra categorías con "+ Nuevo registro".</div>'
            : categorias
                .map((cat) =>
                  construirItemCategoriaGrupoHtml(
                    cat.lin_codigo,
                    cat.lin_nombre,
                    Number(cat.stock_actual) || 0,
                    cat.stock_formateado,
                    cat.unidad_medida,
                    Boolean(cat.seleccionada) || (preseleccionarLin !== "" && cat.lin_codigo === preseleccionarLin),
                    cat.seleccionada
                      ? '<span class="badge-cat-en-grupo">En el grupo</span>'
                      : '<span class="badge-cat-sin-grupo">Sin grupo</span>',
                  ),
                )
                .join("");

        let controladorCatalogo = null;
        let controladorDesgloseCat = null;
        const seleccionesPendientesGrupo = new Map();

        const vistaCatalogoHtml = construirHtmlVistaCatalogo({
          prefijoId: "swal-grp",
          claseContenedor: "catalogo-modal",
          textoVolver: "← Volver al grupo",
          titulo: "Catálogo de Categorías",
          placeholder: "044 | MB COLORES",
          textoInicial: "Cargando categorías...",
          opcionesOrden: [
            ["defecto", "Por defecto (Código)"],
            ["desc", "Stock: mayor a menor (↓)"],
            ["asc", "Stock: menor a mayor (↑)"],
          ],
        });

        Swal.fire({
          title: esEdicion ? `Editar grupo: ${escapeHtml(nombreInit)}` : "Crear nuevo grupo",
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
                  <input type="text" inputmode="numeric" id="swal-grp-minimo" maxlength="11" autocomplete="off" value="${escapeHtml(formatearEnteroComas(stockMinInit))}" placeholder="0">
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
                    <button type="button" id="swal-grp-btn-catalogo" class="btn btn-secundario btn-grp-catalogo" title="Buscar y agregar categorías directamente desde el catálogo maestro">+ Buscar en catálogo</button>
                  </div>
                </div>
                <input type="search" id="swal-grp-buscar-cat" class="modal-grupo-buscador" placeholder="Filtrar categoría por código o nombre..." autocomplete="off">
                <div id="swal-grp-lista-cats" class="modal-grupo-cats-lista">${listaCatsHtml}</div>
                <div id="swal-grp-resumen-total" class="desglose-grupo-resumen" style="margin-top:6px;margin-bottom:0;justify-content:space-between;">
                  <span>TOTAL: <strong id="swal-grp-total-cats">0 categorías</strong></span>
                  <span>Stock consolidado: <strong id="swal-grp-total-stock">-</strong></span>
                </div>
              </div>
            </div>
            ${vistaCatalogoHtml}
            <div id="swal-grp-vista-desglose" class="catalogo-desglose-vista" style="display:none;text-align:left;">
              <div class="catalogo-desglose-barra-top" style="margin-bottom:10px;">
                <div class="catalogo-desglose-barra-izq">
                  <button type="button" id="swal-grp-desglose-volver" class="btn btn-secundario btn-desglose-volver">← Volver al catálogo</button>
                  <div id="swal-grp-desglose-titulo" class="catalogo-desglose-titulo"></div>
                </div>
                <div id="swal-grp-desglose-accion"></div>
              </div>
              ${construirHtmlPanelDesglose("swal-grp-cat-desglose")}
            </div>`,
          showCancelButton: true,
          confirmButtonColor: COLOR_BTN_PRIMARIO,
          cancelButtonColor: COLOR_BTN_CANCELAR,
          confirmButtonText: esEdicion ? "Guardar cambios" : "Crear grupo",
          cancelButtonText: "Cancelar",
          reverseButtons: true,
          didClose: () => {
            if (controladorCatalogo) controladorCatalogo.cancelar();
            if (controladorDesgloseCat) controladorDesgloseCat.cancelar();
          },
          didOpen: () => {
            const $id = (id) => document.getElementById(id);
            const vistaForm = $id("swal-grp-vista-form");
            const vistaCatalogo = $id("swal-grp-vista-catalogo");
            const vistaDesglose = $id("swal-grp-vista-desglose");
            const accionesSwal = Swal.getActions();
            const inpNom = $id("swal-grp-nombre");
            const inpBusq = $id("swal-grp-buscar-cat");
            const lista = $id("swal-grp-lista-cats");
            const contador = $id("swal-grp-contador");
            const totalCatsEl = $id("swal-grp-total-cats");
            const totalStockEl = $id("swal-grp-total-stock");
            const btnVolverCatDesglose = $id("swal-grp-desglose-volver");
            const desgloseTituloEl = $id("swal-grp-desglose-titulo");
            const desgloseAccionEl = $id("swal-grp-desglose-accion");
            let origenDesglose = "catalogo";

            function obtenerCodigosEnLista() {
              const set = new Set();
              if (lista) lista.querySelectorAll(".js-chk-cat-grupo:checked").forEach((el) => set.add(el.value));
              return set;
            }

            function actualizarContador() {
              if (!lista) return;
              const marcadas = Array.from(lista.querySelectorAll(".js-chk-cat-grupo:checked"));
              const n = marcadas.length;
              if (contador) contador.textContent = pluralizar(n, "seleccionada", "seleccionadas");

              let sumaStock = 0;
              const unidades = new Set();
              marcadas.forEach((el) => {
                sumaStock += Number(el.dataset.stock) || 0;
                const u = String(el.dataset.unidad || "").trim();
                if (u && u !== "MIX") unidades.add(u);
              });
              const unidadTotal = unidades.size === 1 ? Array.from(unidades)[0] : "";
              if (totalCatsEl) totalCatsEl.textContent = pluralizar(n, "categoría", "categorías");
              if (totalStockEl) totalStockEl.textContent = formatearStockOCero(sumaStock, "", unidadTotal);
            }

            function actualizarStockFilaCategoriaEnGrupo(linCod, stockValor, unidadStr) {
              if (!lista) return;
              const chkCat = lista.querySelector(`.js-chk-cat-grupo[value="${CSS.escape(linCod)}"]`);
              if (!chkCat) return;
              chkCat.dataset.stock = String(stockValor);
              if (unidadStr) chkCat.dataset.unidad = unidadStr;
              const stockSpan = chkCat.closest(".modal-grupo-cat-item")?.querySelector(".modal-grupo-cat-stock");
              if (stockSpan) {
                stockSpan.textContent = formatearStockOCero(stockValor, "", unidadStr || chkCat.dataset.unidad || "");
              }
              actualizarContador();
            }

            function agregarCategoriaDesdeCatalogo(catObj) {
              if (!lista || !catObj || !catObj.codigo) return;
              const stockNum = Number(catObj.stock_actual) || 0;
              const ume = String(catObj.unidad_medida || "").trim();
              const existente = lista.querySelector(`.js-chk-cat-grupo[value="${CSS.escape(catObj.codigo)}"]`);
              if (existente) {
                existente.checked = true;
                existente.dataset.stock = String(stockNum);
                existente.dataset.unidad = ume;
              } else {
                const vacio = lista.querySelector(".modal-grupo-vacio");
                if (vacio) vacio.remove();
                lista.insertAdjacentHTML(
                  "afterbegin",
                  construirItemCategoriaGrupoHtml(
                    catObj.codigo,
                    catObj.nombre,
                    stockNum,
                    catObj.stock_formateado,
                    ume,
                    true,
                    '<span class="badge-cat-nueva">Catálogo</span>',
                  ),
                );
              }
              actualizarContador();
            }

            function volverDeDesgloseACatalogo() {
              if (controladorDesgloseCat) controladorDesgloseCat.cancelar();
              if (vistaDesglose) vistaDesglose.style.display = "none";
              if (origenDesglose === "form") {
                if (vistaForm) vistaForm.style.display = "flex";
                if (accionesSwal) accionesSwal.style.display = "";
              } else {
                if (vistaCatalogo) vistaCatalogo.style.display = "block";
                if (controladorCatalogo) {
                  controladorCatalogo.rerender();
                  controladorCatalogo.enfocarBuscador();
                }
              }
            }

            function abrirDesgloseCatGrupo(catObj, origen = "catalogo") {
              if (!catObj || !catObj.codigo || !vistaDesglose || !controladorDesgloseCat) return;
              origenDesglose = origen;
              if (vistaForm) vistaForm.style.display = "none";
              if (vistaCatalogo) vistaCatalogo.style.display = "none";
              if (accionesSwal) accionesSwal.style.display = "none";
              vistaDesglose.style.display = "block";

              if (btnVolverCatDesglose) {
                btnVolverCatDesglose.textContent = origen === "form" ? "← Volver al grupo" : "← Volver al catálogo";
              }
              if (desgloseTituloEl) {
                desgloseTituloEl.textContent = catObj.nombre
                  ? `Artículos de ${catObj.nombre} (${catObj.codigo})`
                  : `Artículos de la categoría ${catObj.codigo}`;
              }
              if (desgloseAccionEl) {
                desgloseAccionEl.innerHTML =
                  origen === "form"
                    ? ""
                    : obtenerCodigosEnLista().has(catObj.codigo)
                      ? '<span class="badge badge-activo badge-sm">✓ Agregada</span>'
                      : `<button type="button" id="swal-grp-desglose-agregar" class="btn btn-primario btn-elegir-art" data-codigo="${escapeHtml(catObj.codigo)}">Agregar al grupo</button>`;
              }
              controladorDesgloseCat.cargar(catObj.codigo, almCodigoActivo || "");
            }

            controladorDesgloseCat = crearControladorDesgloseCategoria("swal-grp-cat-desglose", {
              usarCache: false,
              soloConStockInicial: () => origenDesglose !== "form",
              permitirGestionEstado: () => origenDesglose === "form",
              permitirSinControlPersistido: true,
              obtenerSeleccionInicial: (linCod) => seleccionesPendientesGrupo.get(linCod) || null,
              alGuardarSeleccion: (seleccion, datosDesg) => {
                if (!Array.isArray(seleccion) || seleccion.length === 0) return;
                const linCod = String((datosDesg && datosDesg.lin_codigo) || seleccion[0].lin_codigo || "").trim();
                const mapaArts = new Map(
                  ((datosDesg && datosDesg.articulos) || []).map((a) => [String(a.codigo || ""), a]),
                );

                let nuevoStockCat = 0;
                const umesSel = new Set();
                const mapaBool = new Map();
                seleccion.forEach((it) => {
                  const esActivo = String(it.estado || "").toUpperCase() === "ACTIVO";
                  const codArt = String(it.art_codigo || "");
                  mapaBool.set(codArt, esActivo);
                  if (esActivo) {
                    const objA = mapaArts.get(codArt);
                    if (objA) {
                      nuevoStockCat += Number(objA.stock_actual) || 0;
                      if (objA.unidad_medida) umesSel.add(String(objA.unidad_medida));
                    }
                  }
                });

                const umeCat = resolverUnidadDesglose(umesSel, null, datosDesg && datosDesg.unidad_medida);
                seleccionesPendientesGrupo.set(linCod, mapaBool);
                actualizarStockFilaCategoriaEnGrupo(linCod, nuevoStockCat, umeCat);
                const btnCatSel = lista && lista.querySelector(`.js-grp-ver-arts-lista[data-codigo="${CSS.escape(linCod)}"]`);
                if (btnCatSel) btnCatSel.textContent = "Seleccionar artículos ✓";
                volverDeDesgloseACatalogo();
              },
            });

            controladorCatalogo = crearControladorCatalogoPaginado({
              prefijoId: "swal-grp",
              almCodigo: almCodigoActivo || "",
              etiquetaItem: "categorías",
              textoCargando: "Cargando categorías...",
              mostrarSufijoSoloStock: true,
              renderTabla: (items, listaEl) => {
                if (!items || items.length === 0) {
                  listaEl.innerHTML =
                    '<div class="catalogo-vacio">No se encontraron categorías disponibles en el catálogo.</div>';
                  return;
                }
                const seleccionadasSet = obtenerCodigosEnLista();
                const tarjetas = [];
                const filas = items
                  .map((cat) => {
                    const codEsc = escapeHtml(cat.codigo);
                    const nomEsc = escapeHtml(cat.nombre);
                    const cantArt = Number(cat.cant_articulos) || 0;
                    const cantConStock = Number(cat.cant_articulos_con_stock ?? cantArt) || 0;
                    const cantSinStock = Math.max(0, cantArt - cantConStock);
                    const lblArts = `Ver artículos (${cantConStock} stock | ${cantSinStock} sin stock)`;
                    const yaAgregada = seleccionadasSet.has(cat.codigo);
                    const celdaArticulos =
                      cantArt > 0
                        ? `<button type="button" class="btn btn-desglose js-grp-ver-desglose-cat" data-codigo="${codEsc}" title="Ver artículos (${cantConStock} con stock y ${cantSinStock} sin stock)">${lblArts}</button>`
                        : '<span class="badge badge-sin-datos" title="Sin artículos registrados">0 artículos</span>';
                    const stockCatTxt = formatearStockOCero(cat.stock_actual, cat.stock_formateado || "", cat.unidad_medida || "");
                    const accionHtml = yaAgregada
                      ? '<span class="badge badge-activo badge-sm">✓ Agregada</span>'
                      : `<button type="button" class="btn btn-primario btn-elegir-art js-elegir-cat-para-grupo" data-codigo="${codEsc}">Agregar</button>`;

                    const menuItems = [];
                    if (!yaAgregada) {
                      menuItems.push(`<button type="button" class="tarjeta-menu-item js-elegir-cat-para-grupo" data-codigo="${codEsc}" role="menuitem">Agregar al grupo</button>`);
                    }
                    if (cantArt > 0) {
                      if (menuItems.length > 0) menuItems.push('<div class="tarjeta-menu-divisor"></div>');
                      menuItems.push(`<button type="button" class="tarjeta-menu-item js-grp-ver-desglose-cat" data-codigo="${codEsc}" role="menuitem">${lblArts}</button>`);
                    }
                    const menuHtml = menuItems.length > 0 ? construirBotonMenuTresPuntosHtml(menuItems.join("")) : "";

                    tarjetas.push(
                      construirTarjetaExpandibleHtml({
                        titulo: cat.nombre || "",
                        badgeHtml: yaAgregada ? '<span class="badge badge-activo badge-sm">✓ Agregada</span>' : "",
                        subcodigo: cat.codigo || "",
                        menuHtml,
                        metricasHtml:
                          construirMetricaTarjetaHtml("Stock real", stockCatTxt, true) +
                          construirMetricaTarjetaHtml(
                            "Artículos",
                            cantArt > 0 ? `${cantConStock} stock | ${cantSinStock} sin stock` : "0 artículos",
                          ),
                        detalleHtml: `
                          <div class="tarjeta-detalle-item tarjeta-detalle-completo">
                            <span class="tarjeta-detalle-clave">Artículos</span>
                            <div class="tarjeta-detalle-articulos">${celdaArticulos}</div>
                          </div>
                          <div class="tarjeta-detalle-item tarjeta-detalle-completo">
                            ${yaAgregada ? '<span class="badge badge-activo">✓ Ya agregada al grupo</span>' : `<button type="button" class="btn btn-primario btn-elegir-art modal-tarjeta-btn-full js-elegir-cat-para-grupo" data-codigo="${codEsc}">Agregar al grupo</button>`}
                          </div>`,
                      }),
                    );

                    return `<tr class="fila-catalogo-modal"><td class="catalogo-celda-codigo">${codEsc}</td><td class="catalogo-celda-nombre">${nomEsc}</td><td class="catalogo-celda-articulos">${celdaArticulos}</td><td class="catalogo-celda-stock"><span class="articulo-stock-tag">${escapeHtml(stockCatTxt)}</span></td><td class="catalogo-celda-accion">${accionHtml}</td></tr>`;
                  })
                  .join("");

                listaEl.innerHTML = `
                  <table class="catalogo-tabla">
                    <thead><tr>
                      <th class="catalogo-th-codigo">Código</th>
                      <th>Categoría</th>
                      <th class="catalogo-th-articulos">Artículos</th>
                      <th class="catalogo-th-stock">Stock real</th>
                      <th class="catalogo-th-accion">Acción</th>
                    </tr></thead>
                    <tbody>${filas}</tbody>
                  </table>
                  <div class="modal-tarjetas-movil">${tarjetas.join("")}</div>`;
              },
              alClickLista: (ev, items) => {
                const btnVer = ev.target.closest && ev.target.closest(".js-grp-ver-desglose-cat");
                if (btnVer) {
                  const catObj = items.find((x) => x.codigo === btnVer.dataset.codigo);
                  if (catObj) abrirDesgloseCatGrupo(catObj);
                  return;
                }
                const btnEl = ev.target.closest && ev.target.closest(".js-elegir-cat-para-grupo");
                if (!btnEl) return;
                const catObj = items.find((x) => x.codigo === btnEl.dataset.codigo);
                if (catObj) {
                  agregarCategoriaDesdeCatalogo(catObj);
                  controladorCatalogo.rerender();
                }
              },
            });

            if (lista) {
              lista.addEventListener("change", actualizarContador);
              lista.addEventListener("click", (ev) => {
                const btnVer = ev.target.closest && ev.target.closest(".js-grp-ver-arts-lista");
                if (!btnVer || !btnVer.dataset.codigo) return;
                ev.preventDefault();
                ev.stopPropagation();
                abrirDesgloseCatGrupo({ codigo: btnVer.dataset.codigo, nombre: btnVer.dataset.nombre || "" }, "form");
              });
              actualizarContador();
            }

            if (inpBusq && lista) {
              inpBusq.addEventListener("input", () => {
                const q = inpBusq.value.trim().toLowerCase();
                lista.querySelectorAll(".modal-grupo-cat-item").forEach((el) => {
                  el.style.display = q === "" || (el.dataset.texto || "").includes(q) ? "" : "none";
                });
              });
            }

            const btnAbrirCat = $id("swal-grp-btn-catalogo");
            if (btnAbrirCat && vistaForm && vistaCatalogo) {
              btnAbrirCat.addEventListener("click", () => {
                vistaForm.style.display = "none";
                vistaCatalogo.style.display = "block";
                if (accionesSwal) accionesSwal.style.display = "none";
                controladorCatalogo.cargar(controladorCatalogo.obtenerItems().length === 0, true);
                controladorCatalogo.enfocarBuscador();
              });
            }

            const btnVolverForm = $id("swal-grp-volver-form");
            if (btnVolverForm && vistaForm && vistaCatalogo) {
              btnVolverForm.addEventListener("click", () => {
                controladorCatalogo.cancelar();
                controladorDesgloseCat.cancelar();
                if (vistaDesglose) vistaDesglose.style.display = "none";
                vistaCatalogo.style.display = "none";
                vistaForm.style.display = "flex";
                if (accionesSwal) accionesSwal.style.display = "";
              });
            }

            if (btnVolverCatDesglose) btnVolverCatDesglose.addEventListener("click", volverDeDesgloseACatalogo);

            if (desgloseAccionEl) {
              desgloseAccionEl.addEventListener("click", (ev) => {
                const btnAg = ev.target.closest && ev.target.closest("#swal-grp-desglose-agregar");
                if (!btnAg) return;
                const catObj = controladorCatalogo.obtenerItems().find((x) => x.codigo === btnAg.dataset.codigo);
                if (catObj) {
                  agregarCategoriaDesdeCatalogo(catObj);
                  desgloseAccionEl.innerHTML = '<span class="badge badge-activo badge-sm">✓ Agregada</span>';
                }
              });
            }

            const inpMinGrp = $id("swal-grp-minimo");
            if (inpMinGrp) vincularInputEnteroConComas(inpMinGrp);
            if (inpNom) inpNom.focus();
          },
          preConfirm: () => {
            const nombre = (document.getElementById("swal-grp-nombre")?.value || "").trim();
            const minimo = limpiarEnteroComas((document.getElementById("swal-grp-minimo")?.value || "").trim());
            const disponible = document.getElementById("swal-grp-disponible")?.value || "1";
            const seleccionadas = Array.from(
              document.querySelectorAll("#swal-grp-lista-cats .js-chk-cat-grupo:checked"),
            ).map((el) => el.value);

            if (!nombre) {
              Swal.showValidationMessage("Ingresa el nombre del grupo.");
              return false;
            }
            if (nombre.length > 50) {
              Swal.showValidationMessage("El nombre admite máximo 50 caracteres.");
              return false;
            }
            if (minimo === "" || !/^\d{1,9}$/.test(minimo)) {
              Swal.showValidationMessage("Ingresa un stock mínimo válido (entero positivo o cero).");
              return false;
            }

            return {
              nombre,
              minimo,
              disponible,
              categorias: seleccionadas,
              seleccionesPendientes: Array.from(seleccionesPendientesGrupo.entries()).flatMap(([linCod, mapaBool]) =>
                seleccionadas.includes(linCod)
                  ? Array.from(mapaBool.entries()).map(([artCod, act]) => ({
                      lin_codigo: linCod,
                      art_codigo: artCod,
                      estado: act ? "ACTIVO" : "EXCLUIDO",
                    }))
                  : [],
              ),
            };
          },
        }).then((res) => {
          if (!res.isConfirmed || !res.value) return;
          const datos = res.value;
          const catsNuevas = [...datos.categorias].map((c) => String(c).trim()).sort();
          const selsPend = Array.isArray(datos.seleccionesPendientes) ? datos.seleccionesPendientes : [];

          if (esEdicion) {
            const mismasCats =
              catsNuevas.length === catsIniciales.length && catsNuevas.every((cod, i) => cod === catsIniciales[i]);
            if (
              datos.nombre === nombreInit &&
              normalizarNum(datos.minimo) === normalizarNum(stockMinInit) &&
              Number(datos.disponible) === dispInit &&
              mismasCats &&
              selsPend.length === 0
            ) {
              swalInfoAuto("Sin cambios", "No se realizaron modificaciones en el grupo.", 2800);
              return;
            }
          }

          const catsConSelEditada = new Set(selsPend.map((it) => String(it.lin_codigo || ""))).size;
          const detalleSelArts =
            catsConSelEditada > 0
              ? `<br><small style="color:var(--color-texto-muted);">Incluye cambios en artículos de <strong>${catsConSelEditada}</strong> ${catsConSelEditada === 1 ? "categoría" : "categorías"}</small>`
              : "";
          const verbo = esEdicion ? "actualizar" : "crear";
          const htmlConfirm = `¿Estás seguro de ${verbo} el grupo <strong>${escapeHtml(datos.nombre)}</strong>?<br><small style="color:var(--color-texto-muted);">Stock mínimo: <strong>${escapeHtml(formatearEnteroComas(datos.minimo))}</strong> · ${pluralizar(datos.categorias.length, "categoría", "categorías")}</small>${detalleSelArts}`;

          swalConfirmar({
            title: esEdicion ? "¿Guardar cambios del grupo?" : "¿Crear nuevo grupo?",
            html: htmlConfirm,
            confirmButtonText: esEdicion ? "Sí, guardar cambios" : "Sí, crear grupo",
          }).then((confirmRes) => {
            if (!confirmRes.isConfirmed) return;
            swalCargando(esEdicion ? "Guardando grupo..." : "Creando grupo...");

            const fd = new FormData();
            fd.append("accion", esEdicion ? "editar_grupo" : "crear_grupo");
            fd.append("csrf_token", csrfTokenIndex);
            fd.append("almacen", almCodigoActivo);
            if (esEdicion) fd.append("id_grupo", String(idGrupoEditar));
            fd.append("nombre", datos.nombre);
            fd.append("stock_minimo", datos.minimo);
            fd.append("disponible", datos.disponible);
            datos.categorias.forEach((cod) => fd.append("categorias[]", cod));
            if (selsPend.length > 0) fd.append("selecciones_articulos", JSON.stringify(selsPend));

            fetchJson(appUrl("api/gestionar_grupos.php"), { method: "POST", body: fd }, "No se pudo guardar el grupo.")
              .then((resp) =>
                swalExitoAuto(
                  esEdicion ? "¡Grupo actualizado!" : "¡Grupo creado!",
                  resp.mensaje || "Operación completada.",
                ).then(() => window.location.reload()),
              )
              .catch((err) => swalError("Error", (err && err.message) || "No se pudo completar la operación."));
          });
        });
      })
      .catch((err) => swalError("Error", (err && err.message) || "No se pudo abrir el formulario de grupo."));
  }

  return abrirModalGrupo;
}

window.crearAbrirModalGrupoIndex = crearAbrirModalGrupoIndex;
