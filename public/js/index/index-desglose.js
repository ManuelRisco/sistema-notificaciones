// Modales de desglose de grupo, artículos nuevos pendientes y menú de grupos (index.php).

function iniciarModalesCategoriaIndex(ctx) {
  const {
    almCodigoActivo,
    csrfTokenIndex,
    actualizarIndicadoresPendientes,
    enviarPeticionEstadoArticulos,
    cargarTablaIndex,
    abrirModalGrupo,
  } = ctx;

  function cerrarMenusGrupo() {
    document.querySelectorAll(".grupo-dropdown-wrap.abierto").forEach((wrap) => {
      wrap.classList.remove("abierto");
      const btn = wrap.querySelector(".js-toggle-grupo-menu");
      if (btn) btn.setAttribute("aria-expanded", "false");
    });
  }

  function abrirModalDesgloseGrupo(idGrupo, grupoNombre, almacenParam) {
    if (typeof Swal === "undefined") return;

    Swal.fire({
      title: `Grupo: ${escapeHtml(grupoNombre || "#" + idGrupo)}`,
      html: '<div style="padding:24px;text-align:center;color:var(--color-texto-muted);">Cargando categorías y artículos del grupo...</div>',
      width: "min(1380px, 96vw)",
      customClass: { popup: "swal-catalogo-ancho" },
      showConfirmButton: false,
      showCloseButton: true,
      didOpen: () => {
        const url = appUrl(
          `api/almacenes/catalogo/desglose/grupo/${encodeURIComponent(idGrupo)}?alm=${encodeURIComponent(almacenParam || almCodigoActivo || "")}`,
        );
        fetchJson(url, {}, "No se pudo cargar el desglose del grupo.")
          .then((data) => {
            const almacenes = Array.isArray(data.almacenes) ? data.almacenes : [];
            const almNombres = data.almacenes_nombres || {};
            const controlActivo = Boolean(data.control_articulos_activo);
            const categoriasPreparadas = (Array.isArray(data.categorias) ? data.categorias : []).map((cat) => {
              const artsRaw = Array.isArray(cat.articulos) ? cat.articulos : [];
              return {
                lin_codigo: String(cat.lin_codigo || ""),
                lin_nombre: String(cat.lin_nombre || ""),
                unidad_medida: String(cat.unidad_medida || ""),
                articulos: controlActivo
                  ? artsRaw.filter((a) => String(a.estado_articulo || "").toUpperCase() === "ACTIVO")
                  : artsRaw,
              };
            });

            const cont = Swal.getHtmlContainer();
            if (!cont) return;
            if (categoriasPreparadas.length === 0) {
              cont.innerHTML =
                '<div class="desglose-modal"><div class="desglose-grupo-resumen"><span><strong>0</strong> categorías</span><span>·</span><span><strong>0</strong> artículos</span></div><div class="catalogo-vacio">Este grupo aún no tiene categorías asignadas.</div></div>';
              return;
            }

            const totalArts = categoriasPreparadas.reduce((acc, c) => acc + c.articulos.length, 0);
            const pillsCatsHtml =
              categoriasPreparadas.length > 1
                ? `<div class="desglose-grupo-tabs" role="tablist" aria-label="Filtrar por categoría del grupo">
                    <button type="button" class="desglose-grupo-tab activo" data-cat-filtro="">Todas <span class="desglose-grupo-tab-count">${totalArts}</span></button>
                    ${categoriasPreparadas
                      .map(
                        (c) =>
                          `<button type="button" class="desglose-grupo-tab" data-cat-filtro="${escapeHtml(c.lin_codigo)}" title="${escapeHtml(`${c.lin_codigo} - ${c.lin_nombre}`)}"><strong>${escapeHtml(c.lin_codigo)}</strong> ${escapeHtml(c.lin_nombre)} <span class="desglose-grupo-tab-count">${c.articulos.length}</span></button>`,
                      )
                      .join("")}
                  </div>`
                : "";

            const cantResumenArts = Number(data.total_articulos) || totalArts;
            cont.innerHTML = `
              <div class="desglose-modal">
                <div class="desglose-grupo-resumen">
                  <span><strong>${categoriasPreparadas.length}</strong> ${categoriasPreparadas.length === 1 ? "categoría" : "categorías"}</span><span>·</span>
                  <span id="swal-grp-resumen-arts"><strong>${cantResumenArts}</strong> ${cantResumenArts === 1 ? "artículo" : "artículos"}</span><span>·</span>
                  <span>Stock consolidado: <strong>${escapeHtml(data.stock_total_formateado || "0")}</strong></span><span>·</span>
                  <span id="swal-grp-resumen-costo">Prom. Costo: <strong>${escapeHtml(formatearCostoDolar(data.costo_dolar, data.costo_dolar_formateado || ""))}</strong></span>
                </div>
                ${pillsCatsHtml}
                <div class="catalogo-controles">
                  <input type="search" id="swal-grp-desglose-buscador" class="swal2-input catalogo-buscador" placeholder="Buscar artículo por código o nombre..." autocomplete="off">
                  <button type="button" id="swal-grp-desglose-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false" title="Mostrar únicamente artículos con stock físico mayor a cero">Solo con stock</button>
                </div>
                <div id="swal-grp-desglose-lista" class="catalogo-lista desglose-grupo-lista"></div>
              </div>`;

            const listaGrpEl = cont.querySelector("#swal-grp-desglose-lista");
            const buscadorGrpEl = cont.querySelector("#swal-grp-desglose-buscador");
            const resumenArtsEl = cont.querySelector("#swal-grp-resumen-arts");
            const resumenCostoEl = cont.querySelector("#swal-grp-resumen-costo");
            const thAlms = construirThAlmacenesDesglose(almacenes, almNombres);
            const totalColsGrp = 4 + almacenes.length * 2;
            let catFiltroActiva = "";

            const toggleStockGrp = vincularToggleSoloStock(
              cont.querySelector("#swal-grp-desglose-solo-stock"),
              renderTablaGrupoUnificada,
              true,
            );

            function actualizarContadoresGrupo(soloStock) {
              let totalBase = 0;
              let costoSumaBase = 0;
              let costoCntBase = 0;
              categoriasPreparadas.forEach((cat) => {
                const artsEval = soloStock
                  ? cat.articulos.filter((a) => (Number(a.stock_actual) || 0) > 0)
                  : cat.articulos;
                const cant = artsEval.length;
                totalBase += cant;
                artsEval.forEach((a) => {
                  costoSumaBase += Number(a.costo_dolar_suma) || 0;
                  costoCntBase += Number(a.costo_dolar_cnt) || 0;
                });
                const badgeCat = cont.querySelector(
                  `.desglose-grupo-tab[data-cat-filtro="${CSS.escape(cat.lin_codigo)}"] .desglose-grupo-tab-count`,
                );
                if (badgeCat) badgeCat.textContent = String(cant);
              });
              const badgeTodas = cont.querySelector('.desglose-grupo-tab[data-cat-filtro=""] .desglose-grupo-tab-count');
              if (badgeTodas) badgeTodas.textContent = String(totalBase);
              if (resumenArtsEl) {
                resumenArtsEl.innerHTML = `<strong>${totalBase}</strong> ${totalBase === 1 ? "artículo" : "artículos"}`;
              }
              if (resumenCostoEl) {
                const promResumen = costoCntBase > 0 ? costoSumaBase / costoCntBase : null;
                resumenCostoEl.innerHTML = `Prom. Costo: <strong>${escapeHtml(formatearCostoDolar(promResumen, "-"))}</strong>`;
              }
            }

            function renderTablaGrupoUnificada() {
              if (!listaGrpEl) return;
              const termino = buscadorGrpEl ? buscadorGrpEl.value.trim() : "";
              const soloStock = toggleStockGrp.obtener();
              actualizarContadoresGrupo(soloStock);
              const catsVisibles = catFiltroActiva
                ? categoriasPreparadas.filter((c) => c.lin_codigo === catFiltroActiva)
                : categoriasPreparadas;

              const acumGlobal = crearAcumuladorAlmacenesDesglose(almacenes);
              let totStockGlobal = 0;
              let totCostoSumaGlobal = 0;
              let totCostoCntGlobal = 0;
              let totArticulosVisibles = 0;
              const unidadesGlobal = new Set();
              const mostrarCabeceraCat = catsVisibles.length > 1 || categoriasPreparadas.length > 1;
              let tbodyHtml = "";
              let tarjetasGrpHtml = "";

              catsVisibles.forEach((cat) => {
                const artsFiltrados = filtrarArticulosDesglose(cat.articulos, termino, soloStock);
                if (artsFiltrados.length === 0 && (termino !== "" || soloStock)) return;

                const acumCat = crearAcumuladorAlmacenesDesglose(almacenes);
                let totStockCat = 0;
                let totCostoSumaCat = 0;
                let totCostoCntCat = 0;
                const unidadesCat = new Set();
                const tarjetasCat = [];

                const filasCatHtml =
                  artsFiltrados.length === 0
                    ? `<tr><td colspan="${totalColsGrp}" class="tabla-vacia">Sin artículos activos seleccionados en esta categoría.</td></tr>`
                    : artsFiltrados
                        .map((a) => {
                          const uArt = String(a.unidad_medida || "").trim();
                          if (uArt) {
                            unidadesCat.add(uArt);
                            unidadesGlobal.add(uArt);
                          }
                          const tdsAlm = construirCeldasAlmacenesDesglose(a, almacenes, {
                            acumuladores: [acumCat, acumGlobal],
                          });
                          const valTot = Number(a.stock_actual) || 0;
                          const cSuma = Number(a.costo_dolar_suma) || 0;
                          const cCnt = Number(a.costo_dolar_cnt) || 0;
                          totStockCat += valTot;
                          totCostoSumaCat += cSuma;
                          totCostoCntCat += cCnt;
                          totStockGlobal += valTot;
                          totCostoSumaGlobal += cSuma;
                          totCostoCntGlobal += cCnt;
                          totArticulosVisibles++;
                          tarjetasCat.push(construirTarjetaArticuloDesgloseHtml(a, almacenes, almNombres));
                          return `<tr class="fila-catalogo-modal"><td class="catalogo-celda-codigo">${escapeHtml(a.codigo)}</td><td class="catalogo-celda-nombre">${escapeHtml(a.nombre)}</td>${tdsAlm}${construirCeldasStockYCostoTotal(a)}</tr>`;
                        })
                        .join("");

                const uCat = resolverUnidadDesglose(unidadesCat, null, cat.unidad_medida);
                const promCat = totCostoCntCat > 0 ? totCostoSumaCat / totCostoCntCat : null;

                if (mostrarCabeceraCat) {
                  const cabInner = `<div class="desglose-grupo-cat-fila-inner"><span class="desglose-grupo-cat-id"><span class="desglose-grupo-cat-cod">${escapeHtml(cat.lin_codigo)}</span><strong>${escapeHtml(cat.lin_nombre)}</strong><span class="desglose-grupo-cat-cant">(${pluralizar(artsFiltrados.length, "art.", "arts.")})</span></span><span class="desglose-grupo-cat-meta">Stock: <strong>${escapeHtml(formatearStockOCero(totStockCat, "", uCat))}</strong><span>·</span>Prom. Costo: <strong>${escapeHtml(formatearCostoDolar(promCat))}</strong></span></div>`;
                  tbodyHtml += `<tr class="desglose-grupo-cat-fila"><td colspan="${totalColsGrp}">${cabInner}</td></tr>`;
                  tarjetasGrpHtml += `<div class="modal-tarjeta-cat-cabecera">${cabInner}</div>`;
                }
                tbodyHtml += filasCatHtml;
                tarjetasGrpHtml +=
                  artsFiltrados.length === 0
                    ? '<div class="catalogo-vacio">Sin artículos activos seleccionados en esta categoría.</div>'
                    : tarjetasCat.join("");

                if (catsVisibles.length > 1 && artsFiltrados.length > 0) {
                  const tituloSub = `Subtotal ${cat.lin_codigo} (${pluralizar(artsFiltrados.length, "artículo", "artículos")})`;
                  tbodyHtml += `<tr class="desglose-grupo-subtotal-fila"><td colspan="2">${escapeHtml(tituloSub)}</td>${construirTdsTotalesAlmacenesDesglose(almacenes, acumCat, uCat)}<td class="desglose-col-num">${escapeHtml(formatearStockOCero(totStockCat, "", uCat))}</td><td class="desglose-col-num">${escapeHtml(formatearCostoDolar(promCat))}</td></tr>`;
                  tarjetasGrpHtml += construirTarjetaTotalDesgloseHtml(
                    tituloSub,
                    almacenes,
                    almNombres,
                    acumCat,
                    totStockCat,
                    promCat,
                    uCat,
                    "modal-tarjeta-subtotal",
                  );
                }
              });

              if (tbodyHtml === "") {
                const msgVacio =
                  soloStock && termino === ""
                    ? "No hay artículos con stock físico mayor a cero en este grupo. Desactiva 'Solo con stock' para ver todos los artículos."
                    : "No se encontraron artículos que coincidan con el filtro aplicado.";
                listaGrpEl.innerHTML = `<div class="catalogo-vacio">${msgVacio}</div>`;
                return;
              }

              const uGlobal = resolverUnidadDesglose(unidadesGlobal, null, data.unidad_medida);
              const promGlobal = totCostoCntGlobal > 0 ? totCostoSumaGlobal / totCostoCntGlobal : null;
              const prefijoTotal = catsVisibles.length > 1 ? "TOTAL GRUPO" : "TOTAL";
              const tituloTotalGlobal = `${prefijoTotal} (${pluralizar(totArticulosVisibles, "artículo", "artículos")})`;

              listaGrpEl.innerHTML = `
                <table class="catalogo-tabla desglose-tabla">
                  <thead>
                    <tr>
                      <th class="catalogo-th-codigo">Código</th>
                      <th class="catalogo-th-nombre">Artículo</th>
                      ${thAlms}
                      <th class="desglose-col-num">Stock Total</th>
                      <th class="desglose-col-num">Prom. Costo</th>
                    </tr>
                  </thead>
                  <tbody>${tbodyHtml}</tbody>
                  <tfoot>
                    <tr class="desglose-footer-total">
                      <td colspan="2">${escapeHtml(tituloTotalGlobal)}</td>
                      ${construirTdsTotalesAlmacenesDesglose(almacenes, acumGlobal, uGlobal)}
                      <td class="desglose-col-num">${escapeHtml(formatearStockOCero(totStockGlobal, "", uGlobal))}</td>
                      <td class="desglose-col-num">${escapeHtml(formatearCostoDolar(promGlobal))}</td>
                    </tr>
                  </tfoot>
                </table>
                <div class="modal-tarjetas-movil">
                  ${tarjetasGrpHtml}
                  ${construirTarjetaTotalDesgloseHtml(tituloTotalGlobal, almacenes, almNombres, acumGlobal, totStockGlobal, promGlobal, uGlobal)}
                </div>`;
              listaGrpEl.scrollTop = 0;
            }

            renderTablaGrupoUnificada();

            cont.querySelectorAll(".desglose-grupo-tab").forEach((btn) => {
              btn.addEventListener("click", () => {
                catFiltroActiva = String(btn.dataset.catFiltro || "");
                cont.querySelectorAll(".desglose-grupo-tab").forEach((b) => b.classList.toggle("activo", b === btn));
                renderTablaGrupoUnificada();
              });
            });
            if (buscadorGrpEl) {
              buscadorGrpEl.addEventListener("input", renderTablaGrupoUnificada);
              buscadorGrpEl.addEventListener("search", renderTablaGrupoUnificada);
            }
          })
          .catch((err) => {
            const cont = Swal.getHtmlContainer();
            if (cont) {
              cont.innerHTML = `<div class="catalogo-error">${escapeHtml((err && err.message) || "Error al cargar el desglose.")}</div>`;
            }
          });
      },
    });
  }

  function abrirModalPendientesBase(opts) {
    if (typeof Swal === "undefined") return;
    Swal.fire({
      title: opts.titulo,
      html: `<div class="catalogo-cargando">${escapeHtml(opts.cargando)}</div>`,
      width: opts.width,
      customClass: { popup: "swal-catalogo-ancho" },
      showConfirmButton: Boolean(opts.confirmar),
      confirmButtonColor: COLOR_BTN_PRIMARIO,
      confirmButtonText: "Entendido",
      showCloseButton: true,
      didOpen: () => {
        const url = appUrl(
          `api/almacenes/pendientes?alm=${encodeURIComponent(almCodigoActivo)}${opts.queryExtra || ""}`,
        );
        fetchJson(url, {}, opts.errorFallback)
          .then((data) => {
            if (data.conteos) actualizarIndicadoresPendientes(data.conteos);
            const cont = Swal.getHtmlContainer();
            if (!cont) return;
            const arts = Array.isArray(data.articulos) ? data.articulos : [];
            if (arts.length === 0) {
              cont.innerHTML =
                '<div class="catalogo-vacio">No hay artículos nuevos pendientes de revisión en este momento.</div>';
              return;
            }
            opts.alCargar(cont, arts, data);
          })
          .catch((err) => {
            const cont = Swal.getHtmlContainer();
            if (cont) {
              cont.innerHTML = `<div class="catalogo-error">${escapeHtml((err && err.message) || opts.errorFallback)}</div>`;
            }
          });
      },
    });
  }

  function abrirModalPendientes() {
    abrirModalPendientesBase({
      titulo: "Artículos nuevos pendientes de revisión",
      cargando: "Buscando artículos nuevos detectados en categorías...",
      width: "min(1380px, 96vw)",
      confirmar: false,
      errorFallback: "No se pudieron consultar los artículos pendientes.",
      alCargar: (cont, arts, data) => {
        const almacenes = Array.isArray(data.almacenes) ? data.almacenes : [];
        const almNombres = data.almacenes_nombres || {};
        const thAlms = construirThAlmacenesDesglose(almacenes, almNombres);
        const seleccionPend = new Map(arts.map((a) => [`${a.lin_codigo}|${a.art_codigo}`, false]));

        function renderizarTablaPendientes() {
          let cantMarcados = 0;
          seleccionPend.forEach((v) => {
            if (v) cantMarcados++;
          });
          const cantRestantes = arts.length - cantMarcados;
          const sinSeleccion = cantMarcados === 0;
          const todosMarcados = arts.length > 0 && cantMarcados === arts.length;
          const tarjetasPend = [];

          const filasHtml = arts
            .map((a) => {
              const marcado = Boolean(seleccionPend.get(`${a.lin_codigo}|${a.art_codigo}`));
              const grupoTxt = a.grupo_nombre
                ? `<span class="badge-grupo-nombre">${escapeHtml(a.grupo_nombre)}</span>`
                : '<span class="badge badge-sin-datos">-</span>';
              const catTxt = a.lin_nombre ? `${a.lin_nombre} (${a.lin_codigo})` : a.lin_codigo;
              const chkHtml = `<input type="checkbox" class="chk-art-contar js-chk-pend-art" data-lin="${escapeHtml(a.lin_codigo || "")}" data-art="${escapeHtml(a.art_codigo || "")}" ${marcado ? "checked" : ""}>`;
              tarjetasPend.push(
                construirTarjetaArticuloDesgloseHtml(a, almacenes, almNombres, {
                  claseExtra: marcado ? " modal-tarjeta-pendiente" : " modal-tarjeta-pendiente tarjeta-inactiva",
                  checkHtml: `<label class="modal-tarjeta-check">${chkHtml}</label>`,
                  badgeHtml: a.grupo_nombre ? `<span class="badge-grupo-nombre">${escapeHtml(a.grupo_nombre)}</span>` : "",
                  extrasDetalleHtml: `
                    <div class="tarjeta-detalle-item"><span class="tarjeta-detalle-clave">Categoría</span><span class="tarjeta-detalle-valor">${escapeHtml(catTxt)}</span></div>
                    <div class="tarjeta-detalle-item"><span class="tarjeta-detalle-clave">Detectado</span><span class="tarjeta-detalle-valor">${escapeHtml(a.fecha_deteccion || "-")}</span></div>`,
                }),
              );
              return `
                <tr class="fila-catalogo-modal fila-art-pendiente${marcado ? "" : " fila-art-no-contado"}">
                  <td class="desglose-col-check">${chkHtml}</td>
                  <td class="desglose-col-grupo">${grupoTxt}</td>
                  <td class="desglose-col-categoria">${escapeHtml(catTxt)}</td>
                  <td class="catalogo-celda-codigo">${escapeHtml(a.art_codigo)}</td>
                  <td class="catalogo-celda-nombre">${escapeHtml(a.art_nombre)}</td>
                  ${construirCeldasAlmacenesDesglose(a, almacenes)}
                  ${construirCeldasStockYCostoTotal(a)}
                  <td class="desglose-col-fecha">${escapeHtml(a.fecha_deteccion || "-")}</td>
                </tr>`;
            })
            .join("");

          cont.innerHTML = `
            <div class="desglose-modal">
              <div class="desglose-seleccion-barra">
                <div class="desglose-seleccion-info">
                  <span><strong>${cantMarcados}</strong> de ${arts.length} ${cantMarcados === 1 ? "marcado" : "marcados"}</span><span>·</span>
                  <span>Los sin marcar (${cantRestantes}) seguirán pendientes</span>
                </div>
                <div class="desglose-seleccion-acciones">
                  <button type="button" class="btn-art-estado btn-art-excluir js-pend-excluir-marcados" ${sinSeleccion ? "disabled" : ""}>Excluir marcados (${cantMarcados})</button>
                  <button type="button" class="btn-art-estado btn-art-aprobar-todos js-pend-aprobar-marcados" ${sinSeleccion ? "disabled" : ""}>Aprobar marcados (${cantMarcados})</button>
                </div>
              </div>
              <div class="catalogo-lista">
                <table class="catalogo-tabla desglose-tabla">
                  <thead>
                    <tr>
                      <th class="desglose-col-check" title="Marcar o desmarcar todos"><input type="checkbox" class="chk-art-contar js-chk-pend-todos" ${todosMarcados ? "checked" : ""}></th>
                      <th class="desglose-col-grupo">Grupo</th>
                      <th class="desglose-col-categoria">Categoría</th>
                      <th class="catalogo-th-codigo">Código</th>
                      <th class="catalogo-th-nombre">Artículo</th>
                      ${thAlms}
                      <th class="desglose-col-num">Stock Total</th>
                      <th class="desglose-col-num">Prom. Costo</th>
                      <th class="desglose-col-fecha">Detectado</th>
                    </tr>
                  </thead>
                  <tbody>${filasHtml}</tbody>
                </table>
                <div class="modal-tarjetas-movil">
                  <label class="modal-tarjetas-sel-todos">
                    <input type="checkbox" class="chk-art-contar js-chk-pend-todos" ${todosMarcados ? "checked" : ""}>
                    <span>Marcar todos (${arts.length})</span>
                  </label>
                  ${tarjetasPend.join("")}
                </div>
              </div>
            </div>`;
        }

        function aplicarEstadoPendientesMarcados(nuevoEstado) {
          const seleccionados = arts
            .filter((a) => Boolean(seleccionPend.get(`${a.lin_codigo}|${a.art_codigo}`)))
            .map((a) => ({ lin_codigo: String(a.lin_codigo || ""), art_codigo: String(a.art_codigo || "") }));
          if (seleccionados.length === 0) return;

          const esAprobar = nuevoEstado === "ACTIVO";
          const cant = seleccionados.length;
          const restantes = arts.length - cant;
          const textoRestantes =
            restantes > 0 ? ` Los otros ${restantes} sin marcar seguirán pendientes de revisión.` : "";

          swalConfirmar({
            title: `${esAprobar ? "¿Aprobar" : "¿Excluir"} ${pluralizar(cant, "artículo", "artículos")}?`,
            text:
              (esAprobar
                ? "Se incluirán en el cálculo de stock (ACTIVO)."
                : "Quedarán excluidos del cálculo de stock (EXCLUIDO).") + textoRestantes,
            confirmButtonColor: esAprobar ? "#16a34a" : "#dc2626",
            confirmButtonText: esAprobar ? "Sí, aprobar marcados" : "Sí, excluir marcados",
          }).then(async (res) => {
            if (!res.isConfirmed) {
              abrirModalPendientes();
              return;
            }
            swalCargando(esAprobar ? "Aprobando artículos..." : "Excluyendo artículos...");
            try {
              const resp = await enviarPeticionEstadoArticulos({
                almacen: almCodigoActivo,
                estado: nuevoEstado,
                articulos: seleccionados,
              });
              if (resp.conteos) actualizarIndicadoresPendientes(resp.conteos);
              cargarTablaIndex();

              if (resp.conteos && Number(resp.conteos.total) === 0) {
                swalExitoAuto("¡Todo revisado!", resp.mensaje || "No quedan artículos pendientes de revisión.", 2200);
              } else {
                swalExitoAuto(
                  esAprobar ? "Artículos aprobados" : "Artículos excluidos",
                  resp.mensaje || "Estado actualizado correctamente.",
                  1500,
                ).then(abrirModalPendientes);
              }
            } catch (err) {
              swalError(
                "Error al actualizar",
                (err && err.message) || "No se pudo actualizar el estado de los artículos.",
              ).then(abrirModalPendientes);
            }
          });
        }

        renderizarTablaPendientes();

        cont.addEventListener("change", (ev) => {
          const chk = ev.target.closest && ev.target.closest(".js-chk-pend-art");
          if (chk) {
            seleccionPend.set(`${chk.dataset.lin || ""}|${chk.dataset.art || ""}`, Boolean(chk.checked));
            renderizarTablaPendientes();
            return;
          }
          const chkTodos = ev.target.closest && ev.target.closest(".js-chk-pend-todos");
          if (chkTodos) {
            const marcar = Boolean(chkTodos.checked);
            seleccionPend.forEach((_v, k) => seleccionPend.set(k, marcar));
            renderizarTablaPendientes();
          }
        });

        cont.addEventListener("click", (ev) => {
          const btnAprobar = ev.target.closest && ev.target.closest(".js-pend-aprobar-marcados");
          if (btnAprobar) {
            ev.preventDefault();
            aplicarEstadoPendientesMarcados("ACTIVO");
            return;
          }
          const btnExcluir = ev.target.closest && ev.target.closest(".js-pend-excluir-marcados");
          if (btnExcluir) {
            ev.preventDefault();
            aplicarEstadoPendientesMarcados("EXCLUIDO");
          }
        });
      },
    });
  }

  function abrirModalInfoPendientes() {
    abrirModalPendientesBase({
      titulo: "Artículos nuevos por revisar",
      cargando: "Consultando ubicación de artículos nuevos...",
      width: "min(1080px, 96vw)",
      confirmar: true,
      queryExtra: "&detectar=0",
      errorFallback: "No se pudo consultar el detalle de artículos nuevos.",
      alCargar: (cont, arts) => {
        const gruposMapa = new Map();
        arts.forEach((a) => {
          const grpNom = String(a.grupo_nombre || "").trim();
          const linCod = String(a.lin_codigo || "").trim();
          const clave = `${grpNom || "__SIN_GRUPO__"}|${linCod}`;
          if (!gruposMapa.has(clave)) {
            gruposMapa.set(clave, {
              grupo_nombre: grpNom,
              lin_codigo: linCod,
              lin_nombre: String(a.lin_nombre || "").trim(),
              articulos: [],
            });
          }
          gruposMapa.get(clave).articulos.push(a);
        });

        const ubicaciones = Array.from(gruposMapa.values());
        const totalGrupos = new Set(ubicaciones.map((u) => u.grupo_nombre).filter(Boolean)).size;
        const totalCats = new Set(ubicaciones.map((u) => u.lin_codigo)).size;

        const tarjetasInfo = [];
        const tbodyHtml = ubicaciones
          .map((ub) => {
            const badgeGrupo = ub.grupo_nombre
              ? `<span class="badge-grupo-nombre">${escapeHtml(ub.grupo_nombre)}</span>`
              : '<span class="badge badge-sin-datos">Sin grupo</span>';
            const cabInner = `<div class="desglose-grupo-cat-fila-inner"><span class="desglose-grupo-cat-id">${badgeGrupo}<span class="desglose-grupo-cat-cod">${escapeHtml(ub.lin_codigo)}</span><strong>${escapeHtml(ub.lin_nombre || ub.lin_codigo)}</strong></span><span class="desglose-grupo-cat-meta"><strong>${ub.articulos.length}</strong> ${ub.articulos.length === 1 ? "artículo nuevo" : "artículos nuevos"}</span></div>`;
            tarjetasInfo.push(`<div class="modal-tarjeta-cat-cabecera">${cabInner}</div>`);
            const cabecera = `<tr class="desglose-grupo-cat-fila"><td colspan="5">${cabInner}</td></tr>`;
            const filas = ub.articulos
              .map((a) => {
                tarjetasInfo.push(
                  construirTarjetaArticuloDesgloseHtml(a, [], {}, {
                    extrasDetalleHtml: `<div class="tarjeta-detalle-item tarjeta-detalle-completo"><span class="tarjeta-detalle-clave">Detectado</span><span class="tarjeta-detalle-valor">${escapeHtml(a.fecha_deteccion || "-")}</span></div>`,
                  }),
                );
                return `<tr class="fila-catalogo-modal"><td class="catalogo-celda-codigo">${escapeHtml(a.art_codigo)}</td><td class="catalogo-celda-nombre">${escapeHtml(a.art_nombre)}</td>${construirCeldasStockYCostoTotal(a)}<td class="desglose-col-fecha">${escapeHtml(a.fecha_deteccion || "-")}</td></tr>`;
              })
              .join("");
            return cabecera + filas;
          })
          .join("");

        cont.innerHTML = `
          <div class="desglose-modal">
            <div class="desglose-grupo-resumen">
              <span><strong>${arts.length}</strong> ${arts.length === 1 ? "artículo por revisar" : "artículos por revisar"}</span><span>·</span>
              <span><strong>${totalCats}</strong> ${totalCats === 1 ? "categoría" : "categorías"}</span>
              ${totalGrupos > 0 ? `<span>·</span><span><strong>${totalGrupos}</strong> ${totalGrupos === 1 ? "grupo" : "grupos"}</span>` : ""}
            </div>
            <div class="catalogo-lista">
              <table class="catalogo-tabla desglose-tabla info-pendientes-tabla">
                <colgroup><col style="width:130px"><col><col style="width:130px"><col style="width:130px"><col style="width:160px"></colgroup>
                <thead>
                  <tr>
                    <th class="catalogo-th-codigo">Código</th>
                    <th class="catalogo-th-nombre">Artículo</th>
                    <th class="desglose-col-num">Stock Total</th>
                    <th class="desglose-col-num">Prom. Costo</th>
                    <th class="desglose-col-fecha">Detectado</th>
                  </tr>
                </thead>
                <tbody>${tbodyHtml}</tbody>
              </table>
              <div class="modal-tarjetas-movil">${tarjetasInfo.join("")}</div>
            </div>
          </div>`;
      },
    });
  }

  const resumenPendientesEl = document.getElementById("resumen-grupo-pendientes");
  if (resumenPendientesEl) resumenPendientesEl.addEventListener("click", abrirModalInfoPendientes);

  const btnCrearGrupoHeader = document.getElementById("btn-crear-grupo");
  if (btnCrearGrupoHeader) btnCrearGrupoHeader.addEventListener("click", () => abrirModalGrupo(null, ""));

  document.addEventListener("click", (e) => {
    const target = e.target;
    if (!target.closest) return;

    if (target.closest(".js-revisar-pendientes-fila")) {
      abrirModalPendientes();
      return;
    }

    const btnEditGrp = target.closest(".js-editar-grupo");
    if (btnEditGrp) {
      const idG = Number(btnEditGrp.dataset.idGrupo || 0);
      if (idG > 0) abrirModalGrupo(idG, "");
      return;
    }

    const btnDesgGrp = target.closest(".js-ver-desglose-grupo");
    if (btnDesgGrp) {
      const idG = btnDesgGrp.dataset.grupo || "";
      if (idG) abrirModalDesgloseGrupo(idG, btnDesgGrp.dataset.nombre || "", btnDesgGrp.dataset.almacen || almCodigoActivo || "");
      return;
    }

    const btnToggle = target.closest(".js-toggle-grupo-menu");
    if (btnToggle) {
      e.stopPropagation();
      const wrap = btnToggle.closest(".grupo-dropdown-wrap");
      if (!wrap) return;
      const estabaAbierto = wrap.classList.contains("abierto");
      cerrarMenusGrupo();
      if (!estabaAbierto) {
        wrap.classList.add("abierto");
        btnToggle.setAttribute("aria-expanded", "true");
      }
      return;
    }

    const btnCrearDesdeFila = target.closest(".js-crear-grupo-modal");
    if (btnCrearDesdeFila) {
      e.stopPropagation();
      cerrarMenusGrupo();
      abrirModalGrupo(null, btnCrearDesdeFila.dataset.lin || "");
      return;
    }

    const btnAsignar = target.closest(".js-asignar-grupo");
    if (btnAsignar) {
      e.stopPropagation();
      cerrarMenusGrupo();
      const { lin: linCodigo = "", linNombre = "", idGrupo: idGrupoNuevo = "", grupoNombre: grupoNombreNuevo = "" } = btnAsignar.dataset;
      if (!linCodigo || !idGrupoNuevo) return;

      const textoCat = linNombre
        ? `<strong>${escapeHtml(linCodigo)}</strong> - ${escapeHtml(linNombre)}`
        : `<strong>${escapeHtml(linCodigo)}</strong>`;

      swalConfirmar({
        title: "¿Asignar categoría al grupo?",
        html: `¿Estás seguro de mover la categoría ${textoCat} al grupo <strong>${escapeHtml(grupoNombreNuevo)}</strong>?<br><small style="color:#64748b;">Su stock pasará a sumarse dentro de ese grupo y se evaluará con el stock mínimo del grupo.</small>`,
        confirmButtonText: "Sí, asignar",
      }).then((result) => {
        if (!result.isConfirmed) return;
        swalCargando("Asignando al grupo...");
        fetchJsonRest(
          appUrl("api/almacenes/grupos/asignacion"),
          "PATCH",
          {
            almacen: almCodigoActivo,
            lin_codigo: linCodigo,
            id_grupo: idGrupoNuevo,
          },
          csrfTokenIndex,
          "No se pudo asignar la categoría.",
        )
          .then((data) =>
            swalExitoAuto("¡Categoría asignada!", data.mensaje || "Cambio guardado.").then(() => window.location.reload()),
          )
          .catch((err) => swalError("Error", (err && err.message) || "No se pudo completar la operación."));
      });
      return;
    }

    if (!target.closest(".grupo-dropdown-wrap")) cerrarMenusGrupo();
  });

  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") cerrarMenusGrupo();
  });
}

window.iniciarModalesCategoriaIndex = iniciarModalesCategoriaIndex;
