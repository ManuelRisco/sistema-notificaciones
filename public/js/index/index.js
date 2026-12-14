// JavaScript para la página principal de monitoreo (index.php)

/**
 * Manejo del menú desplegable para filtros de columnas en los encabezados de tabla.
 * Se expone globalmente para permitir el onclick inline de los botones.
 *
 * @param {Event} e
 * @param {string} menuId ID del menú flotante
 */
function toggleMenuFiltro(e, menuId) {
  e.stopPropagation();
  const menu = document.getElementById(menuId);
  if (!menu) return;

  const estaAbierto = menu.classList.contains("menu-abierto");

  // Cerrar cualquier otro menú de filtro abierto
  document.querySelectorAll(".menu-filtro").forEach(function (m) {
    m.classList.remove("menu-abierto");
    const th = m.closest(".th-filtrable");
    if (th) th.classList.remove("th-menu-activo");
  });

  if (!estaAbierto) {
    menu.classList.add("menu-abierto");
    const thActual = menu.closest(".th-filtrable");
    if (thActual) thActual.classList.add("th-menu-activo");
  }
}

// Exponer en el objeto global window
window.toggleMenuFiltro = toggleMenuFiltro;

// Cerrar menús al hacer clic fuera de los encabezados filtrables
document.addEventListener("click", function (e) {
  if (!e.target.closest(".th-filtrable")) {
    document.querySelectorAll(".menu-filtro").forEach(function (m) {
      m.classList.remove("menu-abierto");
      const th = m.closest(".th-filtrable");
      if (th) th.classList.remove("th-menu-activo");
    });
  }
});

// Cerrar menús o salir de pantalla completa con la tecla Escape (priorizando SweetAlert y menús abiertos)
document.addEventListener("keydown", function (e) {
  if (e.key !== "Escape") return;

  const menusAbiertos = document.querySelectorAll(".menu-filtro.menu-abierto");
  if (menusAbiertos.length > 0) {
    menusAbiertos.forEach(function (m) {
      m.classList.remove("menu-abierto");
      const th = m.closest(".th-filtrable");
      if (th) th.classList.remove("th-menu-activo");
    });
    return;
  }

  const swalAbierto =
    typeof Swal !== "undefined" &&
    typeof Swal.isVisible === "function" &&
    Swal.isVisible();
  if (
    !swalAbierto &&
    typeof window.establecerPantallaCompletaTabla === "function"
  ) {
    const panelTabla = document.getElementById("panel-tabla-index");
    if (
      panelTabla &&
      panelTabla.classList.contains("tabla-pantalla-completa")
    ) {
      window.establecerPantallaCompletaTabla(false);
    }
  }
});

/**
 * Limpia parámetros de estado (?ok / ?error) de la URL actual tras mostrar la notificación.
 */
function limpiarParametrosEstadoUrl() {
  if (!window.history.replaceState) {
    return;
  }
  const url = new URL(window.location);
  url.searchParams.delete("ok");
  url.searchParams.delete("error");
  window.history.replaceState(
    {},
    document.title,
    url.pathname + (url.search ? url.search : ""),
  );
}

/**
 * Muestra el modal de resultado tras ejecutar la revisión manual de stock,
 * indicando de forma simple si el correo se envió correctamente o si hubo un error.
 *
 * @param {Object} data Respuesta JSON de ejecutar_manual.php
 */
function mostrarResultadoRevisionStock(data) {
  const estadoCorreo = data.estado_correo || "ninguno";
  const nuevosPendientes = Number(data.articulos_nuevos_pendientes) || 0;

  let bannerNuevosHtml = "";
  if (nuevosPendientes > 0) {
    const textoPendientes =
      nuevosPendientes === 1
        ? "Se detectó 1 artículo nuevo en categorías."
        : `Se detectaron ${nuevosPendientes} artículos nuevos en categorías.`;
    bannerNuevosHtml = `
      <div class="swal-correo-banner swal-correo-banner--pendientes" style="margin-top:10px;">
          <span>${escapeHtml(textoPendientes)}</span>
      </div>
    `;
  }

  if (estadoCorreo !== "enviado" && estadoCorreo !== "error") {
    Swal.fire({
      icon: nuevosPendientes > 0 ? "info" : "success",
      title: "¡Stock revisado correctamente!",
      html: bannerNuevosHtml !== "" ? bannerNuevosHtml : undefined,
      confirmButtonColor: COLOR_BTN_PRIMARIO,
      confirmButtonText: "Aceptar",
    }).then(() => {
      window.location.reload();
    });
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

  const claseBanner = esError
    ? "swal-correo-banner--error"
    : "swal-correo-banner--exito";

  Swal.fire({
    icon: esError ? "warning" : "success",
    title: esError ? "Stock revisado" : "¡Stock revisado correctamente!",
    html: `
            <div class="swal-correo-banner ${claseBanner}">
                <span class="swal-correo-banner-icono">${svgIcono}</span>
                <span>${escapeHtml(mensajeBanner)}</span>
            </div>
            ${bannerNuevosHtml}
        `,
    confirmButtonColor: COLOR_BTN_PRIMARIO,
    confirmButtonText: "Aceptar",
  }).then(() => {
    window.location.reload();
  });
}

/**
 * Inicializa los eventos, modales y búsqueda de index.php.
 *
 * @param {Object} [config]
 * @param {string|null} [config.mensajeExito]
 * @param {string|null} [config.mensajeAdvertencia]
 * @param {string|null} [config.error]
 * @param {boolean} [config.hayFiltrosActivos]
 * @param {number} [config.totalRegistros]
 */
function iniciarIndex(config = {}) {
  const esPorCategoria = Boolean(config.esPorCategoria);
  const almCodigoActivo = config.almCodigo ? String(config.almCodigo) : "";
  const csrfTokenIndex = config.csrfToken ? String(config.csrfToken) : "";

  function actualizarIndicadoresPendientes(pendientesInfo) {
    if (
      !esPorCategoria ||
      !pendientesInfo ||
      typeof pendientesInfo !== "object"
    ) {
      return;
    }
    const total =
      Number(pendientesInfo.total !== undefined ? pendientesInfo.total : 0) ||
      0;

    const resSepEl = document.getElementById("resumen-sep-pendientes");
    const resGrupoEl = document.getElementById("resumen-grupo-pendientes");
    const resCountEl = document.getElementById("resumen-pendientes-count");
    if (resSepEl) resSepEl.style.display = total > 0 ? "" : "none";
    if (resGrupoEl) resGrupoEl.style.display = total > 0 ? "" : "none";
    if (resCountEl) resCountEl.textContent = String(total);
  }

  function actualizarTarjetasResumen(totales) {
    if (!totales || typeof totales !== "object") return;
    const pares = [
      ["resumen-total-count", totales.total],
      ["resumen-disp-count", totales.disponibles],
      ["resumen-nodisp-count", totales.no_disponibles],
      ["resumen-constock-count", totales.con_stock],
      ["resumen-sinstock-count", totales.sin_stock],
      ["resumen-correo-count", totales.correo_enviado],
      ["resumen-noencontrados-count", totales.no_encontrados],
    ];
    pares.forEach(([id, val]) => {
      const el = document.getElementById(id);
      if (el && val !== undefined) el.textContent = String(Number(val) || 0);
    });
    const grpCat = document.getElementById("resumen-grupo-catalogo");
    if (grpCat && totales.no_encontrados !== undefined) {
      grpCat.style.display = Number(totales.no_encontrados) > 0 ? "" : "none";
    }
  }

  function enviarPeticionEstadoArticulos(formData) {
    return fetchJson(
      appUrl("api/gestionar_articulos_categoria.php"),
      { method: "POST", body: formData },
      "No se pudo actualizar el estado del artículo.",
    );
  }

  function confirmarYGuardarSeleccionArticulos(opts) {
    if (typeof Swal === "undefined") return;
    const seleccion = Array.isArray(opts.seleccion) ? opts.seleccion : [];
    const almDestino = String(opts.almCodigo || almCodigoActivo || "").trim();
    const alReabrir =
      typeof opts.alReabrir === "function" ? opts.alReabrir : null;

    if (seleccion.length === 0) return;

    const cantActivos = seleccion.filter(
      (it) => String(it.estado || "").toUpperCase() === "ACTIVO",
    ).length;
    const cantExcluidos = seleccion.length - cantActivos;

    const titulo = opts.titulo || "¿Guardar selección de artículos?";
    const texto = `Se contarán ${cantActivos} ${cantActivos === 1 ? "artículo" : "artículos"} (ACTIVO) y quedarán excluidos ${cantExcluidos} ${cantExcluidos === 1 ? "artículo" : "artículos"} (EXCLUIDO) del cálculo de stock mínimo.`;

    swalConfirmar({
      title: titulo,
      text: texto,
      confirmButtonColor: "#16a34a",
      confirmButtonText: "Sí, guardar selección",
    }).then(async (res) => {
      if (!res.isConfirmed) {
        if (alReabrir) alReabrir(null);
        return;
      }

      swalCargando("Guardando selección...");

      try {
        const fd = new FormData();
        fd.append("csrf_token", csrfTokenIndex);
        fd.append("accion", "guardar_seleccion");
        fd.append("almacen", almDestino);
        fd.append("seleccion", JSON.stringify(seleccion));

        const data = await enviarPeticionEstadoArticulos(fd);
        if (data.conteos) {
          actualizarIndicadoresPendientes(data.conteos);
        }
        cargarTablaIndex();
        if (alReabrir) {
          alReabrir(data);
        } else {
          swalExitoAuto(
            "Selección guardada",
            data.mensaje || "La selección de artículos fue guardada.",
            2000,
          );
        }
      } catch (err) {
        swalError(
          "Error al guardar selección",
          (err && err.message) || "No se pudo guardar la selección.",
        ).then(() => {
          if (alReabrir) alReabrir(null);
        });
      }
    });
  }

  // 1. Mostrar modales para mensajes de sesión o URL (sin alertas estáticas en HTML)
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

  // 2. Control animado para "Revisar Stock" (con modal de progreso según tiempo de respuesta)
  const formEjecutar = document.querySelector(".form-ejecutar-manual");
  if (formEjecutar) {
    formEjecutar.addEventListener("submit", function (e) {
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
          appUrl("api/ejecutar_manual.php"),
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
          .catch((err) => {
            swalError(
              "Error en la ejecución",
              (err && err.message) ||
                "Ocurrió un error inesperado al procesar las alertas.",
            );
          });
      });
    });
  }

  // 3. Control animado para botones "Desactivar" y "Reactivar" (delegado para soportar paginación AJAX)
  document.addEventListener("submit", function (e) {
    const form = e.target.closest ? e.target.closest(".form-eliminar") : null;
    if (!form) return;

    e.preventDefault();

    const accion =
      form.querySelector('input[name="accion"]')?.value || "eliminar";
    const artCodigo =
      form.querySelector('input[name="art_codigo"]')?.value || "";
    const artNombre =
      form.querySelector('input[name="art_nombre"]')?.value || "";
    const categoria =
      form.querySelector('input[name="categoria"]')?.value || "";
    const famNombre =
      form.querySelector('input[name="fam_nombre"]')?.value || "";
    const tfaNombre =
      form.querySelector('input[name="tfa_nombre"]')?.value || "";
    const idGrupoItem =
      form.querySelector('input[name="id_grupo"]')?.value || "";
    const esGrupoItem = idGrupoItem !== "";
    const esCategoriaItem =
      form.querySelector('input[name="es_categoria"]')?.value === "1" ||
      esPorCategoria;
    const esReactivar = accion === "reactivar";

    let detalleArticulo = "";
    if (artNombre && !esGrupoItem) {
      detalleArticulo += `<div class="swal-articulo-nombre">${escapeHtml(artNombre)}</div>`;
    }

    if (
      !esCategoriaItem &&
      !esGrupoItem &&
      (categoria || famNombre || tfaNombre)
    ) {
      detalleArticulo += `
                <div class="swal-articulo-detalle">
                    <div class="swal-articulo-detalle-fila"><span>Categoría:</span> <strong>${escapeHtml(categoria || "-")}</strong></div>
                    <div class="swal-articulo-detalle-fila"><span>Familia:</span> <strong>${escapeHtml(famNombre || "-")}</strong></div>
                    <div class="swal-articulo-detalle-fila"><span>Tipo familia:</span> <strong>${escapeHtml(tfaNombre || "-")}</strong></div>
                </div>
            `;
    }

    const objetoTexto = esGrupoItem
      ? "el grupo"
      : esCategoriaItem
        ? "la categoría"
        : "el artículo";
    const etiquetaObjetivo = esGrupoItem ? artNombre || artCodigo : artCodigo;
    const titulo = esReactivar
      ? "¿Reactivar configuración?"
      : "¿Desactivar configuración?";
    const mensaje = esReactivar
      ? `¿Deseas volver a habilitar ${objetoTexto} <strong>${escapeHtml(etiquetaObjetivo)}</strong> para el monitoreo de stock?${detalleArticulo}`
      : `¿Estás seguro de desactivar ${objetoTexto} <strong>${escapeHtml(etiquetaObjetivo)}</strong>?${detalleArticulo}`;
    const icono = esReactivar ? "question" : "warning";
    const textoConfirmar = esReactivar ? "Sí, reactivar" : "Sí, desactivar";

    swalConfirmar({
      title: titulo,
      html: mensaje,
      icon: icono,
      confirmButtonText: textoConfirmar,
      cancelButtonText: "No",
    }).then((result) => {
      if (!result.isConfirmed) return;

      swalCargando(esReactivar ? "Reactivando..." : "Desactivando...");

      const formData = new FormData(form);
      formData.append("formato", "json");

      fetchJson(
        appUrl("api/cambiar_estado.php"),
        { method: "POST", body: formData },
        "No se pudo completar la operación.",
      )
        .then((data) => {
          cargarTablaIndex();
          swalExitoAuto(
            esReactivar ? "¡Reactivado!" : "¡Desactivado!",
            data.mensaje,
            2400,
          );
        })
        .catch((err) => {
          swalError(
            "Error",
            (err && err.message) || "No se pudo completar la operación.",
          );
        });
    });
  });

  // 4. Búsqueda de artículos en BD con timer de 300ms y paginación AJAX en index
  const inputArticulo = document.getElementById("articulo");
  const formBusqueda = document.querySelector(".busqueda-form");
  const tablaContenedor = document.querySelector(".tabla-contenedor");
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

  function sincronizarEnlacesFiltros(q, porPagina) {
    document
      .querySelectorAll(".menu-filtro a.opcion-filtro")
      .forEach((enlace) => {
        try {
          const urlEnlace = new URL(enlace.href, window.location.origin);
          if (q !== "") {
            urlEnlace.searchParams.set("q", q);
          } else {
            urlEnlace.searchParams.delete("q");
          }
          if (porPagina !== 10) {
            urlEnlace.searchParams.set("por_pagina", String(porPagina));
          } else {
            urlEnlace.searchParams.delete("por_pagina");
          }
          urlEnlace.searchParams.delete("pagina");
          const query = urlEnlace.searchParams.toString();
          enlace.setAttribute("href", appUrl("") + (query ? `?${query}` : ""));
        } catch (_) {}
      });

    const hiddenPorPagina = document.getElementById("hidden-por-pagina");
    if (hiddenPorPagina) {
      hiddenPorPagina.value = String(porPagina);
    }
  }

  function cargarTablaIndex(opciones = {}) {
    if (!tablaCuerpo) return;

    const q =
      opciones.q !== undefined ? String(opciones.q).trim() : busquedaActual;
    const pagina =
      opciones.pagina !== undefined
        ? Math.max(1, Number(opciones.pagina) || 1)
        : paginaActual;
    const porPagina =
      opciones.porPagina !== undefined
        ? Number(opciones.porPagina) || 10
        : porPaginaActual;

    const urlNavegador = new URL(window.location.href);
    urlNavegador.searchParams.delete("ok");
    urlNavegador.searchParams.delete("error");
    urlNavegador.searchParams.delete("ajax");

    if (q !== "") {
      urlNavegador.searchParams.set("q", q);
    } else {
      urlNavegador.searchParams.delete("q");
    }

    if (pagina > 1) {
      urlNavegador.searchParams.set("pagina", String(pagina));
    } else {
      urlNavegador.searchParams.delete("pagina");
    }

    if (porPagina !== 10) {
      urlNavegador.searchParams.set("por_pagina", String(porPagina));
    } else {
      urlNavegador.searchParams.delete("por_pagina");
    }

    const urlFetch = new URL(urlNavegador.toString());
    urlFetch.searchParams.set("ajax", "1");

    if (abortController) {
      abortController.abort();
    }
    abortController = new AbortController();

    if (tablaContenedor) {
      tablaContenedor.classList.add("tabla-cargando");
    }

    fetchJson(
      urlFetch.toString(),
      { signal: abortController.signal },
      "No se pudo actualizar la tabla.",
    )
      .then((data) => {
        busquedaActual = q;
        paginaActual = Number(data.pagina) || 1;
        porPaginaActual = Number(data.por_pagina) || porPagina;

        if (paginaActual > 1) {
          urlNavegador.searchParams.set("pagina", String(paginaActual));
        } else {
          urlNavegador.searchParams.delete("pagina");
        }

        if (window.history.replaceState) {
          const searchStr = urlNavegador.searchParams.toString();
          window.history.replaceState(
            {},
            document.title,
            urlNavegador.pathname + (searchStr ? `?${searchStr}` : ""),
          );
        }

        tablaCuerpo.innerHTML = data.tbody_html || "";

        if (paginacionContenedor && data.paginacion_html !== undefined) {
          paginacionContenedor.innerHTML = data.paginacion_html;
        }

        if (parrafoResultados) {
          if (data.hay_filtros_activos && data.resumen_html) {
            parrafoResultados.style.display = "block";
            parrafoResultados.innerHTML = data.resumen_html;
          } else {
            parrafoResultados.style.display = "none";
            parrafoResultados.innerHTML = "";
          }
        }

        if (btnLimpiarFiltros) {
          btnLimpiarFiltros.style.display = data.hay_filtros_activos
            ? ""
            : "none";
        }

        if (data.pendientes_info) {
          actualizarIndicadoresPendientes(data.pendientes_info);
        }

        if (data.totales) {
          actualizarTarjetasResumen(data.totales);
        }

        sincronizarEnlacesFiltros(q, porPaginaActual);

        if (opciones.scrollTabla && tablaContenedor) {
          tablaContenedor.scrollTop = 0;
        }
      })
      .catch((err) => {
        if (err && err.name === "AbortError") {
          return;
        }
        swalError(
          "Error al consultar",
          (err && err.message) || "No se pudo actualizar el listado.",
        );
      })
      .finally(() => {
        if (tablaContenedor) {
          tablaContenedor.classList.remove("tabla-cargando");
        }
      });
  }

  if (inputArticulo && tablaCuerpo) {
    if (formBusqueda) {
      formBusqueda.addEventListener("submit", function (e) {
        e.preventDefault();
        clearTimeout(timerBusqueda);
        const nuevoTermino = inputArticulo.value.trim();
        if (nuevoTermino !== busquedaActual) {
          cargarTablaIndex({ q: nuevoTermino, pagina: 1 });
        }
      });
    }

    inputArticulo.addEventListener("input", function () {
      clearTimeout(timerBusqueda);
      timerBusqueda = setTimeout(() => {
        const nuevoTermino = inputArticulo.value.trim();
        if (nuevoTermino === busquedaActual) {
          return;
        }
        cargarTablaIndex({ q: nuevoTermino, pagina: 1 });
      }, 300);
    });

    inputArticulo.addEventListener("search", function () {
      clearTimeout(timerBusqueda);
      const nuevoTermino = inputArticulo.value.trim();
      if (nuevoTermino !== busquedaActual) {
        cargarTablaIndex({ q: nuevoTermino, pagina: 1 });
      }
    });
  }

  if (paginacionContenedor) {
    paginacionContenedor.addEventListener("click", function (e) {
      const enlace = e.target.closest
        ? e.target.closest("a.paginacion-btn[data-pagina]")
        : null;
      if (!enlace) return;
      e.preventDefault();
      clearTimeout(timerBusqueda);
      const nuevaPagina = Number(enlace.dataset.pagina) || 1;
      cargarTablaIndex({ pagina: nuevaPagina, scrollTabla: true });
    });

    paginacionContenedor.addEventListener("change", function (e) {
      if (e.target && e.target.id === "por-pagina-index") {
        clearTimeout(timerBusqueda);
        const nuevoTam = Number(e.target.value) || 10;
        cargarTablaIndex({ pagina: 1, porPagina: nuevoTam, scrollTabla: true });
      }
    });
  }

  // 5. Modo pantalla completa para el panel de búsqueda, tabla y paginación
  const panelTabla = document.getElementById("panel-tabla-index");
  const btnPantallaCompleta = document.getElementById("btn-pantalla-completa");
  const STORAGE_FULLSCREEN_KEY = "index_tabla_fullscreen";

  function establecerPantallaCompletaTabla(activo) {
    if (!panelTabla || !btnPantallaCompleta) return;

    const activar = Boolean(activo);
    panelTabla.classList.toggle("tabla-pantalla-completa", activar);
    document.body.classList.toggle("tabla-fullscreen-abierta", activar);
    btnPantallaCompleta.classList.toggle("activo", activar);
    btnPantallaCompleta.setAttribute(
      "aria-pressed",
      activar ? "true" : "false",
    );
    const tituloFullscreen = activar
      ? "Salir de pantalla completa (Esc)"
      : "Ver tabla en pantalla completa";
    btnPantallaCompleta.setAttribute("title", tituloFullscreen);
    btnPantallaCompleta.setAttribute("aria-label", tituloFullscreen);

    try {
      if (activar) {
        sessionStorage.setItem(STORAGE_FULLSCREEN_KEY, "1");
      } else {
        sessionStorage.removeItem(STORAGE_FULLSCREEN_KEY);
      }
    } catch (_) {}
  }

  window.establecerPantallaCompletaTabla = establecerPantallaCompletaTabla;

  const btnRecargarPagina = document.getElementById("btn-recargar-pagina");
  if (btnRecargarPagina) {
    btnRecargarPagina.addEventListener("click", function (e) {
      e.preventDefault();
      window.location.reload();
    });
  }

  // 6. Exportar tabla completa (o con filtros activos) y hora de exportación a Excel (.xlsx)
  //    revisando primero el stock actualizado del almacén correspondiente.
  const btnExportarExcel = document.getElementById("btn-exportar-excel");
  if (btnExportarExcel) {
    const CLAVES_FILTROS_EXCEL = [
      "disponible",
      "stock",
      "correo",
      "catalogo",
      "grupo",
      "pendientes",
      "categoria",
      "familia",
      "tfa",
      "orden",
    ];

    function ejecutarExportacionExcel(
      csrfToken,
      almacenCodigo,
      aplicarFiltros,
      urlActual,
      valorBusqueda,
    ) {
      mostrarGuardando(
        "Generando Excel...",
        "Revisando el stock del almacén y preparando el archivo.",
      );

      const formData = new FormData();
      formData.append("csrf_token", csrfToken);
      formData.append("almacen", almacenCodigo);
      formData.append("formato", "json");

      if (aplicarFiltros) {
        CLAVES_FILTROS_EXCEL.forEach((clave) => {
          const valor = urlActual.searchParams.get(clave);
          if (valor !== null && valor !== "") {
            formData.append(clave, valor);
          }
        });

        if (valorBusqueda !== "") {
          formData.append("q", valorBusqueda);
        }
      }

      fetch(appUrl("api/exportar_excel.php"), {
        method: "POST",
        headers: {
          "X-Requested-With": "XMLHttpRequest",
        },
        body: formData,
      })
        .then(async (response) => {
          const contentType = (
            response.headers.get("Content-Type") || ""
          ).toLowerCase();

          if (!response.ok || contentType.includes("application/json")) {
            let dataError = { error: "No se pudo generar el archivo Excel." };
            try {
              dataError = await response.json();
            } catch (_) {}
            const err = new Error(
              dataError.error || "No se pudo generar el archivo Excel.",
            );
            err.redirigir = dataError.redirigir || null;
            throw err;
          }

          const blob = await response.blob();
          const disposition = response.headers.get("Content-Disposition") || "";
          let nombreArchivo = "reporte_stock.xlsx";
          const matchNombre = disposition.match(/filename="?([^";]+)"?/i);
          if (matchNombre && matchNombre[1]) {
            nombreArchivo = matchNombre[1].trim();
          }

          return { blob, nombreArchivo };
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
          }).then(() => {
            window.location.reload();
          });
        })
        .catch((err) => {
          swalError(
            "Error al exportar",
            (err && err.message) ||
              "Ocurrió un error inesperado al exportar el reporte.",
          ).then(() => {
            if (err && err.redirigir) {
              window.location.href = appUrl(err.redirigir);
            }
          });
        });
    }

    btnExportarExcel.addEventListener("click", function () {
      const tbody = document.getElementById("tabla-configuraciones-body");
      const tablaEstaVacia =
        !tbody ||
        tbody.querySelector(".tabla-vacia") !== null ||
        tbody.querySelectorAll("tr").length === 0;

      const csrfToken = btnExportarExcel.dataset.csrf || "";
      const almacenCodigo = btnExportarExcel.dataset.almacen || "";
      const urlActual = new URL(window.location.href);
      const valorBusqueda = inputArticulo
        ? inputArticulo.value.trim()
        : (urlActual.searchParams.get("q") || "").trim();

      const hayFiltrosDetectados =
        valorBusqueda !== "" ||
        CLAVES_FILTROS_EXCEL.some((clave) => {
          const valor = urlActual.searchParams.get(clave);
          return valor !== null && valor.trim() !== "";
        });

      if (tablaEstaVacia && !hayFiltrosDetectados) {
        swalEntendido(
          "warning",
          "Tabla vacía",
          "No hay registros en la tabla para exportar a Excel.",
        );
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
          customClass: {
            confirmButton: "btn-swal-excel",
          },
        }).then((result) => {
          if (result.isConfirmed) {
            if (tablaEstaVacia) {
              swalEntendido(
                "warning",
                "Tabla vacía",
                "No hay registros que coincidan con los filtros aplicados para exportar.",
              );
              return;
            }
            ejecutarExportacionExcel(
              csrfToken,
              almacenCodigo,
              true,
              urlActual,
              valorBusqueda,
            );
          } else if (result.isDenied) {
            ejecutarExportacionExcel(
              csrfToken,
              almacenCodigo,
              false,
              urlActual,
              valorBusqueda,
            );
          }
        });
        return;
      }

      swalConfirmar({
        title: "¿Exportar tabla a Excel?",
        text: "Antes de generar el archivo Excel se revisará el stock actual del almacén y se exportarán todos los registros.",
        confirmButtonText: "Sí, exportar",
        customClass: {
          confirmButton: "btn-swal-excel",
        },
      }).then((result) => {
        if (result.isConfirmed) {
          ejecutarExportacionExcel(
            csrfToken,
            almacenCodigo,
            false,
            urlActual,
            valorBusqueda,
          );
        }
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
        });
        controlador.cargar(linCodigo, almacenParam || almCodigoActivo || "");
      },
    });
  }

  document.addEventListener("click", function (e) {
    const btnDesglose = e.target.closest
      ? e.target.closest(".js-ver-desglose")
      : null;
    if (!btnDesglose) return;

    const linCodigo = btnDesglose.dataset.codigo || "";
    const linNombre = btnDesglose.dataset.nombre || "";
    const almBtn = btnDesglose.dataset.almacen || almCodigoActivo || "";
    if (linCodigo) {
      abrirModalDesgloseCategoria(linCodigo, linNombre, almBtn);
    }
  });

  // 7B. Modal unificado de Crear y Editar configuración (artículos y categorías)
  if (typeof window.iniciarModalConfiguracionIndex === "function") {
    window.iniciarModalConfiguracionIndex({
      almCodigoActivo,
      esPorCategoria,
      csrfTokenIndex,
      cargarTablaIndex,
    });
  }

  // 8. Gestión completa de Grupos (Crear, Editar, Asignar rápido y Desglose por categoría)
  if (esPorCategoria) {
    const ctxCat = {
      almCodigoActivo,
      csrfTokenIndex,
      actualizarIndicadoresPendientes,
      enviarPeticionEstadoArticulos,
      confirmarYGuardarSeleccionArticulos,
      cargarTablaIndex,
    };
    const abrirModalGrupo =
      typeof window.crearAbrirModalGrupoIndex === "function"
        ? window.crearAbrirModalGrupoIndex(ctxCat)
        : () => {};
    if (typeof window.iniciarModalesCategoriaIndex === "function") {
      window.iniciarModalesCategoriaIndex({ ...ctxCat, abrirModalGrupo });
    }
  }

  if (btnPantallaCompleta && panelTabla && tablaContenedor) {
    btnPantallaCompleta.addEventListener("click", function () {
      const estaActiva = panelTabla.classList.contains(
        "tabla-pantalla-completa",
      );
      establecerPantallaCompletaTabla(!estaActiva);
    });

    // Al salir hacia otras vistas (Editar, Crear, Cambiar almacén, Logout), restaurar vista normal
    document.addEventListener("click", function (e) {
      const enlace = e.target.closest ? e.target.closest("a[href]") : null;
      if (!enlace) return;
      const href = enlace.getAttribute("href") || "";
      if (
        href &&
        !href.startsWith("?") &&
        !href.startsWith("#") &&
        (href.includes("almacenes") || href.includes("logout"))
      ) {
        try {
          sessionStorage.removeItem(STORAGE_FULLSCREEN_KEY);
        } catch (_) {}
      }
    });

    try {
      if (sessionStorage.getItem(STORAGE_FULLSCREEN_KEY) === "1") {
        establecerPantallaCompletaTabla(true);
      }
    } catch (_) {}
  }
}

window.iniciarIndex = iniciarIndex;

