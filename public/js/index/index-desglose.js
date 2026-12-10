// Modales de desglose de grupo, artículos nuevos pendientes y menú de grupos (index.php).

function iniciarModalesCategoriaIndex(ctx) {
  const {
    almCodigoActivo,
    csrfTokenIndex,
    actualizarIndicadoresPendientes,
    confirmarYGuardarSeleccionArticulos,
    abrirModalGrupo,
  } = ctx;

    function cerrarMenusGrupo() {
      document
        .querySelectorAll(".grupo-dropdown-wrap.abierto")
        .forEach((wrap) => {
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
            `api/consultar_articulo.php?desglose=1&grupo=${encodeURIComponent(idGrupo)}&alm=${encodeURIComponent(almacenParam || almCodigoActivo || "")}`,
          );
          fetchJson(url, {}, "No se pudo cargar el desglose del grupo.")
            .then((data) => {
              const almacenes = Array.isArray(data.almacenes)
                ? data.almacenes
                : [];
              const almNombres = data.almacenes_nombres || {};
              const categorias = Array.isArray(data.categorias)
                ? data.categorias
                : [];
              const controlActivo = Boolean(data.control_articulos_activo);

              const txtCostoGrupo = formatearCostoDolar(
                data.costo_dolar,
                data.costo_dolar_formateado || "",
              );

              const categoriasPreparadas = categorias.map((cat) => {
                const artsRaw = Array.isArray(cat.articulos)
                  ? cat.articulos
                  : [];
                const arts = controlActivo
                  ? artsRaw.filter(
                      (a) =>
                        String(a.estado_articulo || "").toUpperCase() ===
                        "ACTIVO",
                    )
                  : artsRaw;
                return {
                  lin_codigo: String(cat.lin_codigo || ""),
                  lin_nombre: String(cat.lin_nombre || ""),
                  unidad_medida: String(cat.unidad_medida || ""),
                  articulos: arts,
                };
              });

              const totalArticulosGrupo = categoriasPreparadas.reduce(
                (acc, c) => acc + c.articulos.length,
                0,
              );

              const cont = Swal.getHtmlContainer();
              if (!cont) return;

              if (categoriasPreparadas.length === 0) {
                cont.innerHTML = `
                  <div class="desglose-modal">
                    <div class="desglose-grupo-resumen">
                      <span><strong>0</strong> categorías</span>
                      <span>·</span>
                      <span><strong>0</strong> artículos</span>
                    </div>
                    <div class="catalogo-vacio">Este grupo aún no tiene categorías asignadas.</div>
                  </div>
                `;
                return;
              }

              const pillsCatsHtml =
                categoriasPreparadas.length > 1
                  ? `
                    <div class="desglose-grupo-tabs" role="tablist" aria-label="Filtrar por categoría del grupo">
                      <button type="button" class="desglose-grupo-tab activo" data-cat-filtro="">
                        Todas <span class="desglose-grupo-tab-count">${totalArticulosGrupo}</span>
                      </button>
                      ${categoriasPreparadas
                        .map(
                          (c) => `
                          <button type="button" class="desglose-grupo-tab" data-cat-filtro="${escapeHtml(c.lin_codigo)}" title="${escapeHtml(c.lin_codigo + " - " + c.lin_nombre)}">
                            <strong>${escapeHtml(c.lin_codigo)}</strong> ${escapeHtml(c.lin_nombre)}
                            <span class="desglose-grupo-tab-count">${c.articulos.length}</span>
                          </button>
                        `,
                        )
                        .join("")}
                    </div>
                  `
                  : "";

              cont.innerHTML = `
                <div class="desglose-modal">
                  <div class="desglose-grupo-resumen">
                    <span><strong>${categoriasPreparadas.length}</strong> ${categoriasPreparadas.length === 1 ? "categoría" : "categorías"}</span>
                    <span>·</span>
                    <span><strong>${Number(data.total_articulos) || totalArticulosGrupo}</strong> ${(Number(data.total_articulos) || totalArticulosGrupo) === 1 ? "artículo" : "artículos"}</span>
                    <span>·</span>
                    <span>Stock consolidado: <strong>${escapeHtml(data.stock_total_formateado || "0")}</strong></span>
                    <span>·</span>
                    <span>Prom. Costo: <strong>${escapeHtml(txtCostoGrupo)}</strong></span>
                  </div>
                  ${pillsCatsHtml}
                  <div class="catalogo-controles">
                    <input type="search" id="swal-grp-desglose-buscador" class="swal2-input catalogo-buscador" placeholder="Buscar artículo por código o nombre..." autocomplete="off">
                    <button type="button" id="swal-grp-desglose-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false" title="Mostrar únicamente artículos con stock físico mayor a cero">
                      Solo con stock
                    </button>
                  </div>
                  <div id="swal-grp-desglose-lista" class="catalogo-lista desglose-grupo-lista"></div>
                </div>
              `;

              const listaGrpEl = cont.querySelector("#swal-grp-desglose-lista");
              const buscadorGrpEl = cont.querySelector(
                "#swal-grp-desglose-buscador",
              );
              const btnSoloStockGrpEl = cont.querySelector(
                "#swal-grp-desglose-solo-stock",
              );
              let catFiltroActiva = "";
              let soloStockGrp = false;

              const thAlms = construirThAlmacenesDesglose(
                almacenes,
                almNombres,
              );
              const totalColsGrp = 4 + almacenes.length * 2;

              function renderTablaGrupoUnificada() {
                if (!listaGrpEl) return;
                const termino = buscadorGrpEl
                  ? String(buscadorGrpEl.value || "")
                      .trim()
                      .toLowerCase()
                  : "";

                const catsVisibles = catFiltroActiva
                  ? categoriasPreparadas.filter(
                      (c) => c.lin_codigo === catFiltroActiva,
                    )
                  : categoriasPreparadas;

                const acumGlobal = crearAcumuladorAlmacenesDesglose(almacenes);
                let totStockGlobal = 0;
                let totCostoSumaGlobal = 0;
                let totCostoCntGlobal = 0;
                let totArticulosVisibles = 0;
                const unidadesGlobal = new Set();

                let tbodyHtml = "";
                const mostrarCabeceraCat =
                  catsVisibles.length > 1 ||
                  categoriasPreparadas.length > 1;

                catsVisibles.forEach((cat) => {
                  const artsFiltrados = cat.articulos.filter((a) => {
                    if (soloStockGrp && (Number(a.stock_actual) || 0) <= 0) {
                      return false;
                    }
                    if (termino !== "") {
                      const cod = String(a.codigo || "").toLowerCase();
                      const nom = String(a.nombre || "").toLowerCase();
                      return cod.includes(termino) || nom.includes(termino);
                    }
                    return true;
                  });

                  if (
                    artsFiltrados.length === 0 &&
                    (termino !== "" || soloStockGrp)
                  ) {
                    return;
                  }

                  const acumCat = crearAcumuladorAlmacenesDesglose(almacenes);
                  let totStockCat = 0;
                  let totCostoSumaCat = 0;
                  let totCostoCntCat = 0;
                  const unidadesCat = new Set();

                  let filasCatHtml = "";
                  if (artsFiltrados.length === 0) {
                    filasCatHtml = `<tr><td colspan="${totalColsGrp}" class="tabla-vacia">Sin artículos activos seleccionados en esta categoría.</td></tr>`;
                  } else {
                    filasCatHtml = artsFiltrados
                      .map((a) => {
                        const uArt = String(a.unidad_medida || "").trim();
                        if (uArt) {
                          unidadesCat.add(uArt);
                          unidadesGlobal.add(uArt);
                        }

                        const tdsAlm = construirCeldasAlmacenesDesglose(
                          a,
                          almacenes,
                          { acumulador: acumCat },
                        );
                        // Acumular también en el total global
                        almacenes.forEach((codAlm) => {
                          const infoAlm =
                            a.stock_por_almacen && a.stock_por_almacen[codAlm];
                          acumGlobal.stockPorAlm[codAlm] += infoAlm
                            ? Number(infoAlm.valor) || 0
                            : 0;
                          acumGlobal.costoSumaPorAlm[codAlm] += infoAlm
                            ? Number(infoAlm.costo_dolar_suma) || 0
                            : 0;
                          acumGlobal.costoCntPorAlm[codAlm] += infoAlm
                            ? Number(infoAlm.costo_dolar_cnt) || 0
                            : 0;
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

                        const txtTot = formatearStockOCero(
                          valTot,
                          a.stock_formateado || "",
                          uArt,
                        );
                        const clsCeroTot =
                          Math.abs(valTot) < 0.000001
                            ? " desglose-valor-cero"
                            : "";
                        const txtCostoArt = formatearCostoDolar(
                          a.costo_dolar,
                          a.costo_dolar_formateado || "",
                        );
                        const clsCeroCostoArt =
                          txtCostoArt === "-" ? " desglose-valor-cero" : "";

                        return `
                          <tr class="fila-catalogo-modal">
                            <td class="catalogo-celda-codigo">${escapeHtml(a.codigo)}</td>
                            <td class="catalogo-celda-nombre">${escapeHtml(a.nombre)}</td>
                            ${tdsAlm}
                            <td class="desglose-col-num desglose-col-total${clsCeroTot}">${escapeHtml(txtTot)}</td>
                            <td class="desglose-col-num${clsCeroCostoArt}">${escapeHtml(txtCostoArt)}</td>
                          </tr>
                        `;
                      })
                      .join("");
                  }

                  const uCat =
                    unidadesCat.size === 1
                      ? Array.from(unidadesCat)[0]
                      : cat.unidad_medida && cat.unidad_medida !== "MIX"
                        ? cat.unidad_medida
                        : "";
                  const promCat =
                    totCostoCntCat > 0
                      ? totCostoSumaCat / totCostoCntCat
                      : null;

                  if (mostrarCabeceraCat) {
                    tbodyHtml += `
                      <tr class="desglose-grupo-cat-fila">
                        <td colspan="${totalColsGrp}">
                          <div class="desglose-grupo-cat-fila-inner">
                            <span class="desglose-grupo-cat-id">
                              <span class="desglose-grupo-cat-cod">${escapeHtml(cat.lin_codigo)}</span>
                              <strong>${escapeHtml(cat.lin_nombre)}</strong>
                              <span class="desglose-grupo-cat-cant">(${artsFiltrados.length} ${artsFiltrados.length === 1 ? "art." : "arts."})</span>
                            </span>
                            <span class="desglose-grupo-cat-meta">
                              Stock: <strong>${escapeHtml(formatearStockOCero(totStockCat, "", uCat))}</strong>
                              <span>·</span>
                              Prom. Costo: <strong>${escapeHtml(formatearCostoDolar(promCat))}</strong>
                            </span>
                          </div>
                        </td>
                      </tr>
                    `;
                  }

                  tbodyHtml += filasCatHtml;

                  if (catsVisibles.length > 1 && artsFiltrados.length > 0) {
                    const tdsSubAlm = construirTdsTotalesAlmacenesDesglose(
                      almacenes,
                      acumCat,
                      uCat,
                    );
                    tbodyHtml += `
                      <tr class="desglose-grupo-subtotal-fila">
                        <td colspan="2">Subtotal ${escapeHtml(cat.lin_codigo)} (${artsFiltrados.length} ${artsFiltrados.length === 1 ? "artículo" : "artículos"})</td>
                        ${tdsSubAlm}
                        <td class="desglose-col-num">${escapeHtml(formatearStockOCero(totStockCat, "", uCat))}</td>
                        <td class="desglose-col-num">${escapeHtml(formatearCostoDolar(promCat))}</td>
                      </tr>
                    `;
                  }
                });

                if (tbodyHtml === "") {
                  listaGrpEl.innerHTML =
                    '<div class="catalogo-vacio">No se encontraron artículos que coincidan con el filtro aplicado.</div>';
                  return;
                }

                const uGlobal =
                  unidadesGlobal.size === 1
                    ? Array.from(unidadesGlobal)[0]
                    : data.unidad_medida && data.unidad_medida !== "MIX"
                      ? data.unidad_medida
                      : "";
                const tdsFootGlobal = construirTdsTotalesAlmacenesDesglose(
                  almacenes,
                  acumGlobal,
                  uGlobal,
                );
                const promGlobal =
                  totCostoCntGlobal > 0
                    ? totCostoSumaGlobal / totCostoCntGlobal
                    : null;
                const etiqGlobal =
                  totArticulosVisibles === 1
                    ? "1 artículo"
                    : `${totArticulosVisibles} artículos`;
                const prefijoTotal =
                  catsVisibles.length > 1 ? "TOTAL GRUPO" : "TOTAL";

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
                        <td colspan="2">${prefijoTotal} (${escapeHtml(etiqGlobal)})</td>
                        ${tdsFootGlobal}
                        <td class="desglose-col-num">${escapeHtml(formatearStockOCero(totStockGlobal, "", uGlobal))}</td>
                        <td class="desglose-col-num">${escapeHtml(formatearCostoDolar(promGlobal))}</td>
                      </tr>
                    </tfoot>
                  </table>
                `;
                listaGrpEl.scrollTop = 0;
              }

              renderTablaGrupoUnificada();

              cont.querySelectorAll(".desglose-grupo-tab").forEach((btn) => {
                btn.addEventListener("click", function () {
                  catFiltroActiva = String(btn.dataset.catFiltro || "");
                  cont
                    .querySelectorAll(".desglose-grupo-tab")
                    .forEach((b) => b.classList.toggle("activo", b === btn));
                  renderTablaGrupoUnificada();
                });
              });

              if (buscadorGrpEl) {
                buscadorGrpEl.addEventListener(
                  "input",
                  renderTablaGrupoUnificada,
                );
                buscadorGrpEl.addEventListener(
                  "search",
                  renderTablaGrupoUnificada,
                );
              }

              if (btnSoloStockGrpEl) {
                btnSoloStockGrpEl.addEventListener("click", function () {
                  soloStockGrp = !soloStockGrp;
                  btnSoloStockGrpEl.classList.toggle("activo", soloStockGrp);
                  btnSoloStockGrpEl.setAttribute(
                    "aria-pressed",
                    soloStockGrp ? "true" : "false",
                  );
                  btnSoloStockGrpEl.textContent = soloStockGrp
                    ? "✓ Solo con stock"
                    : "Solo con stock";
                  renderTablaGrupoUnificada();
                });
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

    function abrirModalPendientes() {
      if (typeof Swal === "undefined") return;

      Swal.fire({
        title: "Artículos nuevos pendientes de revisión",
        html: '<div class="catalogo-cargando">Buscando artículos nuevos detectados en categorías...</div>',
        width: "min(1380px, 96vw)",
        customClass: { popup: "swal-catalogo-ancho" },
        showConfirmButton: false,
        showCloseButton: true,
        didOpen: () => {
          const url = appUrl(
            `api/gestionar_articulos_categoria.php?accion=listar_pendientes&alm=${encodeURIComponent(almCodigoActivo)}`,
          );
          fetchJson(
            url,
            {},
            "No se pudieron consultar los artículos pendientes.",
          )
            .then((data) => {
              if (data.conteos) {
                actualizarIndicadoresPendientes(data.conteos);
              }

              const cont = Swal.getHtmlContainer();
              if (!cont) return;

              const arts = Array.isArray(data.articulos) ? data.articulos : [];
              if (arts.length === 0) {
                cont.innerHTML =
                  '<div class="catalogo-vacio">No hay artículos nuevos pendientes de revisión en este momento.</div>';
                return;
              }

              const almacenes = Array.isArray(data.almacenes)
                ? data.almacenes
                : [];
              const almNombres = data.almacenes_nombres || {};
              const seleccionPend = new Map();
              arts.forEach((a) => {
                seleccionPend.set(`${a.lin_codigo}|${a.art_codigo}`, false);
              });

              const thAlms = construirThAlmacenesDesglose(
                almacenes,
                almNombres,
              );

              function renderizarTablaPendientes() {
                let cantAprobar = 0;
                seleccionPend.forEach((v) => {
                  if (v) cantAprobar++;
                });
                const cantExcluir = arts.length - cantAprobar;
                const todosMarcados =
                  arts.length > 0 && cantAprobar === arts.length;

                const filasHtml = arts
                  .map((a) => {
                    const clave = `${a.lin_codigo}|${a.art_codigo}`;
                    const marcado = Boolean(seleccionPend.get(clave));
                    const grupoTxt = a.grupo_nombre
                      ? `<span class="badge-grupo-nombre">${escapeHtml(a.grupo_nombre)}</span>`
                      : '<span class="badge badge-sin-datos">-</span>';
                    const catTxt = a.lin_nombre
                      ? `${a.lin_nombre} (${a.lin_codigo})`
                      : a.lin_codigo;
                    const tdsAlm = construirCeldasAlmacenesDesglose(
                      a,
                      almacenes,
                    );

                    const valTot = Number(a.stock_actual) || 0;
                    const txtTot = formatearStockOCero(
                      valTot,
                      a.stock_formateado || "",
                      a.unidad_medida || "",
                    );
                    const clsTot =
                      Math.abs(valTot) < 0.000001 ? " desglose-valor-cero" : "";
                    const txtCostoPend = formatearCostoDolar(
                      a.costo_dolar,
                      a.costo_dolar_formateado || "",
                    );
                    const clsCostoPend =
                      txtCostoPend === "-" ? " desglose-valor-cero" : "";

                    return `
                      <tr class="fila-catalogo-modal fila-art-pendiente${marcado ? "" : " fila-art-no-contado"}">
                        <td class="desglose-col-check">
                          <input type="checkbox" class="chk-art-contar js-chk-pend-art" data-lin="${escapeHtml(a.lin_codigo || "")}" data-art="${escapeHtml(a.art_codigo || "")}" ${marcado ? "checked" : ""}>
                        </td>
                        <td class="desglose-col-grupo">${grupoTxt}</td>
                        <td class="desglose-col-categoria">${escapeHtml(catTxt)}</td>
                        <td class="catalogo-celda-codigo">${escapeHtml(a.art_codigo)}</td>
                        <td class="catalogo-celda-nombre">${escapeHtml(a.art_nombre)}</td>
                        ${tdsAlm}
                        <td class="desglose-col-num desglose-col-total${clsTot}">${escapeHtml(txtTot)}</td>
                        <td class="desglose-col-num${clsCostoPend}">${escapeHtml(txtCostoPend)}</td>
                        <td class="desglose-col-fecha">${escapeHtml(a.fecha_deteccion || "-")}</td>
                      </tr>
                    `;
                  })
                  .join("");

                cont.innerHTML = `
                  <div class="desglose-modal">
                    <div class="desglose-seleccion-barra">
                      <div class="desglose-seleccion-info">
                        <span>Marca los que deseas contar:</span>
                        <strong>${cantAprobar}</strong> a aprobar · <strong>${cantExcluir}</strong> a excluir
                      </div>
                      <div class="desglose-seleccion-acciones">
                        <button type="button" class="btn-art-estado btn-art-aprobar-todos js-pend-guardar-seleccion">
                          Aplicar selección
                        </button>
                      </div>
                    </div>
                    <div class="catalogo-lista">
                      <table class="catalogo-tabla desglose-tabla">
                        <thead>
                          <tr>
                            <th class="desglose-col-check" title="Marcar o desmarcar todos">
                              <input type="checkbox" class="chk-art-contar js-chk-pend-todos" ${todosMarcados ? "checked" : ""}>
                            </th>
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
                    </div>
                  </div>
                `;
              }

              renderizarTablaPendientes();

              const manejarPostCambioPendientes = (resp) => {
                if (resp && resp.conteos && Number(resp.conteos.total) === 0) {
                  swalExitoAuto(
                    "¡Todo revisado!",
                    resp.mensaje || "No quedan artículos pendientes de revisión.",
                    2200,
                  );
                  return;
                }
                abrirModalPendientes();
              };

              cont.addEventListener("change", function (ev) {
                const chk = ev.target.closest
                  ? ev.target.closest(".js-chk-pend-art")
                  : null;
                if (chk) {
                  const clave = `${chk.dataset.lin || ""}|${chk.dataset.art || ""}`;
                  seleccionPend.set(clave, Boolean(chk.checked));
                  renderizarTablaPendientes();
                  return;
                }

                const chkTodos = ev.target.closest
                  ? ev.target.closest(".js-chk-pend-todos")
                  : null;
                if (chkTodos) {
                  const marcar = Boolean(chkTodos.checked);
                  seleccionPend.forEach((_v, k) =>
                    seleccionPend.set(k, marcar),
                  );
                  renderizarTablaPendientes();
                }
              });

              cont.addEventListener("click", function (ev) {
                const btnGuardar = ev.target.closest
                  ? ev.target.closest(".js-pend-guardar-seleccion")
                  : null;
                if (btnGuardar) {
                  ev.preventDefault();
                  const seleccionPayload = arts.map((a) => {
                    const clave = `${a.lin_codigo}|${a.art_codigo}`;
                    return {
                      lin_codigo: String(a.lin_codigo || ""),
                      art_codigo: String(a.art_codigo || ""),
                      estado: seleccionPend.get(clave) ? "ACTIVO" : "EXCLUIDO",
                    };
                  });
                  confirmarYGuardarSeleccionArticulos({
                    seleccion: seleccionPayload,
                    titulo: "¿Aplicar selección a los artículos pendientes?",
                    almCodigo: almCodigoActivo,
                    alReabrir: manejarPostCambioPendientes,
                  });
                }
              });
            })
            .catch((err) => {
              const cont = Swal.getHtmlContainer();
              if (cont) {
                cont.innerHTML = `<div class="catalogo-error">${escapeHtml((err && err.message) || "Error al consultar artículos pendientes.")}</div>`;
              }
            });
        },
      });
    }

    const resumenPendientesEl = document.getElementById(
      "resumen-grupo-pendientes",
    );
    if (resumenPendientesEl) {
      resumenPendientesEl.style.cursor = "pointer";
      resumenPendientesEl.title = "Revisar artículos nuevos pendientes";
      resumenPendientesEl.addEventListener("click", abrirModalPendientes);
    }

    const btnCrearGrupoHeader = document.getElementById("btn-crear-grupo");
    if (btnCrearGrupoHeader) {
      btnCrearGrupoHeader.addEventListener("click", () =>
        abrirModalGrupo(null, ""),
      );
    }

    document.addEventListener("click", function (e) {
      const btnPendFila = e.target.closest
        ? e.target.closest(".js-revisar-pendientes-fila")
        : null;
      if (btnPendFila) {
        abrirModalPendientes();
        return;
      }

      const btnEditGrp = e.target.closest
        ? e.target.closest(".js-editar-grupo")
        : null;
      if (btnEditGrp) {
        const idG = Number(btnEditGrp.dataset.idGrupo || 0);
        if (idG > 0) abrirModalGrupo(idG, "");
        return;
      }

      const btnDesgGrp = e.target.closest
        ? e.target.closest(".js-ver-desglose-grupo")
        : null;
      if (btnDesgGrp) {
        const idG = btnDesgGrp.dataset.grupo || "";
        const nomG = btnDesgGrp.dataset.nombre || "";
        const almB = btnDesgGrp.dataset.almacen || almCodigoActivo || "";
        if (idG) abrirModalDesgloseGrupo(idG, nomG, almB);
        return;
      }

      const btnToggle = e.target.closest
        ? e.target.closest(".js-toggle-grupo-menu")
        : null;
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

      const btnCrearDesdeFila = e.target.closest
        ? e.target.closest(".js-crear-grupo-modal")
        : null;
      if (btnCrearDesdeFila) {
        e.stopPropagation();
        cerrarMenusGrupo();
        abrirModalGrupo(null, btnCrearDesdeFila.dataset.lin || "");
        return;
      }

      const btnAsignar = e.target.closest
        ? e.target.closest(".js-asignar-grupo")
        : null;
      if (btnAsignar) {
        e.stopPropagation();
        cerrarMenusGrupo();

        const linCodigo = btnAsignar.dataset.lin || "";
        const linNombre = btnAsignar.dataset.linNombre || "";
        const idGrupoNuevo = btnAsignar.dataset.idGrupo || "";
        const grupoNombreNuevo = btnAsignar.dataset.grupoNombre || "";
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

          const fd = new FormData();
          fd.append("accion", "asignar_grupo");
          fd.append("csrf_token", csrfTokenIndex);
          fd.append("almacen", almCodigoActivo);
          fd.append("lin_codigo", linCodigo);
          fd.append("id_grupo", idGrupoNuevo);

          fetchJson(
            appUrl("api/gestionar_grupos.php"),
            { method: "POST", body: fd },
            "No se pudo asignar la categoría.",
          )
            .then((data) => {
              swalExitoAuto(
                "¡Categoría asignada!",
                data.mensaje || "Cambio guardado.",
              ).then(() => window.location.reload());
            })
            .catch((err) => {
              swalError(
                "Error",
                (err && err.message) || "No se pudo completar la operación.",
              );
            });
        });
        return;
      }

      if (!e.target.closest || !e.target.closest(".grupo-dropdown-wrap")) {
        cerrarMenusGrupo();
      }
    });

    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape") cerrarMenusGrupo();
    });
}

window.iniciarModalesCategoriaIndex = iniciarModalesCategoriaIndex;
