// Componentes compartidos para tablas y paneles de desglose de artículos por categoría.

function obtenerNombreAlmacenDesglose(codAlm, mapaNombres = {}) {
  const nombre = mapaNombres && typeof mapaNombres === "object" ? mapaNombres[codAlm] : "";
  return typeof nombre === "string" ? nombre.trim() : "";
}

function crearAcumuladorAlmacenesDesglose(almacenes) {
  const stockPorAlm = {};
  const costoSumaPorAlm = {};
  const costoCntPorAlm = {};
  almacenes.forEach((codAlm) => {
    stockPorAlm[codAlm] = 0;
    costoSumaPorAlm[codAlm] = 0;
    costoCntPorAlm[codAlm] = 0;
  });
  return { stockPorAlm, costoSumaPorAlm, costoCntPorAlm };
}

function resolverUnidadDesglose(unidadesPrimarias, unidadesFallback = null, unidadDefault = "") {
  if (unidadesPrimarias && unidadesPrimarias.size === 1) return Array.from(unidadesPrimarias)[0];
  if ((!unidadesPrimarias || unidadesPrimarias.size === 0) && unidadesFallback && unidadesFallback.size === 1) {
    return Array.from(unidadesFallback)[0];
  }
  return unidadDefault && unidadDefault !== "MIX" ? String(unidadDefault) : "";
}

function filtrarArticulosDesglose(lista, termino = "", soloConStock = false) {
  const q = String(termino || "").trim().toLowerCase();
  return (Array.isArray(lista) ? lista : []).filter((art) => {
    if (soloConStock && (Number(art.stock_actual) || 0) <= 0) return false;
    if (!q) return true;
    return (
      String(art.codigo || "").toLowerCase().includes(q) ||
      String(art.nombre || "").toLowerCase().includes(q)
    );
  });
}

function construirCeldasStockYCostoTotal(art) {
  const stockTot = Number(art.stock_actual) || 0;
  const txtTot = formatearStockOCero(stockTot, art.stock_formateado || "", String(art.unidad_medida || ""));
  const clsTot = Math.abs(stockTot) < 0.000001 ? " desglose-valor-cero" : "";
  const txtCosto = formatearCostoDolar(art.costo_dolar, art.costo_dolar_formateado || "");
  const clsCosto = txtCosto === "-" ? " desglose-valor-cero" : "";
  return (
    `<td class="desglose-col-num desglose-col-total${clsTot}">${escapeHtml(txtTot)}</td>` +
    `<td class="desglose-col-num${clsCosto}">${escapeHtml(txtCosto)}</td>`
  );
}

function construirThAlmacenesDesglose(almacenes, mapaNombres = {}, opciones = {}) {
  const claseCol = opciones.claseCol || "desglose-col-num";
  const dobleLinea = opciones.dobleLinea !== false;

  return almacenes
    .map((codAlm) => {
      const nombreAlm = obtenerNombreAlmacenDesglose(codAlm, mapaNombres);
      const codEsc = escapeHtml(codAlm);
      const nomEsc = escapeHtml(nombreAlm || codAlm);
      if (!dobleLinea) {
        return (
          `<th class="${claseCol}">${escapeHtml(nombreAlm ? `${nombreAlm} (${codAlm})` : codAlm)}</th>` +
          `<th class="${claseCol}" title="Prom. Costo ${nomEsc} (${codEsc})">Prom. Costo (${codEsc})</th>`
        );
      }
      const thStock = !nombreAlm
        ? `<th class="${claseCol}">Stock ${codEsc}</th>`
        : `<th class="${claseCol} desglose-th-almacen" title="Stock ${nomEsc} (${codEsc})"><span class="desglose-th-alm-nombre">${nomEsc}</span><span class="desglose-th-alm-cod">(${codEsc})</span></th>`;
      const thCosto = `<th class="${claseCol} desglose-th-almacen" title="Prom. Costo ${nomEsc} (${codEsc})"><span class="desglose-th-alm-nombre">Prom. Costo</span><span class="desglose-th-alm-cod">(${codEsc})</span></th>`;
      return thStock + thCosto;
    })
    .join("");
}

function construirCeldasAlmacenesDesglose(art, almacenes, opciones = {}) {
  const claseCol = opciones.claseCol || "desglose-col-num";
  const acumuladores = Array.isArray(opciones.acumuladores)
    ? opciones.acumuladores.filter(Boolean)
    : opciones.acumulador
      ? [opciones.acumulador]
      : [];
  const sumar = acumuladores.length > 0 && opciones.sumar !== false;
  const ume = String(art.unidad_medida || "");

  return almacenes
    .map((codAlm) => {
      const info = art.stock_por_almacen && art.stock_por_almacen[codAlm];
      const val = info ? Number(info.valor) || 0 : 0;
      const txtStock = formatearStockOCero(val, (info && info.formateado) || "", ume);
      const txtCosto = formatearCostoDolar(
        info ? info.costo_dolar : null,
        (info && info.costo_dolar_formateado) || "",
      );
      if (sumar) {
        const cSuma = info ? Number(info.costo_dolar_suma) || 0 : 0;
        const cCnt = info ? Number(info.costo_dolar_cnt) || 0 : 0;
        acumuladores.forEach((acum) => {
          acum.stockPorAlm[codAlm] += val;
          acum.costoSumaPorAlm[codAlm] += cSuma;
          acum.costoCntPorAlm[codAlm] += cCnt;
        });
      }
      const clsCero = Math.abs(val) < 0.000001 ? " desglose-valor-cero" : "";
      const clsCeroCosto = txtCosto === "-" ? " desglose-valor-cero" : "";
      return (
        `<td class="${claseCol}${clsCero}">${escapeHtml(txtStock)}</td>` +
        `<td class="${claseCol}${clsCeroCosto}">${escapeHtml(txtCosto)}</td>`
      );
    })
    .join("");
}

function construirTdsTotalesAlmacenesDesglose(almacenes, acum, unidadFooter = "", claseCol = "desglose-col-num") {
  return almacenes
    .map((codAlm) => {
      const prom = acum.costoCntPorAlm[codAlm] > 0 ? acum.costoSumaPorAlm[codAlm] / acum.costoCntPorAlm[codAlm] : null;
      return (
        `<td class="${claseCol}">${escapeHtml(formatearStockOCero(acum.stockPorAlm[codAlm], "", unidadFooter))}</td>` +
        `<td class="${claseCol}">${escapeHtml(formatearCostoDolar(prom))}</td>`
      );
    })
    .join("");
}

function renderizarTablaDesgloseArticulos(contenedorLista, datosDesglose, opciones = {}) {
  if (!contenedorLista || !datosDesglose) return;

  const almacenesLista = Array.isArray(datosDesglose.almacenes) ? datosDesglose.almacenes : [];
  const mapaNombres =
    datosDesglose.almacenes_nombres && typeof datosDesglose.almacenes_nombres === "object"
      ? datosDesglose.almacenes_nombres
      : {};
  const articulosTodos = Array.isArray(datosDesglose.articulos) ? datosDesglose.articulos : [];
  const soloConStock = Boolean(opciones.soloConStock);
  const termino = String(opciones.filtroTexto || "").trim().toLowerCase();
  const controlActivo = Boolean(datosDesglose.control_articulos_activo);
  const tablaDisponible = Boolean(datosDesglose.tabla_articulos_disponible);
  const gestionSolicitada =
    typeof opciones.permitirGestionEstado === "function"
      ? Boolean(opciones.permitirGestionEstado())
      : Boolean(opciones.permitirGestionEstado);
  const permitirGestion =
    gestionSolicitada && (controlActivo || (Boolean(opciones.permitirSinControlPersistido) && tablaDisponible));
  const soloActivos = Boolean(opciones.soloActivos) && controlActivo && !permitirGestion;
  const mostrarColumnaEstado = controlActivo && !soloActivos;
  const articulosBase = soloActivos
    ? articulosTodos.filter((a) => String(a.estado_articulo || "").toUpperCase() === "ACTIVO")
    : articulosTodos;
  const linCodigoTabla = String(opciones.linCodigo || datosDesglose.lin_codigo || "").trim();
  const seleccionMapa = opciones.seleccionMapa instanceof Map ? opciones.seleccionMapa : null;
  const contenedorBarra = opciones.contenedorBarra || null;

  function estaArticuloMarcado(art) {
    const cod = String(art.codigo || "");
    if (seleccionMapa && seleccionMapa.has(cod)) return Boolean(seleccionMapa.get(cod));
    return !controlActivo || String(art.estado_articulo || "").toUpperCase() === "ACTIVO";
  }

  function manejarClickAccionesSeleccion(ev) {
    const mapa = contenedorLista.__seleccionMapa;
    const datos = contenedorLista.__datosDesglose;
    const listaAll = (datos && Array.isArray(datos.articulos) && datos.articulos) || [];

    const btnSel = ev.target.closest(".js-sel-todos-desglose, .js-sel-ninguno-desglose");
    if (btnSel && mapa instanceof Map) {
      ev.preventDefault();
      const marcar = btnSel.classList.contains("js-sel-todos-desglose");
      listaAll.forEach((a) => {
        const c = String(a.codigo || "");
        if (c) mapa.set(c, marcar);
      });
      if (typeof contenedorLista.__alCambiarSeleccion === "function") contenedorLista.__alCambiarSeleccion();
      return;
    }

    const btnGuardar = ev.target.closest(".js-guardar-seleccion-desglose");
    if (btnGuardar && typeof contenedorLista.__alGuardarSeleccion === "function") {
      ev.preventDefault();
      const linCod = contenedorLista.__linCodigo || "";
      const ctrlDatos = Boolean(datos && datos.control_articulos_activo);
      const seleccion = listaAll.map((a) => {
        const c = String(a.codigo || "");
        const marcado =
          mapa instanceof Map && mapa.has(c)
            ? Boolean(mapa.get(c))
            : !ctrlDatos || String(a.estado_articulo || "").toUpperCase() === "ACTIVO";
        return { lin_codigo: linCod, art_codigo: c, estado: marcado ? "ACTIVO" : "EXCLUIDO" };
      });
      contenedorLista.__alGuardarSeleccion(seleccion, datos);
    }
  }

  if (permitirGestion) {
    contenedorLista.__datosDesglose = datosDesglose;
    contenedorLista.__linCodigo = linCodigoTabla;
    contenedorLista.__seleccionMapa = seleccionMapa;
    contenedorLista.__alCambiarSeleccion =
      typeof opciones.alCambiarSeleccion === "function" ? opciones.alCambiarSeleccion : null;
    contenedorLista.__alGuardarSeleccion =
      typeof opciones.alGuardarSeleccion === "function" ? opciones.alGuardarSeleccion : null;

    if (contenedorLista.dataset.estadoBound !== "1") {
      contenedorLista.dataset.estadoBound = "1";
      contenedorLista.addEventListener("change", (ev) => {
        const mapa = contenedorLista.__seleccionMapa;
        if (!(mapa instanceof Map)) return;

        const chkUno = ev.target.closest(".js-chk-art-contar");
        if (chkUno) {
          const cod = String(chkUno.dataset.art || "");
          if (cod) {
            mapa.set(cod, Boolean(chkUno.checked));
            if (typeof contenedorLista.__alCambiarSeleccion === "function") contenedorLista.__alCambiarSeleccion();
          }
          return;
        }
        const chkTodos = ev.target.closest(".js-chk-art-todos");
        if (chkTodos) {
          const marcar = Boolean(chkTodos.checked);
          contenedorLista.querySelectorAll(".js-chk-art-contar").forEach((el) => {
            const cod = String(el.dataset.art || "");
            if (cod) mapa.set(cod, marcar);
          });
          if (typeof contenedorLista.__alCambiarSeleccion === "function") contenedorLista.__alCambiarSeleccion();
        }
      });
      contenedorLista.addEventListener("click", manejarClickAccionesSeleccion);
    }
    if (contenedorBarra && contenedorBarra.dataset.estadoBound !== "1") {
      contenedorBarra.dataset.estadoBound = "1";
      contenedorBarra.addEventListener("click", manejarClickAccionesSeleccion);
    }
  } else {
    contenedorLista.__alCambiarSeleccion = null;
    contenedorLista.__alGuardarSeleccion = null;
  }

  const filtrados = filtrarArticulosDesglose(articulosBase, termino, soloConStock);
  if (filtrados.length === 0) {
    const msg =
      soloConStock && termino === ""
        ? "No hay artículos con stock físico mayor a cero en esta categoría. Desactiva 'Solo con stock' para ver todos los artículos."
        : soloConStock || termino !== ""
          ? "No se encontraron artículos que coincidan con el filtro aplicado."
          : soloActivos
            ? "No hay artículos activos seleccionados en esta categoría."
            : "No hay artículos registrados en esta categoría.";
    contenedorLista.innerHTML = `<div class="catalogo-vacio">${msg}</div>`;
    return;
  }

  let totalMarcadosGlobal = 0;
  let stockMarcadoGlobal = 0;
  let hayCambiosPendientesGuardar = false;
  let cantPendientes = 0;
  const unidadesGlobalMarcadas = new Set();
  const unidadesGlobalTodas = new Set();

  articulosTodos.forEach((art) => {
    const u = String(art.unidad_medida || "");
    const est = String(art.estado_articulo || "").toUpperCase();
    if (u) unidadesGlobalTodas.add(u);
    if (controlActivo && est === "PENDIENTE") cantPendientes++;
    const origActivo = est === "ACTIVO";
    const marcado = permitirGestion ? estaArticuloMarcado(art) : !controlActivo || origActivo;
    if (marcado) {
      totalMarcadosGlobal++;
      stockMarcadoGlobal += Number(art.stock_actual) || 0;
      if (u) unidadesGlobalMarcadas.add(u);
    }
    if (permitirGestion && (marcado !== origActivo || est === "PENDIENTE")) {
      hayCambiosPendientesGuardar = true;
    }
  });

  const acumAlm = crearAcumuladorAlmacenesDesglose(almacenesLista);
  let sumaTotalVisible = 0;
  let sumaCostoVisible = 0;
  let cntCostoVisible = 0;
  let contadosVisibles = 0;
  const unidadesSet = new Set();
  const unidadesTodos = new Set();

  const tarjetasArts = [];
  const filasHtml = filtrados
    .map((art) => {
      const ume = String(art.unidad_medida || "");
      const estadoArt = String(art.estado_articulo || "").toUpperCase();
      const estaMarcado = permitirGestion ? estaArticuloMarcado(art) : !controlActivo || estadoArt === "ACTIVO";

      if (ume) {
        unidadesTodos.add(ume);
        if (estaMarcado) unidadesSet.add(ume);
      }
      if (estaMarcado) {
        sumaTotalVisible += Number(art.stock_actual) || 0;
        sumaCostoVisible += Number(art.costo_dolar_suma) || 0;
        cntCostoVisible += Number(art.costo_dolar_cnt) || 0;
        contadosVisibles++;
      }

      const celdasAlmHtml = construirCeldasAlmacenesDesglose(art, almacenesLista, {
        acumulador: acumAlm,
        sumar: estaMarcado,
      });
      const codEsc = escapeHtml(art.codigo || "");
      const celdaCheckHtml = permitirGestion
        ? `<td class="desglose-col-check"><input type="checkbox" class="chk-art-contar js-chk-art-contar" data-art="${codEsc}" ${estaMarcado ? "checked" : ""} aria-label="Contar artículo ${codEsc}"></td>`
        : "";
      const cardCheckHtml = permitirGestion
        ? `<label class="modal-tarjeta-check"><input type="checkbox" class="chk-art-contar js-chk-art-contar" data-art="${codEsc}" ${estaMarcado ? "checked" : ""} aria-label="Contar artículo ${codEsc}"></label>`
        : "";

      let celdaEstadoHtml = "";
      let badgeEstadoCard = "";
      let claseFilaEstado = "";
      let claseCardEstado = "";
      if (mostrarColumnaEstado) {
        if (estadoArt === "PENDIENTE") {
          claseFilaEstado = estaMarcado ? " fila-art-pendiente" : " fila-art-pendiente fila-art-no-contado";
          claseCardEstado = estaMarcado ? " modal-tarjeta-pendiente" : " modal-tarjeta-pendiente tarjeta-inactiva";
          badgeEstadoCard = '<span class="badge-art-estado badge-art-pendiente">Pendiente</span>';
          celdaEstadoHtml = `<td class="desglose-col-estado">${badgeEstadoCard}</td>`;
        } else {
          claseFilaEstado = estaMarcado ? "" : " fila-art-excluido";
          claseCardEstado = estaMarcado ? "" : " tarjeta-inactiva";
          const esExcluido = estadoArt === "EXCLUIDO";
          badgeEstadoCard = `<span class="badge-art-estado ${esExcluido ? "badge-art-excluido" : "badge-art-activo"}">${esExcluido ? "Excluido" : "Activo"}</span>`;
          celdaEstadoHtml = `<td class="desglose-col-estado">${badgeEstadoCard}</td>`;
        }
      }

      tarjetasArts.push(
        construirTarjetaArticuloDesgloseHtml(art, almacenesLista, mapaNombres, {
          claseExtra: claseCardEstado,
          checkHtml: cardCheckHtml,
          badgeHtml: badgeEstadoCard,
        }),
      );

      return `<tr class="fila-catalogo-modal${claseFilaEstado}">${celdaCheckHtml}<td class="catalogo-celda-codigo">${codEsc}</td><td class="catalogo-celda-nombre">${escapeHtml(art.nombre)}</td>${celdasAlmHtml}${construirCeldasStockYCostoTotal(art)}${celdaEstadoHtml}</tr>`;
    })
    .join("");

  const unidadFooter = resolverUnidadDesglose(unidadesSet, unidadesTodos, datosDesglose.unidad_medida);
  const unidadGlobal = resolverUnidadDesglose(unidadesGlobalMarcadas, unidadesGlobalTodas, datosDesglose.unidad_medida);
  const etiquetaTotalVisibles =
    controlActivo && !soloActivos
      ? pluralizar(contadosVisibles, "contado", "contados")
      : pluralizar(filtrados.length, "artículo", "artículos");
  const todosVisiblesMarcados = permitirGestion && filtrados.length > 0 && contadosVisibles === filtrados.length;

  let barraSeleccionHtml = "";
  if (permitirGestion && linCodigoTabla !== "") {
    const badgePend =
      cantPendientes > 0
        ? `<span class="badge-art-estado badge-art-pendiente">${pluralizar(cantPendientes, "pendiente", "pendientes")}</span>`
        : "";
    const claseBtnGuardar = hayCambiosPendientesGuardar
      ? "btn-art-aprobar-todos btn-guardar-resaltado"
      : "btn-art-aprobar-todos";
    barraSeleccionHtml = `
      <div class="desglose-seleccion-barra">
        <div class="desglose-seleccion-info">
          <span>Contando <strong>${totalMarcadosGlobal}</strong> de ${articulosTodos.length}</span><span>·</span>
          <span>Stock seleccionado: <strong>${escapeHtml(formatearStockOCero(stockMarcadoGlobal, "", unidadGlobal))}</strong></span>
          ${badgePend}
        </div>
        <div class="desglose-seleccion-acciones">
          <button type="button" class="btn-art-estado btn-art-excluir js-sel-todos-desglose">Todos</button>
          <button type="button" class="btn-art-estado btn-art-excluir js-sel-ninguno-desglose">Ninguno</button>
          <button type="button" class="btn-art-estado ${claseBtnGuardar} js-guardar-seleccion-desglose">Guardar selección</button>
        </div>
      </div>`;
  }

  if (contenedorBarra) contenedorBarra.innerHTML = barraSeleccionHtml;
  const promCostoVisible = cntCostoVisible > 0 ? sumaCostoVisible / cntCostoVisible : null;

  const tarjetaTotalHtml = construirTarjetaTotalDesgloseHtml(
    `TOTAL (${etiquetaTotalVisibles})`,
    almacenesLista,
    mapaNombres,
    acumAlm,
    sumaTotalVisible,
    promCostoVisible,
    unidadFooter,
  );

  contenedorLista.innerHTML = `
    ${contenedorBarra ? "" : barraSeleccionHtml}
    <table class="catalogo-tabla desglose-tabla">
      <thead>
        <tr>
          ${permitirGestion ? `<th class="desglose-col-check" title="Seleccionar o desmarcar todos los visibles"><input type="checkbox" class="chk-art-contar js-chk-art-todos" ${todosVisiblesMarcados ? "checked" : ""} aria-label="Seleccionar todos los artículos visibles"></th>` : ""}
          <th class="catalogo-th-codigo">Código</th>
          <th class="catalogo-th-nombre">Artículo</th>
          ${construirThAlmacenesDesglose(almacenesLista, mapaNombres)}
          <th class="desglose-col-num">Stock Total</th>
          <th class="desglose-col-num">Prom. Costo</th>
          ${mostrarColumnaEstado ? '<th class="desglose-col-estado">Estado</th>' : ""}
        </tr>
      </thead>
      <tbody>${filasHtml}</tbody>
      <tfoot>
        <tr class="desglose-footer-total">
          <td colspan="${permitirGestion ? 3 : 2}">TOTAL (${escapeHtml(etiquetaTotalVisibles)})</td>
          ${construirTdsTotalesAlmacenesDesglose(almacenesLista, acumAlm, unidadFooter)}
          <td class="desglose-col-num">${escapeHtml(formatearStockOCero(sumaTotalVisible, "", unidadFooter))}</td>
          <td class="desglose-col-num">${escapeHtml(formatearCostoDolar(promCostoVisible))}</td>
          ${mostrarColumnaEstado ? "<td></td>" : ""}
        </tr>
      </tfoot>
    </table>
    <div class="modal-tarjetas-movil">
      ${tarjetasArts.join("")}
      ${tarjetaTotalHtml}
    </div>`;
}

function construirHtmlPanelDesglose(prefijoId, textoInicial = "") {
  const prefijo = escapeHtml(prefijoId);
  const contenidoInicial = textoInicial ? `<div class="catalogo-cargando">${escapeHtml(textoInicial)}</div>` : "";
  return `
    <div class="catalogo-controles">
      <input type="search" id="${prefijo}-buscador" class="swal2-input catalogo-buscador" placeholder="Buscar artículo por código o nombre..." autocomplete="off">
      <button type="button" id="${prefijo}-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false" title="Mostrar únicamente artículos con stock físico mayor a cero">Solo con stock</button>
    </div>
    <div id="${prefijo}-barra-seleccion"></div>
    <div id="${prefijo}-lista" class="catalogo-lista">${contenidoInicial}</div>`;
}

function crearControladorDesgloseCategoria(prefijoId, opciones = {}) {
  const buscadorEl = document.getElementById(`${prefijoId}-buscador`);
  const btnSoloStockEl = document.getElementById(`${prefijoId}-solo-stock`);
  const barraSeleccionEl = document.getElementById(`${prefijoId}-barra-seleccion`);
  const listaEl = document.getElementById(`${prefijoId}-lista`);
  const cache = opciones.usarCache ? new Map() : null;

  let datosActuales = null;
  let abortController = null;
  let ultimoCodigo = "";
  let ultimoAlmacen = "";
  let seleccionMapa = new Map();

  const obtenerSoloStockInicial = () =>
    typeof opciones.soloConStockInicial === "function"
      ? Boolean(opciones.soloConStockInicial())
      : Boolean(opciones.soloConStockInicial);

  const toggleStock = vincularToggleSoloStock(btnSoloStockEl, renderizar, obtenerSoloStockInicial());

  function inicializarSeleccion(data) {
    seleccionMapa = new Map();
    const arts = (data && Array.isArray(data.articulos) && data.articulos) || [];
    const linCod = String((data && data.lin_codigo) || ultimoCodigo || "").trim();
    const previa =
      typeof opciones.obtenerSeleccionInicial === "function" ? opciones.obtenerSeleccionInicial(linCod, data) : null;
    const ctrlAct = Boolean(data && data.control_articulos_activo);

    arts.forEach((art) => {
      const cod = String(art.codigo || "");
      if (!cod) return;
      if (previa instanceof Map && previa.has(cod)) seleccionMapa.set(cod, Boolean(previa.get(cod)));
      else if (ctrlAct) seleccionMapa.set(cod, String(art.estado_articulo || "").toUpperCase() === "ACTIVO");
      else seleccionMapa.set(cod, true);
    });
  }

  function renderizar() {
    if (!datosActuales || !listaEl) return;
    renderizarTablaDesgloseArticulos(listaEl, datosActuales, {
      contenedorBarra: barraSeleccionEl,
      filtroTexto: buscadorEl ? buscadorEl.value : "",
      soloConStock: toggleStock.obtener(),
      linCodigo: datosActuales.lin_codigo || ultimoCodigo,
      soloActivos: Boolean(opciones.soloActivos),
      permitirGestionEstado: opciones.permitirGestionEstado,
      permitirSinControlPersistido: Boolean(opciones.permitirSinControlPersistido),
      seleccionMapa,
      alCambiarSeleccion: renderizar,
      alGuardarSeleccion: opciones.alGuardarSeleccion,
    });
  }

  function cancelar() {
    if (abortController) {
      abortController.abort();
      abortController = null;
    }
  }

  if (buscadorEl) {
    buscadorEl.addEventListener("input", renderizar);
    buscadorEl.addEventListener("search", renderizar);
  }

  function cargar(linCodigo, almCodigo, forzarRecarga = false) {
    const codigo = String(linCodigo || "").trim();
    if (!codigo) return;
    ultimoCodigo = codigo;
    ultimoAlmacen = String(almCodigo || "");
    cancelar();

    datosActuales = null;
    if (!forzarRecarga) {
      seleccionMapa = new Map();
      if (buscadorEl) buscadorEl.value = "";
      toggleStock.reiniciar(obtenerSoloStockInicial());
      if (barraSeleccionEl) barraSeleccionEl.innerHTML = "";
    }

    if (!forzarRecarga && cache && cache.has(codigo)) {
      datosActuales = cache.get(codigo);
      inicializarSeleccion(datosActuales);
      renderizar();
      if (buscadorEl) setTimeout(() => buscadorEl.focus(), 60);
      return;
    }

    if (barraSeleccionEl) barraSeleccionEl.innerHTML = "";
    if (listaEl) listaEl.innerHTML = '<div class="catalogo-cargando">Cargando artículos de la categoría...</div>';

    const controller = new AbortController();
    abortController = controller;
    const params = new URLSearchParams({ alm: ultimoAlmacen });

    fetchJson(
      appUrl(`api/almacenes/catalogo/desglose/categoria/${encodeURIComponent(codigo)}?${params.toString()}`),
      { signal: controller.signal },
      "No se pudo cargar el desglose de artículos.",
    )
      .then((data) => {
        if (controller.signal.aborted) return;
        if (abortController === controller) abortController = null;
        if (cache) cache.set(codigo, data);
        datosActuales = data;
        inicializarSeleccion(data);
        renderizar();
        if (buscadorEl) setTimeout(() => buscadorEl.focus(), 60);
      })
      .catch((err) => {
        if (err && err.name === "AbortError") return;
        if (abortController === controller) abortController = null;
        if (listaEl) {
          listaEl.innerHTML = `<div class="catalogo-error">Error: ${escapeHtml((err && err.message) || "No se pudo cargar el desglose.")}</div>`;
        }
      });
  }

  return {
    cargar,
    recargar: () => {
      if (!ultimoCodigo) return;
      if (cache) cache.delete(ultimoCodigo);
      cargar(ultimoCodigo, ultimoAlmacen, true);
    },
    cancelar,
  };
}
