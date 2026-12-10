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

              let html = `
                <div class="desglose-grupo-resumen">
                    <span><strong>${categorias.length}</strong> ${categorias.length === 1 ? "categoría" : "categorías"}</span>
                    <span>·</span>
                    <span><strong>${Number(data.total_articulos) || 0}</strong> ${Number(data.total_articulos) === 1 ? "artículo" : "artículos"}</span>
                    <span>·</span>
                    <span>Stock consolidado: <strong>${escapeHtml(data.stock_total_formateado || "0")}</strong></span>
                    <span>·</span>
                    <span>Prom. Costo: <strong>${escapeHtml(txtCostoGrupo)}</strong></span>
                </div>
                <div class="desglose-grupo-scroll">
              `;

              if (categorias.length === 0) {
                html +=
                  '<div class="catalogo-vacio">Este grupo aún no tiene categorías asignadas.</div>';
              } else {
                const thAlms = construirThAlmacenesDesglose(
                  almacenes,
                  almNombres,
                  { claseCol: "col-numerica", dobleLinea: false },
                );
                const colspanVacioGrp = 4 + almacenes.length * 2;

                categorias.forEach((cat) => {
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
                  let rowsHtml = "";
                  let tfootCatHtml = "";
                  if (arts.length === 0) {
                    rowsHtml = `<tr><td colspan="${colspanVacioGrp}" class="tabla-vacia">Sin artículos activos seleccionados en esta categoría.</td></tr>`;
                  } else {
                    const acumCat = crearAcumuladorAlmacenesDesglose(almacenes);
                    let totStockCat = 0;
                    let totCostoSumaCat = 0;
                    let totCostoCntCat = 0;
                    const uCat =
                      cat.unidad_medida && cat.unidad_medida !== "MIX"
                        ? cat.unidad_medida
                        : "";

                    rowsHtml = arts
                      .map((a) => {
                        const tdsAlm = construirCeldasAlmacenesDesglose(
                          a,
                          almacenes,
                          { claseCol: "col-numerica", acumulador: acumCat },
                        );
                        const valTot = Number(a.stock_actual) || 0;
                        totStockCat += valTot;
                        totCostoSumaCat += Number(a.costo_dolar_suma) || 0;
                        totCostoCntCat += Number(a.costo_dolar_cnt) || 0;
                        const txtTot = formatearStockOCero(
                          valTot,
                          a.stock_formateado || "",
                          a.unidad_medida || "",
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
                          <tr>
                              <td class="catalogo-celda-codigo">${escapeHtml(a.codigo)}</td>
                              <td class="catalogo-celda-nombre">${escapeHtml(a.nombre)}</td>
                              ${tdsAlm}
                              <td class="col-numerica${clsCeroTot}"><strong>${escapeHtml(txtTot)}</strong></td>
                              <td class="col-numerica${clsCeroCostoArt}">${escapeHtml(txtCostoArt)}</td>
                          </tr>
                        `;
                      })
                      .join("");

                    const tdsFootAlm = construirTdsTotalesAlmacenesDesglose(
                      almacenes,
                      acumCat,
                      uCat,
                      "col-numerica",
                    );
                    const promCatFoot =
                      totCostoCntCat > 0
                        ? totCostoSumaCat / totCostoCntCat
                        : null;
                    const etiqTotCat =
                      arts.length === 1
                        ? "1 artículo"
                        : `${arts.length} artículos`;

                    tfootCatHtml = `
                      <tfoot>
                        <tr class="desglose-footer-total">
                          <td colspan="2">TOTAL (${escapeHtml(etiqTotCat)})</td>
                          ${tdsFootAlm}
                          <td class="col-numerica">${escapeHtml(formatearStockOCero(totStockCat, "", uCat))}</td>
                          <td class="col-numerica">${escapeHtml(formatearCostoDolar(promCatFoot))}</td>
                        </tr>
                      </tfoot>
                    `;
                  }

                  const txtCostoCat = formatearCostoDolar(
                    cat.costo_dolar,
                    cat.costo_dolar_formateado || "",
                  );

                  html += `
                    <div class="desglose-grupo-bloque">
                        <div class="desglose-grupo-cat-titulo">
                            <span><strong>${escapeHtml(cat.lin_codigo)}</strong> - ${escapeHtml(cat.lin_nombre)}</span>
                            <span class="desglose-grupo-cat-total">Stock categoría: <strong>${escapeHtml(cat.stock_total_formateado || "0")}</strong> (${arts.length} art.) · Prom. Costo: <strong>${escapeHtml(txtCostoCat)}</strong></span>
                        </div>
                        <div class="desglose-grupo-tabla-wrap">
                            <table class="catalogo-tabla desglose-tabla">
                                <thead>
                                    <tr>
                                        <th class="catalogo-th-codigo">Código</th>
                                        <th class="catalogo-th-nombre">Artículo</th>
                                        ${thAlms}
                                        <th class="col-numerica">Stock Total</th>
                                        <th class="col-numerica">Prom. Costo</th>
                                    </tr>
                                </thead>
                                <tbody>${rowsHtml}</tbody>
                                ${tfootCatHtml}
                            </table>
                        </div>
                    </div>
                  `;
                });
              }

              html += "</div>";
              const cont = Swal.getHtmlContainer();
              if (cont) cont.innerHTML = html;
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
