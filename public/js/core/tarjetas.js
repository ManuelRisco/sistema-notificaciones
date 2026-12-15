// Módulo dedicado para vista responsiva en tarjetas (móvil/tablet <= 1024px) en index y modales.

function construirBotonMenuTresPuntosHtml(menuItemsHtml) {
  return `
    <div class="tarjeta-acciones-wrap">
      <button type="button" class="btn-tarjeta-menu-acciones js-toggle-tarjeta-menu" aria-expanded="false" aria-haspopup="true" aria-label="Acciones" title="Acciones">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
          <circle cx="12" cy="5" r="2"></circle><circle cx="12" cy="12" r="2"></circle><circle cx="12" cy="19" r="2"></circle>
        </svg>
      </button>
      <div class="tarjeta-menu-acciones" role="menu">${menuItemsHtml}</div>
    </div>`;
}

function construirPieExpandirTarjetaHtml(textoAbrir = "Ver todos los datos", textoCerrar = "Ocultar datos") {
  return `
    <div class="tarjeta-registro-pie">
      <button type="button" class="btn-tarjeta-expandir js-toggle-tarjeta-detalle" aria-expanded="false" data-texto-abrir="${escapeHtml(textoAbrir)}" data-texto-cerrar="${escapeHtml(textoCerrar)}">
        <span class="btn-tarjeta-expandir-texto">${escapeHtml(textoAbrir)}</span>
        <svg class="btn-tarjeta-expandir-icono" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <polyline points="6 9 12 15 18 9"></polyline>
        </svg>
      </button>
    </div>`;
}

function construirMetricaTarjetaHtml(etiqueta, valor, destacado = false) {
  const tag = destacado ? "strong" : "span";
  return `<div class="tarjeta-metrica"><span class="tarjeta-metrica-label">${escapeHtml(etiqueta)}</span><${tag} class="tarjeta-metrica-valor">${escapeHtml(valor)}</${tag}></div>`;
}

function construirTarjetaExpandibleHtml(opts = {}) {
  const claseBase = opts.claseBase || "modal-tarjeta-item";
  const claseExtra = String(opts.claseExtra || "").trim();
  const clases = ["tarjeta-registro", claseBase, claseExtra].filter(Boolean).join(" ");
  const tituloHtml = `<strong class="tarjeta-titulo">${escapeHtml(opts.titulo || "")}</strong>`;
  const badgeHtml = opts.badgeHtml || "";
  const encabezadoTitulo = badgeHtml
    ? `<div class="tarjeta-titulo-fila">${tituloHtml}${badgeHtml}</div>`
    : opts.subcodigo
      ? `<div class="tarjeta-titulo-fila">${tituloHtml}</div>`
      : tituloHtml;
  const subcodigoHtml = opts.subcodigo
    ? `<span class="tarjeta-subcodigo">${escapeHtml(opts.subcodigo)}</span>`
    : "";
  const detalleHtml = opts.detalleHtml || "";
  const bloqueDetalles = detalleHtml
    ? `<div class="tarjeta-registro-detalles" hidden><div class="tarjeta-detalles-grid">${detalleHtml}</div></div>${construirPieExpandirTarjetaHtml(opts.textoAbrir || "Ver todos los datos", opts.textoCerrar || "Ocultar datos")}`
    : "";

  return `
    <article class="${clases}">
      <div class="tarjeta-registro-header">
        ${opts.checkHtml || ""}
        <div class="tarjeta-registro-identidad">
          ${encabezadoTitulo}
          ${subcodigoHtml}
        </div>
        ${opts.menuHtml || ""}
      </div>
      <div class="tarjeta-registro-resumen">
        <div class="tarjeta-metricas">${opts.metricasHtml || ""}</div>
      </div>
      ${bloqueDetalles}
    </article>`;
}

function construirFilasAlmacenesTarjetaHtml(almacenes, mapaNombres, resolverFila) {
  return (Array.isArray(almacenes) ? almacenes : [])
    .map((codAlm) => {
      const { stockTxt, costoTxt } = resolverFila(codAlm);
      const nomAlm =
        typeof obtenerNombreAlmacenDesglose === "function"
          ? obtenerNombreAlmacenDesglose(codAlm, mapaNombres)
          : "";
      const etiqAlm = nomAlm ? `${nomAlm} (${codAlm})` : `Almacén ${codAlm}`;
      return `
        <div class="modal-tarjeta-alm-fila">
          <span class="modal-tarjeta-alm-nom">${escapeHtml(etiqAlm)}</span>
          <span class="modal-tarjeta-alm-vals">
            <strong>${escapeHtml(stockTxt)}</strong>
            <span class="modal-tarjeta-alm-sep">·</span>
            <span>${escapeHtml(costoTxt)}</span>
          </span>
        </div>`;
    })
    .join("");
}

function construirTarjetaArticuloDesgloseHtml(art, almacenes, mapaNombres, opts = {}) {
  const cod = String(art.codigo ?? art.art_codigo ?? "");
  const nom = String(art.nombre ?? art.art_nombre ?? "");
  const ume = String(art.unidad_medida || "");
  const stockTot = Number(art.stock_actual) || 0;
  const txtTot = formatearStockOCero(stockTot, art.stock_formateado || "", ume);
  const txtCosto = formatearCostoDolar(art.costo_dolar, art.costo_dolar_formateado || "");

  const almacenesHtml = construirFilasAlmacenesTarjetaHtml(almacenes, mapaNombres, (codAlm) => {
    const info = art.stock_por_almacen && art.stock_por_almacen[codAlm];
    const val = info ? Number(info.valor) || 0 : 0;
    return {
      stockTxt: formatearStockOCero(val, (info && info.formateado) || "", ume),
      costoTxt: formatearCostoDolar(
        info ? info.costo_dolar : null,
        (info && info.costo_dolar_formateado) || "",
      ),
    };
  });

  const bloqueAlmacenes = almacenesHtml
    ? `<div class="tarjeta-detalle-item tarjeta-detalle-completo"><span class="tarjeta-detalle-clave">Stock y Prom. Costo por almacén</span><div class="modal-tarjeta-almacenes">${almacenesHtml}</div></div>`
    : "";

  return construirTarjetaExpandibleHtml({
    claseBase: "modal-tarjeta-item",
    claseExtra: opts.claseExtra || "",
    checkHtml: opts.checkHtml || "",
    titulo: nom,
    badgeHtml: opts.badgeHtml || "",
    subcodigo: cod,
    metricasHtml:
      construirMetricaTarjetaHtml("Stock Total", txtTot, true) +
      construirMetricaTarjetaHtml("Prom. Costo", txtCosto, false),
    detalleHtml: `${opts.extrasDetalleHtml || ""}${bloqueAlmacenes}`,
    textoAbrir: "Ver todos los datos",
    textoCerrar: "Ocultar datos",
  });
}

function construirTarjetaTotalDesgloseHtml(
  titulo,
  almacenes,
  mapaNombres,
  acum,
  stockTot,
  promCosto,
  unidad = "",
  claseExtra = "",
) {
  const almsHtml = construirFilasAlmacenesTarjetaHtml(almacenes, mapaNombres, (codAlm) => {
    const prom =
      acum.costoCntPorAlm[codAlm] > 0 ? acum.costoSumaPorAlm[codAlm] / acum.costoCntPorAlm[codAlm] : null;
    return {
      stockTxt: formatearStockOCero(acum.stockPorAlm[codAlm], "", unidad),
      costoTxt: formatearCostoDolar(prom),
    };
  });

  return construirTarjetaExpandibleHtml({
    claseBase: "modal-tarjeta-total",
    claseExtra,
    titulo,
    metricasHtml:
      construirMetricaTarjetaHtml("Stock Total", formatearStockOCero(stockTot, "", unidad), true) +
      construirMetricaTarjetaHtml("Prom. Costo", formatearCostoDolar(promCosto), false),
    detalleHtml: almsHtml
      ? `<div class="tarjeta-detalle-item tarjeta-detalle-completo"><span class="tarjeta-detalle-clave">Totales por almacén</span><div class="modal-tarjeta-almacenes">${almsHtml}</div></div>`
      : "",
    textoAbrir: "Ver totales por almacén",
    textoCerrar: "Ocultar totales",
  });
}

function cerrarMenusTarjeta() {
  document.querySelectorAll(".tarjeta-acciones-wrap.abierto").forEach((wrap) => {
    wrap.classList.remove("abierto");
    const btn = wrap.querySelector(".js-toggle-tarjeta-menu");
    if (btn) btn.setAttribute("aria-expanded", "false");
    const menu = wrap.querySelector(".tarjeta-menu-acciones");
    if (menu) menu.classList.remove("tarjeta-menu-arriba");
  });
}

window.cerrarMenusTarjeta = cerrarMenusTarjeta;

document.addEventListener("click", (e) => {
  const target = e.target;
  if (!target || !target.closest) return;

  const btnMenuTarjeta = target.closest(".js-toggle-tarjeta-menu");
  if (btnMenuTarjeta) {
    e.stopPropagation();
    const wrap = btnMenuTarjeta.closest(".tarjeta-acciones-wrap");
    if (!wrap) return;
    const estabaAbierto = wrap.classList.contains("abierto");
    if (typeof cerrarMenusFiltro === "function") cerrarMenusFiltro();
    cerrarMenusTarjeta();
    if (!estabaAbierto) {
      wrap.classList.add("abierto");
      btnMenuTarjeta.setAttribute("aria-expanded", "true");
      const menuEl = wrap.querySelector(".tarjeta-menu-acciones");
      if (menuEl && typeof menuEl.getBoundingClientRect === "function") {
        const scrollCont = wrap.closest(".catalogo-lista");
        const limInf = scrollCont ? scrollCont.getBoundingClientRect().bottom : window.innerHeight;
        if (menuEl.getBoundingClientRect().bottom > limInf - 6) menuEl.classList.add("tarjeta-menu-arriba");
      }
    }
    return;
  }

  const btnExpandir = target.closest(".js-toggle-tarjeta-detalle");
  if (btnExpandir) {
    const tarjeta = btnExpandir.closest(".tarjeta-registro");
    const detalleId = btnExpandir.getAttribute("aria-controls") || "";
    const detalleEl =
      (detalleId && document.getElementById(detalleId)) ||
      (tarjeta && tarjeta.querySelector(".tarjeta-registro-detalles"));
    if (tarjeta && detalleEl) {
      const expandir = !tarjeta.classList.contains("expandida");
      tarjeta.classList.toggle("expandida", expandir);
      detalleEl.hidden = !expandir;
      btnExpandir.setAttribute("aria-expanded", expandir ? "true" : "false");
      const txtEl = btnExpandir.querySelector(".btn-tarjeta-expandir-texto");
      if (txtEl) {
        const txtAbrir = (btnExpandir.dataset && btnExpandir.dataset.textoAbrir) || "Ver todos los datos";
        const txtCerrar = (btnExpandir.dataset && btnExpandir.dataset.textoCerrar) || "Ocultar datos";
        txtEl.textContent = expandir ? txtCerrar : txtAbrir;
      }
    }
    return;
  }

  if (target.closest(".tarjeta-menu-acciones button")) {
    setTimeout(cerrarMenusTarjeta, 0);
  } else if (!target.closest(".tarjeta-acciones-wrap")) {
    cerrarMenusTarjeta();
  }
});

document.addEventListener("keydown", (e) => {
  if (e.key !== "Escape") return;
  if (document.querySelector(".tarjeta-acciones-wrap.abierto")) {
    e.__tarjetaMenuCerrado = true;
    cerrarMenusTarjeta();
  }
});
