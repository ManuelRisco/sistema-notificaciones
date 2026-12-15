// JavaScript para la página principal de monitoreo (index.php)

function cerrarMenusFiltro(selector = ".menu-filtro") {
  document.querySelectorAll(selector).forEach((m) => {
    m.classList.remove("menu-abierto", "menu-filtro-derecha");
    const th = m.closest(".th-filtrable");
    if (th) th.classList.remove("th-menu-activo");
    const wrapMovil = m.closest(".filtro-movil-wrap");
    if (wrapMovil) {
      wrapMovil.classList.remove("filtro-movil-abierto");
      const btn = wrapMovil.querySelector(".btn-filtro-movil");
      if (btn) btn.setAttribute("aria-expanded", "false");
    }
  });
}

function toggleMenuFiltro(e, menuId) {
  e.stopPropagation();
  const menu = document.getElementById(menuId);
  if (!menu) return;

  const estaAbierto = menu.classList.contains("menu-abierto");
  cerrarMenusFiltro();
  if (typeof cerrarMenusTarjeta === "function") cerrarMenusTarjeta();
  if (!estaAbierto) {
    menu.classList.add("menu-abierto");
    const thActual = menu.closest(".th-filtrable");
    if (thActual) thActual.classList.add("th-menu-activo");
    const wrapMovil = menu.closest(".filtro-movil-wrap");
    if (wrapMovil) {
      wrapMovil.classList.add("filtro-movil-abierto");
      const btn = wrapMovil.querySelector(".btn-filtro-movil");
      if (btn) btn.setAttribute("aria-expanded", "true");
      if (typeof menu.getBoundingClientRect === "function") {
        const rect = menu.getBoundingClientRect();
        if (rect.right > window.innerWidth - 10) menu.classList.add("menu-filtro-derecha");
      }
    }
  }
}

window.toggleMenuFiltro = toggleMenuFiltro;

document.addEventListener("click", (e) => {
  const target = e.target;
  if (!target || !target.closest) return;
  if (!target.closest(".th-filtrable, .filtro-movil-wrap")) cerrarMenusFiltro();
});

document.addEventListener("keydown", (e) => {
  if (e.key !== "Escape" || e.__tarjetaMenuCerrado) return;
  if (document.querySelector(".menu-filtro.menu-abierto")) {
    cerrarMenusFiltro(".menu-filtro.menu-abierto");
    return;
  }
  const swalAbierto = typeof Swal !== "undefined" && typeof Swal.isVisible === "function" && Swal.isVisible();
  if (!swalAbierto && typeof window.establecerPantallaCompletaTabla === "function") {
    const panelTabla = document.getElementById("panel-tabla-index");
    if (panelTabla && panelTabla.classList.contains("tabla-pantalla-completa")) {
      window.establecerPantallaCompletaTabla(false);
    }
  }
});

function limpiarParametrosEstadoUrl() {
  if (!window.history.replaceState) return;
  const url = new URL(window.location);
  url.searchParams.delete("ok");
  url.searchParams.delete("error");
  window.history.replaceState({}, document.title, url.pathname + (url.search || ""));
}

function mostrarResultadoRevisionStock(data) {
  const estadoCorreo = data.estado_correo || "ninguno";
  const nuevosPendientes = Number(data.articulos_nuevos_pendientes) || 0;
  const bannerNuevosHtml =
    nuevosPendientes > 0
      ? `<div class="swal-correo-banner swal-correo-banner--pendientes" style="margin-top:10px;"><span>${escapeHtml(nuevosPendientes === 1 ? "Se detectó 1 artículo nuevo en categorías." : `Se detectaron ${nuevosPendientes} artículos nuevos en categorías.`)}</span></div>`
      : "";

  if (estadoCorreo !== "enviado" && estadoCorreo !== "error") {
    Swal.fire({
      icon: nuevosPendientes > 0 ? "info" : "success",
      title: "¡Stock revisado correctamente!",
      html: bannerNuevosHtml || undefined,
      confirmButtonColor: COLOR_BTN_PRIMARIO,
      confirmButtonText: "Aceptar",
    }).then(() => window.location.reload());
    return;
  }

  const esError = estadoCorreo === "error";
  const mensajeBanner =
    data.correo_estado_mensaje ||
    (esError
      ? "Hubo un error al enviar el correo de notificación."
      : "El correo de notificación se envió correctamente.");
  const svgIcono = esError
    ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>'
    : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>';

  Swal.fire({
    icon: esError ? "warning" : "success",
    title: esError ? "Stock revisado" : "¡Stock revisado correctamente!",
    html: `<div class="swal-correo-banner ${esError ? "swal-correo-banner--error" : "swal-correo-banner--exito"}"><span class="swal-correo-banner-icono">${svgIcono}</span><span>${escapeHtml(mensajeBanner)}</span></div>${bannerNuevosHtml}`,
    confirmButtonColor: COLOR_BTN_PRIMARIO,
    confirmButtonText: "Aceptar",
  }).then(() => window.location.reload());
}

function iniciarIndex(config = {}) {
  const esPorCategoria = Boolean(config.esPorCategoria);
  const almCodigoActivo = config.almCodigo ? String(config.almCodigo) : "";
  const csrfTokenIndex = config.csrfToken ? String(config.csrfToken) : "";

  function actualizarIndicadoresPendientes(pendientesInfo) {
    if (!esPorCategoria || !pendientesInfo || typeof pendientesInfo !== "object") return;
    const total = Number(pendientesInfo.total ?? 0) || 0;
    const resSepEl = document.getElementById("resumen-sep-pendientes");
    const resGrupoEl = document.getElementById("resumen-grupo-pendientes");
    const resCountEl = document.getElementById("resumen-pendientes-count");
    if (resSepEl) resSepEl.style.display = total > 0 ? "" : "none";
    if (resGrupoEl) resGrupoEl.style.display = total > 0 ? "" : "none";
    if (resCountEl) resCountEl.textContent = String(total);
  }

  function actualizarTarjetasResumen(totales) {
    if (!totales || typeof totales !== "object") return;
    [
      ["resumen-total-count", totales.total],
      ["resumen-disp-count", totales.disponibles],
      ["resumen-nodisp-count", totales.no_disponibles],
      ["resumen-constock-count", totales.con_stock],
      ["resumen-sinstock-count", totales.sin_stock],
      ["resumen-correo-count", totales.correo_enviado],
      ["resumen-noencontrados-count", totales.no_encontrados],
    ].forEach(([id, val]) => {
      const el = document.getElementById(id);
      if (el && val !== undefined) el.textContent = String(Number(val) || 0);
    });
    const grpCat = document.getElementById("resumen-grupo-catalogo");
    if (grpCat && totales.no_encontrados !== undefined) {
      grpCat.style.display = Number(totales.no_encontrados) > 0 ? "" : "none";
    }
  }

  function enviarPeticionEstadoArticulos(payload) {
    return fetchJsonRest(
      appUrl("api/almacenes/pendientes/estado-lote"),
      "PATCH",
      payload,
      csrfTokenIndex,
      "No se pudo actualizar el estado del artículo.",
    );
  }

  // 1. Notificaciones de sesión o URL
  if (config.mensajeAdvertencia) {
    Swal.fire({
      icon: "warning",
      title: "Stock revisado",
      html: config.mensajeAdvertencia,
      confirmButtonColor: COLOR_BTN_PRIMARIO,
      confirmButtonText: "Aceptar",
    });
    limpiarParametrosEstadoUrl();
  } else if (config.mensajeExito) {
    Swal.fire({
      icon: "success",
      title: "¡Operación Exitosa!",
      html: config.mensajeExito,
      timer: 3500,
      timerProgressBar: true,
      confirmButtonColor: COLOR_BTN_PRIMARIO,
      confirmButtonText: "Aceptar",
    });
    limpiarParametrosEstadoUrl();
  } else if (config.error) {
    swalEntendido("error", "Atención", config.error);
  }

  // 2. Revisión manual de stock
  const formEjecutar = document.querySelector(".form-ejecutar-manual");
  if (formEjecutar) {
    formEjecutar.addEventListener("submit", (e) => {
      e.preventDefault();
      swalConfirmar({
        title: "¿Estás seguro de revisar el inventario?",
        text: "Se analizará el inventario actual y se enviarán correos si existen alertas de stock que no se enviaron por correo.",
        confirmButtonText: "Sí, ejecutar ahora",
        cancelButtonText: "No",
      }).then((result) => {
        if (!result.isConfirmed) return;
        swalCargando("Ejecutando alertas...", "Por favor espera un momento...");
        const formData = new FormData(formEjecutar);
        formData.append("formato", "json");

        fetchJson(
          appUrl("api/almacenes/alertas/ejecutar"),
          { method: "POST", body: formData },
          "Ocurrió un error inesperado al procesar las alertas.",
        )
          .then((data) => {
            if (data.en_curso) {
              Swal.fire({
                icon: "info",
                title: "Proceso en curso",
                text:
                  data.mensaje ||
                  "Ya hay una revisión de alertas en ejecución en este momento. Por favor espera a que finalice.",
                confirmButtonColor: COLOR_BTN_PRIMARIO,
                confirmButtonText: "Entendido",
              });
            } else {
              mostrarResultadoRevisionStock(data);
            }
          })
          .catch((err) =>
            swalError("Error en la ejecución", (err && err.message) || "Ocurrió un error inesperado al procesar las alertas."),
          );
      });
    });
  }

  // 3. Desactivar / Reactivar configuración (delegado)
  document.addEventListener("submit", (e) => {
    const form = e.target.closest && e.target.closest(".form-eliminar");
    if (!form) return;
    e.preventDefault();

    const val = (name, def = "") => form.querySelector(`input[name="${name}"]`)?.value || def;
    const accion = val("accion", "eliminar");
    const artCodigo = val("art_codigo");
    const artNombre = val("art_nombre");
    const categoria = val("categoria");
    const famNombre = val("fam_nombre");
    const tfaNombre = val("tfa_nombre");
    const esGrupoItem = val("id_grupo") !== "";
    const esCategoriaItem = val("es_categoria") === "1" || esPorCategoria;
    const esReactivar = accion === "reactivar";

    let detalleArticulo = artNombre && !esGrupoItem ? `<div class="swal-articulo-nombre">${escapeHtml(artNombre)}</div>` : "";
    if (!esCategoriaItem && !esGrupoItem && (categoria || famNombre || tfaNombre)) {
      detalleArticulo += `<div class="swal-articulo-detalle"><div class="swal-articulo-detalle-fila"><span>Categoría:</span> <strong>${escapeHtml(categoria || "-")}</strong></div><div class="swal-articulo-detalle-fila"><span>Familia:</span> <strong>${escapeHtml(famNombre || "-")}</strong></div><div class="swal-articulo-detalle-fila"><span>Tipo familia:</span> <strong>${escapeHtml(tfaNombre || "-")}</strong></div></div>`;
    }

    const objetoTexto = esGrupoItem ? "el grupo" : esCategoriaItem ? "la categoría" : "el artículo";
    const etiquetaObjetivo = esGrupoItem ? artNombre || artCodigo : artCodigo;
    const mensaje = esReactivar
      ? `¿Deseas volver a habilitar ${objetoTexto} <strong>${escapeHtml(etiquetaObjetivo)}</strong> para el monitoreo de stock?${detalleArticulo}`
      : `¿Estás seguro de desactivar ${objetoTexto} <strong>${escapeHtml(etiquetaObjetivo)}</strong>?${detalleArticulo}`;

    swalConfirmar({
      title: esReactivar ? "¿Reactivar configuración?" : "¿Desactivar configuración?",
      html: mensaje,
      icon: esReactivar ? "question" : "warning",
      confirmButtonText: esReactivar ? "Sí, reactivar" : "Sí, desactivar",
      cancelButtonText: "No",
    }).then((result) => {
      if (!result.isConfirmed) return;
      swalCargando(esReactivar ? "Reactivando..." : "Desactivando...");
      const payloadEstado = Object.fromEntries(new FormData(form).entries());

      fetchJsonRest(
        appUrl("api/almacenes/configuraciones/estado"),
        "PATCH",
        payloadEstado,
        payloadEstado.csrf_token || csrfTokenIndex,
        "No se pudo completar la operación.",
      )
        .then((data) => {
          cargarTablaIndex();
          swalExitoAuto(esReactivar ? "¡Reactivado!" : "¡Desactivado!", data.mensaje, 2400);
        })
        .catch((err) => swalError("Error", (err && err.message) || "No se pudo completar la operación."));
    });
  });

  // 4. Búsqueda con debounce y paginación AJAX
  const inputArticulo = document.getElementById("articulo");
  const formBusqueda = document.querySelector(".busqueda-form");
  const tablaContenedor = document.querySelector(".tabla-contenedor");
  const tarjetasContenedor = document.getElementById("tarjetas-index-movil");
  const tablaCuerpo = document.getElementById("tabla-configuraciones-body");
  const parrafoResultados = document.getElementById("busqueda-resultados");
  const paginacionContenedor = document.getElementById("paginacion-index");
  const btnLimpiarFiltros = document.getElementById("btn-limpiar-filtros");

  let busquedaActual =
    config.busqueda !== undefined && config.busqueda !== null
      ? String(config.busqueda).trim()
      : inputArticulo
        ? inputArticulo.value.trim()
        : "";
  let paginaActual = Number(config.pagina) || 1;
  let porPaginaActual = Number(config.porPagina) || 10;
  let timerBusqueda = null;
  let abortController = null;

  function setParamOpcional(params, clave, valor, incluir) {
    if (incluir) params.set(clave, String(valor));
    else params.delete(clave);
  }

  function sincronizarEnlacesFiltros(q, porPagina) {
    document.querySelectorAll(".menu-filtro a.opcion-filtro").forEach((enlace) => {
      try {
        const u = new URL(enlace.href, window.location.origin);
        setParamOpcional(u.searchParams, "q", q, q !== "");
        setParamOpcional(u.searchParams, "por_pagina", porPagina, porPagina !== 10);
        u.searchParams.delete("pagina");
        const query = u.searchParams.toString();
        enlace.setAttribute("href", appUrl("") + (query ? `?${query}` : ""));
      } catch (_) {}
    });
    const hiddenPorPagina = document.getElementById("hidden-por-pagina");
    if (hiddenPorPagina) hiddenPorPagina.value = String(porPagina);
  }

  function cargarTablaIndex(opciones = {}) {
    if (!tablaCuerpo) return;
    const q = opciones.q !== undefined ? String(opciones.q).trim() : busquedaActual;
    const pagina = opciones.pagina !== undefined ? Math.max(1, Number(opciones.pagina) || 1) : paginaActual;
    const porPagina = opciones.porPagina !== undefined ? Number(opciones.porPagina) || 10 : porPaginaActual;

    const urlNavegador = new URL(window.location.href);
    ["ok", "error", "ajax"].forEach((k) => urlNavegador.searchParams.delete(k));
    setParamOpcional(urlNavegador.searchParams, "q", q, q !== "");
    setParamOpcional(urlNavegador.searchParams, "pagina", pagina, pagina > 1);
    setParamOpcional(urlNavegador.searchParams, "por_pagina", porPagina, porPagina !== 10);

    const urlFetch = new URL(urlNavegador.toString());
    urlFetch.searchParams.set("ajax", "1");

    if (abortController) abortController.abort();
    abortController = new AbortController();
    if (tablaContenedor) tablaContenedor.classList.add("tabla-cargando");
    if (tarjetasContenedor) tarjetasContenedor.classList.add("tabla-cargando");

    fetchJson(urlFetch.toString(), { signal: abortController.signal }, "No se pudo actualizar la tabla.")
      .then((data) => {
        busquedaActual = q;
        paginaActual = Number(data.pagina) || 1;
        porPaginaActual = Number(data.por_pagina) || porPagina;
        setParamOpcional(urlNavegador.searchParams, "pagina", paginaActual, paginaActual > 1);

        if (window.history.replaceState) {
          const searchStr = urlNavegador.searchParams.toString();
          window.history.replaceState({}, document.title, urlNavegador.pathname + (searchStr ? `?${searchStr}` : ""));
        }

        tablaCuerpo.innerHTML = data.tbody_html || "";
        if (tarjetasContenedor && data.tarjetas_html !== undefined) {
          tarjetasContenedor.innerHTML = data.tarjetas_html;
        }
        if (paginacionContenedor && data.paginacion_html !== undefined) paginacionContenedor.innerHTML = data.paginacion_html;
        if (parrafoResultados) {
          const mostrar = Boolean(data.hay_filtros_activos && data.resumen_html);
          parrafoResultados.style.display = mostrar ? "block" : "none";
          parrafoResultados.innerHTML = mostrar ? data.resumen_html : "";
        }
        if (btnLimpiarFiltros) btnLimpiarFiltros.style.display = data.hay_filtros_activos ? "" : "none";
        if (data.pendientes_info) actualizarIndicadoresPendientes(data.pendientes_info);
        if (data.totales) actualizarTarjetasResumen(data.totales);

        sincronizarEnlacesFiltros(q, porPaginaActual);
        if (opciones.scrollTabla) {
          if (tablaContenedor) tablaContenedor.scrollTop = 0;
          if (tarjetasContenedor) tarjetasContenedor.scrollTop = 0;
        }
      })
      .catch((err) => {
        if (err && err.name === "AbortError") return;
        swalError("Error al consultar", (err && err.message) || "No se pudo actualizar el listado.");
      })
      .finally(() => {
        if (tablaContenedor) tablaContenedor.classList.remove("tabla-cargando");
        if (tarjetasContenedor) tarjetasContenedor.classList.remove("tabla-cargando");
      });
  }

  if (inputArticulo && tablaCuerpo) {
    const dispararBusqueda = () => {
      clearTimeout(timerBusqueda);
      const nuevoTermino = inputArticulo.value.trim();
      if (nuevoTermino !== busquedaActual) cargarTablaIndex({ q: nuevoTermino, pagina: 1 });
    };
    if (formBusqueda) {
      formBusqueda.addEventListener("submit", (e) => {
        e.preventDefault();
        dispararBusqueda();
      });
    }
    inputArticulo.addEventListener("input", () => {
      clearTimeout(timerBusqueda);
      timerBusqueda = setTimeout(dispararBusqueda, 300);
    });
    inputArticulo.addEventListener("search", dispararBusqueda);
  }

  if (paginacionContenedor) {
    paginacionContenedor.addEventListener("click", (e) => {
      const enlace = e.target.closest && e.target.closest("a.paginacion-btn[data-pagina]");
      if (!enlace) return;
      e.preventDefault();
      clearTimeout(timerBusqueda);
      cargarTablaIndex({ pagina: Number(enlace.dataset.pagina) || 1, scrollTabla: true });
    });
    paginacionContenedor.addEventListener("change", (e) => {
      if (e.target && e.target.id === "por-pagina-index") {
        clearTimeout(timerBusqueda);
        cargarTablaIndex({ pagina: 1, porPagina: Number(e.target.value) || 10, scrollTabla: true });
      }
    });
  }

  // 5. Modo pantalla completa de la tabla
  const panelTabla = document.getElementById("panel-tabla-index");
  const btnPantallaCompleta = document.getElementById("btn-pantalla-completa");
  const STORAGE_FULLSCREEN_KEY = "index_tabla_fullscreen";

  function establecerPantallaCompletaTabla(activo) {
    if (!panelTabla || !btnPantallaCompleta) return;
    const activar = Boolean(activo);
    panelTabla.classList.toggle("tabla-pantalla-completa", activar);
    document.body.classList.toggle("tabla-fullscreen-abierta", activar);
    btnPantallaCompleta.classList.toggle("activo", activar);
    btnPantallaCompleta.setAttribute("aria-pressed", activar ? "true" : "false");
    const titulo = activar ? "Salir de pantalla completa (Esc)" : "Ver tabla en pantalla completa";
    btnPantallaCompleta.setAttribute("title", titulo);
    btnPantallaCompleta.setAttribute("aria-label", titulo);
    try {
      if (activar) sessionStorage.setItem(STORAGE_FULLSCREEN_KEY, "1");
      else sessionStorage.removeItem(STORAGE_FULLSCREEN_KEY);
    } catch (_) {}
  }

  window.establecerPantallaCompletaTabla = establecerPantallaCompletaTabla;

  const btnRecargarPagina = document.getElementById("btn-recargar-pagina");
  if (btnRecargarPagina) {
    btnRecargarPagina.addEventListener("click", (e) => {
      e.preventDefault();
      window.location.reload();
    });
  }

  // 6. Exportar tabla a Excel (.xlsx)
  const btnExportarExcel = document.getElementById("btn-exportar-excel");
  if (btnExportarExcel) {
    const CLAVES_FILTROS_EXCEL = [
      "disponible", "stock", "correo", "catalogo", "grupo", "pendientes", "categoria", "familia", "tfa", "orden",
    ];

    function ejecutarExportacionExcel(csrfToken, almacenCodigo, aplicarFiltros, urlActual, valorBusqueda) {
      mostrarGuardando("Generando Excel...", "Revisando el stock del almacén y preparando el archivo.");
      const formData = new FormData();
      formData.append("csrf_token", csrfToken);
      formData.append("almacen", almacenCodigo);
      formData.append("formato", "json");

      if (aplicarFiltros) {
        CLAVES_FILTROS_EXCEL.forEach((clave) => {
          const valor = urlActual.searchParams.get(clave);
          if (valor !== null && valor !== "") formData.append(clave, valor);
        });
        if (valorBusqueda !== "") formData.append("q", valorBusqueda);
      }

      fetch(appUrl("api/almacenes/reportes/excel"), {
        method: "POST",
        headers: { "X-Requested-With": "XMLHttpRequest", "X-CSRF-Token": csrfToken },
        body: formData,
      })
        .then(async (response) => {
          const contentType = (response.headers.get("Content-Type") || "").toLowerCase();
          if (!response.ok || contentType.includes("application/json")) {
            let dataError = { error: "No se pudo generar el archivo Excel." };
            try {
              dataError = await response.json();
            } catch (_) {}
            const err = new Error(dataError.error || "No se pudo generar el archivo Excel.");
            err.redirigir = dataError.redirigir || null;
            throw err;
          }
          const blob = await response.blob();
          const matchNombre = (response.headers.get("Content-Disposition") || "").match(/filename="?([^";]+)"?/i);
          return { blob, nombreArchivo: (matchNombre && matchNombre[1] && matchNombre[1].trim()) || "reporte_stock.xlsx" };
        })
        .then(({ blob, nombreArchivo }) => {
          const urlDescarga = URL.createObjectURL(blob);
          const enlace = document.createElement("a");
          enlace.href = urlDescarga;
          enlace.download = nombreArchivo;
          document.body.appendChild(enlace);
          enlace.click();
          enlace.remove();
          setTimeout(() => URL.revokeObjectURL(urlDescarga), 4000);

          Swal.fire({
            icon: "success",
            title: "¡Excel generado correctamente!",
            confirmButtonColor: COLOR_BTN_PRIMARIO,
            confirmButtonText: "Aceptar",
          }).then(() => window.location.reload());
        })
        .catch((err) => {
          swalError(
            "Error al exportar",
            (err && err.message) || "Ocurrió un error inesperado al exportar el reporte.",
          ).then(() => {
            if (err && err.redirigir) window.location.href = appUrl(err.redirigir);
          });
        });
    }

    btnExportarExcel.addEventListener("click", () => {
      const tbody = document.getElementById("tabla-configuraciones-body");
      const tablaEstaVacia = !tbody || tbody.querySelector(".tabla-vacia") !== null || tbody.querySelectorAll("tr").length === 0;
      const csrfToken = btnExportarExcel.dataset.csrf || "";
      const almacenCodigo = btnExportarExcel.dataset.almacen || "";
      const urlActual = new URL(window.location.href);
      const valorBusqueda = inputArticulo
        ? inputArticulo.value.trim()
        : (urlActual.searchParams.get("q") || "").trim();
      const hayFiltrosDetectados =
        valorBusqueda !== "" ||
        CLAVES_FILTROS_EXCEL.some((clave) => (urlActual.searchParams.get(clave) || "").trim() !== "");

      if (tablaEstaVacia && !hayFiltrosDetectados) {
        swalEntendido("warning", "Tabla vacía", "No hay registros en la tabla para exportar a Excel.");
        return;
      }

      if (hayFiltrosDetectados) {
        swalConfirmar({
          title: "¿Cómo deseas exportar a Excel?",
          text: "Se detectaron filtros activos. Antes de generar el Excel se revisará el stock del almacén. ¿Deseas exportar solo con los filtros aplicados o exportar todos los registros?",
          showDenyButton: true,
          denyButtonColor: "#334155",
          confirmButtonText: "Con filtros aplicados",
          denyButtonText: "Exportar todo",
          customClass: { confirmButton: "btn-swal-excel" },
        }).then((result) => {
          if (result.isConfirmed) {
            if (tablaEstaVacia) {
              swalEntendido("warning", "Tabla vacía", "No hay registros que coincidan con los filtros aplicados para exportar.");
              return;
            }
            ejecutarExportacionExcel(csrfToken, almacenCodigo, true, urlActual, valorBusqueda);
          } else if (result.isDenied) {
            ejecutarExportacionExcel(csrfToken, almacenCodigo, false, urlActual, valorBusqueda);
          }
        });
        return;
      }

      swalConfirmar({
        title: "¿Exportar tabla a Excel?",
        text: "Antes de generar el archivo Excel se revisará el stock actual del almacén y se exportarán todos los registros.",
        confirmButtonText: "Sí, exportar",
        customClass: { confirmButton: "btn-swal-excel" },
      }).then((result) => {
        if (result.isConfirmed) ejecutarExportacionExcel(csrfToken, almacenCodigo, false, urlActual, valorBusqueda);
      });
    });
  }

  // 7. Modal de desglose de artículos por categoría (modo Materia Prima)
  function abrirModalDesgloseCategoria(linCodigo, linNombre, almacenParam) {
    if (typeof Swal === "undefined") return;
    let controlador = null;
    const tituloModal = linNombre
      ? `Artículos de ${escapeHtml(linNombre)} (${escapeHtml(linCodigo)})`
      : `Artículos de la categoría ${escapeHtml(linCodigo)}`;

    Swal.fire({
      title: tituloModal,
      html: `<div class="desglose-modal">${construirHtmlPanelDesglose("swal-desglose", "Cargando artículos de la categoría...")}</div>`,
      width: "min(1380px, 96vw)",
      customClass: { popup: "swal-catalogo-ancho" },
      showConfirmButton: false,
      showCloseButton: true,
      didClose: () => {
        if (controlador) {
          controlador.cancelar();
          controlador = null;
        }
      },
      didOpen: () => {
        controlador = crearControladorDesgloseCategoria("swal-desglose", {
          soloActivos: true,
          soloConStockInicial: true,
        });
        controlador.cargar(linCodigo, almacenParam || almCodigoActivo || "");
      },
    });
  }

  document.addEventListener("click", (e) => {
    const btnDesglose = e.target.closest && e.target.closest(".js-ver-desglose");
    if (!btnDesglose || !btnDesglose.dataset.codigo) return;
    abrirModalDesgloseCategoria(
      btnDesglose.dataset.codigo,
      btnDesglose.dataset.nombre || "",
      btnDesglose.dataset.almacen || almCodigoActivo || "",
    );
  });

  // 7B. Modal unificado de Crear y Editar configuración
  if (typeof window.iniciarModalConfiguracionIndex === "function") {
    window.iniciarModalConfiguracionIndex({ almCodigoActivo, csrfTokenIndex, cargarTablaIndex });
  }

  // 8. Gestión de Grupos, pendientes y desglose de grupo
  if (esPorCategoria) {
    const abrirModalGrupo =
      typeof window.crearAbrirModalGrupoIndex === "function"
        ? window.crearAbrirModalGrupoIndex({ almCodigoActivo, csrfTokenIndex })
        : () => {};
    if (typeof window.iniciarModalesCategoriaIndex === "function") {
      window.iniciarModalesCategoriaIndex({
        almCodigoActivo,
        csrfTokenIndex,
        actualizarIndicadoresPendientes,
        enviarPeticionEstadoArticulos,
        cargarTablaIndex,
        abrirModalGrupo,
      });
    }
  }

  if (btnPantallaCompleta && panelTabla && tablaContenedor) {
    btnPantallaCompleta.addEventListener("click", () => {
      establecerPantallaCompletaTabla(!panelTabla.classList.contains("tabla-pantalla-completa"));
    });

    document.addEventListener("click", (e) => {
      const enlace = e.target.closest && e.target.closest("a[href]");
      if (!enlace) return;
      const href = enlace.getAttribute("href") || "";
      if (href && !href.startsWith("?") && !href.startsWith("#") && (href.includes("almacenes") || href.includes("modulos") || href.includes("logout"))) {
        try {
          sessionStorage.removeItem(STORAGE_FULLSCREEN_KEY);
        } catch (_) {}
      }
    });

    try {
      if (sessionStorage.getItem(STORAGE_FULLSCREEN_KEY) === "1") establecerPantallaCompletaTabla(true);
    } catch (_) {}
  }
}

window.iniciarIndex = iniciarIndex;
