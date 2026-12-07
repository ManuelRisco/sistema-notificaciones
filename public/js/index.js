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

    const bannerEl = document.getElementById("banner-pendientes-articulos");
    const bannerTituloEl = document.getElementById("banner-pendientes-titulo");
    if (bannerEl) {
      bannerEl.style.display = total > 0 ? "" : "none";
    }
    if (bannerTituloEl) {
      bannerTituloEl.textContent =
        total === 1
          ? "Hay 1 artículo nuevo pendiente de revisión"
          : `Hay ${total} artículos nuevos pendientes de revisión`;
    }

    const resSepEl = document.getElementById("resumen-sep-pendientes");
    const resGrupoEl = document.getElementById("resumen-grupo-pendientes");
    const resCountEl = document.getElementById("resumen-pendientes-count");
    if (resSepEl) resSepEl.style.display = total > 0 ? "" : "none";
    if (resGrupoEl) resGrupoEl.style.display = total > 0 ? "" : "none";
    if (resCountEl) resCountEl.textContent = String(total);
  }

  async function enviarPeticionEstadoArticulos(formData) {
    const res = await fetch("gestionar_articulos_categoria.php", {
      method: "POST",
      body: formData,
      headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
      },
    });
    const data = await res.json();
    if (!res.ok || !data || !data.exito) {
      throw new Error(
        (data && data.error) || "No se pudo actualizar el estado del artículo.",
      );
    }
    return data;
  }

  function confirmarYCambiarEstadoArticulo(opts) {
    if (typeof Swal === "undefined") return;
    const linCodigo = String(opts.linCodigo || "").trim();
    const artCodigo = String(opts.artCodigo || "").trim();
    const artNombre = String(opts.artNombre || "").trim();
    const nuevoEstado = String(opts.nuevoEstado || "")
      .trim()
      .toUpperCase();
    const estadoActual = String(opts.estadoActual || "")
      .trim()
      .toUpperCase();
    const almDestino = String(opts.almCodigo || almCodigoActivo || "").trim();
    const alReabrir =
      typeof opts.alReabrir === "function" ? opts.alReabrir : null;

    if (!linCodigo || !artCodigo || !nuevoEstado) return;

    const esAprobacion = nuevoEstado === "ACTIVO";
    const titulo = esAprobacion
      ? estadoActual === "EXCLUIDO"
        ? "¿Volver a incluir artículo?"
        : "¿Aprobar artículo nuevo?"
      : "¿Excluir artículo del cálculo?";
    const texto = esAprobacion
      ? `El artículo ${artCodigo}${artNombre ? " (" + artNombre + ")" : ""} pasará a ACTIVO y comenzará a sumarse al stock consolidado. Verifica si corresponde ajustar el stock mínimo.`
      : `El artículo ${artCodigo}${artNombre ? " (" + artNombre + ")" : ""} quedará EXCLUIDO y no se sumará al stock consolidado de la categoría/grupo.`;

    Swal.fire({
      title: titulo,
      text: texto,
      icon: "question",
      showCancelButton: true,
      confirmButtonColor: esAprobacion ? "#259256" : "#d97706",
      cancelButtonColor: "#64748b",
      confirmButtonText: esAprobacion
        ? estadoActual === "EXCLUIDO"
          ? "Sí, incluir"
          : "Sí, aprobar"
        : "Sí, excluir",
      cancelButtonText: "Cancelar",
      reverseButtons: true,
      focusCancel: true,
    }).then(async (res) => {
      if (!res.isConfirmed) {
        if (alReabrir) alReabrir(null);
        return;
      }

      Swal.fire({
        title: "Actualizando estado...",
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => Swal.showLoading(),
      });

      try {
        const fd = new FormData();
        fd.append("csrf_token", csrfTokenIndex);
        fd.append("accion", "cambiar_estado");
        fd.append("almacen", almDestino);
        fd.append("lin_codigo", linCodigo);
        fd.append("art_codigo", artCodigo);
        fd.append("estado", nuevoEstado);

        const data = await enviarPeticionEstadoArticulos(fd);
        if (data.conteos) {
          actualizarIndicadoresPendientes(data.conteos);
        }
        cargarTablaIndex();
        if (alReabrir) {
          alReabrir(data);
        } else {
          Swal.fire({
            icon: "success",
            title: "Estado actualizado",
            text: data.mensaje || "El estado del artículo fue actualizado.",
            timer: 2000,
            showConfirmButton: false,
          });
        }
      } catch (err) {
        Swal.fire({
          icon: "error",
          title: "Error al actualizar",
          text: (err && err.message) || "No se pudo actualizar el artículo.",
          confirmButtonColor: COLOR_BTN_PRIMARIO,
        }).then(() => {
          if (alReabrir) alReabrir(null);
        });
      }
    });
  }

  function confirmarYAprobarLote(opts) {
    if (typeof Swal === "undefined") return;
    const articulos = Array.isArray(opts.articulos) ? opts.articulos : [];
    const almDestino = String(opts.almCodigo || almCodigoActivo || "").trim();
    const alReabrir =
      typeof opts.alReabrir === "function" ? opts.alReabrir : null;

    if (articulos.length === 0) return;

    const titulo =
      opts.titulo || `¿Aprobar ${articulos.length} artículo(s) pendiente(s)?`;
    const texto = `Los ${articulos.length} artículos pendientes pasarán a estado ACTIVO y se sumarán al stock consolidado. Recuerda verificar si debes ajustar el stock mínimo configurado.`;

    Swal.fire({
      title: titulo,
      text: texto,
      icon: "question",
      showCancelButton: true,
      confirmButtonColor: "#259256",
      cancelButtonColor: "#64748b",
      confirmButtonText: `Sí, aprobar (${articulos.length})`,
      cancelButtonText: "Cancelar",
      reverseButtons: true,
      focusCancel: true,
    }).then(async (res) => {
      if (!res.isConfirmed) {
        if (alReabrir) alReabrir(null);
        return;
      }

      Swal.fire({
        title: "Aprobando artículos...",
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => Swal.showLoading(),
      });

      try {
        const fd = new FormData();
        fd.append("csrf_token", csrfTokenIndex);
        fd.append("accion", "cambiar_estado_lote");
        fd.append("almacen", almDestino);
        fd.append("estado", "ACTIVO");
        fd.append("articulos", JSON.stringify(articulos));

        const data = await enviarPeticionEstadoArticulos(fd);
        if (data.conteos) {
          actualizarIndicadoresPendientes(data.conteos);
        }
        cargarTablaIndex();
        if (alReabrir) {
          alReabrir(data);
        } else {
          Swal.fire({
            icon: "success",
            title: "Artículos aprobados",
            text: data.mensaje || "Se aprobaron los artículos pendientes.",
            timer: 2000,
            showConfirmButton: false,
          });
        }
      } catch (err) {
        Swal.fire({
          icon: "error",
          title: "Error al aprobar",
          text: (err && err.message) || "No se pudieron aprobar los artículos.",
          confirmButtonColor: COLOR_BTN_PRIMARIO,
        }).then(() => {
          if (alReabrir) alReabrir(null);
        });
      }
    });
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

    Swal.fire({
      title: titulo,
      text: texto,
      icon: "question",
      showCancelButton: true,
      confirmButtonColor: "#16a34a",
      cancelButtonColor: "#64748b",
      confirmButtonText: "Sí, guardar selección",
      cancelButtonText: "Cancelar",
      reverseButtons: true,
      focusCancel: true,
    }).then(async (res) => {
      if (!res.isConfirmed) {
        if (alReabrir) alReabrir(null);
        return;
      }

      Swal.fire({
        title: "Guardando selección...",
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => Swal.showLoading(),
      });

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
          Swal.fire({
            icon: "success",
            title: "Selección guardada",
            text: data.mensaje || "La selección de artículos fue guardada.",
            timer: 2000,
            showConfirmButton: false,
          });
        }
      } catch (err) {
        Swal.fire({
          icon: "error",
          title: "Error al guardar selección",
          text: (err && err.message) || "No se pudo guardar la selección.",
          confirmButtonColor: COLOR_BTN_PRIMARIO,
        }).then(() => {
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
    Swal.fire({
      icon: "error",
      title: "Atención",
      html: config.error,
      confirmButtonColor: COLOR_BTN_PRIMARIO,
      confirmButtonText: "Entendido",
    });
  }

  // 2. Control animado para "Revisar Stock" (con modal de progreso según tiempo de respuesta)
  const formEjecutar = document.querySelector(".form-ejecutar-manual");
  if (formEjecutar) {
    formEjecutar.addEventListener("submit", function (e) {
      e.preventDefault();

      Swal.fire({
        title: "¿Estás seguro de revisar el inventario?",
        text: "Se analizará el inventario actual y se enviarán correos si existen alertas de stock que no se enviaron por correo.",
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: COLOR_BTN_PRIMARIO,
        cancelButtonColor: "#64748b",
        confirmButtonText: "Sí, ejecutar ahora",
        cancelButtonText: "No",
        reverseButtons: true,
        focusCancel: true,
      }).then((result) => {
        if (result.isConfirmed) {
          Swal.fire({
            title: "Ejecutando alertas...",
            html: "Por favor espera un momento...",
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => {
              Swal.showLoading();
            },
          });

          const formData = new FormData(formEjecutar);
          formData.append("formato", "json");

          fetch("ejecutar_manual.php", {
            method: "POST",
            headers: {
              Accept: "application/json",
              "X-Requested-With": "XMLHttpRequest",
            },
            body: formData,
          })
            .then((response) => {
              return response
                .json()
                .then((data) => ({
                  status: response.status,
                  data: data,
                }))
                .catch(() => ({
                  status: response.status,
                  data: {
                    exito: false,
                    error: "Respuesta inválida del servidor.",
                  },
                }));
            })
            .then(({ status, data }) => {
              if (status === 200 && data.exito) {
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
              } else {
                Swal.fire({
                  icon: "error",
                  title: "Error en la ejecución",
                  text:
                    data.error ||
                    "Ocurrió un error inesperado al procesar las alertas.",
                  confirmButtonColor: COLOR_BTN_PRIMARIO,
                });
              }
            })
            .catch((err) => {
              Swal.fire({
                icon: "error",
                title: "Error de conexión",
                text: "No se pudo comunicar con el servidor: " + err.message,
                confirmButtonColor: COLOR_BTN_PRIMARIO,
              });
            });
        }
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
    const colorConfirmar = COLOR_BTN_PRIMARIO;
    const textoConfirmar = esReactivar ? "Sí, reactivar" : "Sí, desactivar";

    Swal.fire({
      title: titulo,
      html: mensaje,
      icon: icono,
      showCancelButton: true,
      confirmButtonColor: colorConfirmar,
      cancelButtonColor: "#64748b",
      confirmButtonText: textoConfirmar,
      cancelButtonText: "No",
      reverseButtons: true,
      focusCancel: true,
    }).then((result) => {
      if (result.isConfirmed) {
        Swal.fire({
          title: esReactivar ? "Reactivando..." : "Desactivando...",
          allowOutsideClick: false,
          allowEscapeKey: false,
          didOpen: () => {
            Swal.showLoading();
          },
        });

        const formData = new FormData(form);
        formData.append("formato", "json");

        fetch("cambiar_estado.php", {
          method: "POST",
          headers: {
            Accept: "application/json",
            "X-Requested-With": "XMLHttpRequest",
          },
          body: formData,
        })
          .then((response) => {
            return response
              .json()
              .then((data) => ({
                status: response.status,
                data: data,
              }))
              .catch(() => ({
                status: response.status,
                data: {
                  exito: false,
                  error: "Respuesta inválida del servidor.",
                },
              }));
          })
          .then(({ status, data }) => {
            if (status === 200 && data.exito) {
              Swal.fire({
                icon: "success",
                title: esReactivar ? "¡Reactivado!" : "¡Desactivado!",
                text: data.mensaje,
                timer: 3000,
                timerProgressBar: true,
                showConfirmButton: false,
              }).then(() => {
                window.location.reload();
              });
            } else {
              Swal.fire({
                icon: "error",
                title: "Error",
                text: data.error || "No se pudo completar la operación.",
                confirmButtonColor: COLOR_BTN_PRIMARIO,
              });
            }
          })
          .catch((err) => {
            Swal.fire({
              icon: "error",
              title: "Error de conexión",
              text: err.message,
              confirmButtonColor: COLOR_BTN_PRIMARIO,
            });
          });
      }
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
          enlace.setAttribute("href", "index.php" + (query ? `?${query}` : ""));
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

    fetch(urlFetch.toString(), {
      headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
      },
      signal: abortController.signal,
    })
      .then((res) => res.json())
      .then((data) => {
        if (!data || !data.exito) {
          throw new Error(
            (data && data.error) || "No se pudo actualizar la tabla.",
          );
        }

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

        sincronizarEnlacesFiltros(q, porPaginaActual);

        if (opciones.scrollTabla && tablaContenedor) {
          tablaContenedor.scrollTop = 0;
        }
      })
      .catch((err) => {
        if (err && err.name === "AbortError") {
          return;
        }
        Swal.fire({
          icon: "error",
          title: "Error al consultar",
          text: (err && err.message) || "No se pudo actualizar el listado.",
          confirmButtonColor: COLOR_BTN_PRIMARIO,
        });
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
      Swal.fire({
        title: "Generando Excel...",
        html: 'Revisando el stock del almacén y preparando el archivo.<br><small style="color: #64748b;">Por favor espera un momento...</small>',
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => {
          Swal.showLoading();
        },
      });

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

      fetch("exportar_excel.php", {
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
          Swal.fire({
            icon: "error",
            title: "Error al exportar",
            text:
              (err && err.message) ||
              "Ocurrió un error inesperado al exportar el reporte.",
            confirmButtonColor: COLOR_BTN_PRIMARIO,
            confirmButtonText: "Entendido",
          }).then(() => {
            if (err && err.redirigir) {
              window.location.href = err.redirigir;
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
        Swal.fire({
          icon: "warning",
          title: "Tabla vacía",
          text: "No hay registros en la tabla para exportar a Excel.",
          confirmButtonColor: COLOR_BTN_PRIMARIO,
          confirmButtonText: "Entendido",
        });
        return;
      }

      if (hayFiltrosDetectados) {
        Swal.fire({
          title: "¿Cómo deseas exportar a Excel?",
          text: "Se detectaron filtros activos. Antes de generar el Excel se revisará el stock del almacén. ¿Deseas exportar solo con los filtros aplicados o exportar todos los registros?",
          icon: "question",
          showDenyButton: true,
          showCancelButton: true,
          confirmButtonColor: COLOR_BTN_PRIMARIO,
          denyButtonColor: "#334155",
          cancelButtonColor: "#64748b",
          confirmButtonText: "Con filtros aplicados",
          denyButtonText: "Exportar todo",
          cancelButtonText: "Cancelar",
          reverseButtons: true,
          focusCancel: true,
          customClass: {
            confirmButton: "btn-swal-excel",
          },
        }).then((result) => {
          if (result.isConfirmed) {
            if (tablaEstaVacia) {
              Swal.fire({
                icon: "warning",
                title: "Tabla vacía",
                text: "No hay registros que coincidan con los filtros aplicados para exportar.",
                confirmButtonColor: COLOR_BTN_PRIMARIO,
                confirmButtonText: "Entendido",
              });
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

      Swal.fire({
        title: "¿Exportar tabla a Excel?",
        text: "Antes de generar el archivo Excel se revisará el stock actual del almacén y se exportarán todos los registros.",
        icon: "question",
        showCancelButton: true,
        confirmButtonColor: COLOR_BTN_PRIMARIO,
        cancelButtonColor: "#64748b",
        confirmButtonText: "Sí, exportar",
        cancelButtonText: "Cancelar",
        reverseButtons: true,
        focusCancel: true,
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

  // 8. Gestión completa de Grupos (Crear, Editar, Asignar rápido y Desglose por categoría)
  if (esPorCategoria) {
    function cerrarMenusGrupo() {
      document
        .querySelectorAll(".grupo-dropdown-wrap.abierto")
        .forEach((wrap) => {
          wrap.classList.remove("abierto");
          const btn = wrap.querySelector(".js-toggle-grupo-menu");
          if (btn) btn.setAttribute("aria-expanded", "false");
        });
    }

    function abrirModalGrupo(idGrupoEditar = null, preseleccionarLin = "") {
      const esEdicion = Boolean(idGrupoEditar);
      Swal.fire({
        title: esEdicion ? "Cargando grupo..." : "Cargando categorías...",
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading(),
      });

      const params = new URLSearchParams({
        accion: "datos_modal_grupo",
        alm: almCodigoActivo,
      });
      if (esEdicion) {
        params.set("id_grupo", String(idGrupoEditar));
      }

      fetch(`gestionar_grupos.php?${params.toString()}`, {
        headers: {
          Accept: "application/json",
          "X-Requested-With": "XMLHttpRequest",
        },
      })
        .then((r) => r.json().then((d) => ({ ok: r.ok, data: d })))
        .then(({ ok, data }) => {
          if (!ok || !data || !data.exito) {
            throw new Error(
              (data && data.error) ||
                "No se pudieron cargar los datos del grupo.",
            );
          }

          const grupo = data.grupo || null;
          const categorias = Array.isArray(data.categorias)
            ? data.categorias
            : [];

          const nombreInit = grupo ? String(grupo.nombre || "").trim() : "";
          const stockMinInit = grupo
            ? String(grupo.stock_minimo || "0").trim()
            : "";
          const dispInit = grupo ? Number(grupo.disponible) : 1;
          const catsIniciales = categorias
            .filter((c) => Boolean(c.seleccionada))
            .map((c) => String(c.lin_codigo || "").trim())
            .sort();

          const normalizarNumeroComparacion = (val) => {
            const n = Number(String(val ?? "").trim());
            return Number.isFinite(n)
              ? String(Math.round(n))
              : String(val ?? "").trim();
          };

          let listaCatsHtml = "";
          if (categorias.length === 0) {
            listaCatsHtml =
              '<div class="modal-grupo-vacio">No hay categorías libres configuradas en este almacén. Primero registra categorías con "+ Nuevo registro".</div>';
          } else {
            listaCatsHtml = categorias
              .map((cat) => {
                const checked =
                  Boolean(cat.seleccionada) ||
                  (preseleccionarLin !== "" &&
                    cat.lin_codigo === preseleccionarLin);
                const textoBusqueda =
                  `${cat.lin_codigo} ${cat.lin_nombre}`.toLowerCase();
                const badgeEstado = cat.seleccionada
                  ? '<span class="badge-cat-en-grupo">En el grupo</span>'
                  : '<span class="badge-cat-sin-grupo">Sin grupo</span>';
                const stockNum = Number(cat.stock_actual) || 0;
                const stockTxt = formatearStockOCero(
                  stockNum,
                  cat.stock_formateado || "",
                  cat.unidad_medida || "",
                );
                return `
                            <label class="modal-grupo-cat-item" data-texto="${escapeHtml(textoBusqueda)}">
                                <input type="checkbox" class="js-chk-cat-grupo" value="${escapeHtml(cat.lin_codigo)}" data-stock="${stockNum}" data-unidad="${escapeHtml(cat.unidad_medida || "")}" ${checked ? "checked" : ""}>
                                <span class="modal-grupo-cat-cod">${escapeHtml(cat.lin_codigo)}</span>
                                <span class="modal-grupo-cat-nom">${escapeHtml(cat.lin_nombre)} ${badgeEstado}</span>
                                <button type="button" class="btn btn-desglose js-grp-ver-arts-lista" data-codigo="${escapeHtml(cat.lin_codigo)}" data-nombre="${escapeHtml(cat.lin_nombre)}" style="height:26px;padding:0 9px;font-size:11.5px;flex-shrink:0;" title="Elegir qué artículos contar en esta categoría">Seleccionar artículos</button>
                                <span class="modal-grupo-cat-stock">${escapeHtml(stockTxt)}</span>
                            </label>
                        `;
              })
              .join("");
          }

          let catAbortController = null;
          let catTimerBusqueda = null;
          let catPagina = 1;
          let catPorPagina = 10;
          let catSoloStock = false;
          let catOrden = "defecto";
          let catUltimaBusqueda = "";
          let catItemsPagina = [];
          let controladorDesgloseCat = null;
          const seleccionesPendientesGrupo = new Map();

          Swal.fire({
            title: esEdicion
              ? `Editar grupo: ${escapeHtml(nombreInit)}`
              : "Crear nuevo grupo",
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
                                    <input type="text" inputmode="numeric" id="swal-grp-minimo" maxlength="11" autocomplete="off" value="${escapeHtml(typeof formatearEnteroComas === "function" ? formatearEnteroComas(stockMinInit) : stockMinInit)}" placeholder="0">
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
                                        <button type="button" id="swal-grp-btn-catalogo" class="btn btn-secundario btn-grp-catalogo" title="Buscar y agregar categorías directamente desde el catálogo maestro">
                                            + Buscar en catálogo
                                        </button>
                                    </div>
                                </div>
                                <input type="search" id="swal-grp-buscar-cat" class="modal-grupo-buscador" placeholder="Filtrar categoría por código o nombre..." autocomplete="off">
                                <div id="swal-grp-lista-cats" class="modal-grupo-cats-lista">
                                    ${listaCatsHtml}
                                </div>
                                <div id="swal-grp-resumen-total" class="desglose-grupo-resumen" style="margin-top:6px;margin-bottom:0;justify-content:space-between;">
                                    <span>TOTAL: <strong id="swal-grp-total-cats">0 categorías</strong></span>
                                    <span>Stock consolidado: <strong id="swal-grp-total-stock">-</strong></span>
                                </div>
                            </div>
                        </div>
                        <div id="swal-grp-vista-catalogo" class="catalogo-modal" style="display:none;text-align:left;">
                            <div class="catalogo-desglose-barra-top" style="margin-bottom:10px;">
                                <div class="catalogo-desglose-barra-izq">
                                    <button type="button" id="swal-grp-volver-form" class="btn btn-secundario btn-desglose-volver">
                                        ← Volver al grupo
                                    </button>
                                    <div class="catalogo-desglose-titulo">Catálogo de Categorías</div>
                                </div>
                            </div>
                            <div class="catalogo-controles">
                                <input type="search" id="swal-grp-cat-buscador" class="swal2-input catalogo-buscador" placeholder="044 | MB COLORES" autocomplete="off">
                                <button type="button" id="swal-grp-cat-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false">
                                    Solo con stock
                                </button>
                                <div class="catalogo-orden">
                                    <label for="swal-grp-cat-orden" class="catalogo-orden-label">Ordenar:</label>
                                    <select id="swal-grp-cat-orden" class="catalogo-orden-select">
                                        <option value="defecto">Por defecto (Código)</option>
                                        <option value="desc">Stock: mayor a menor (↓)</option>
                                        <option value="asc">Stock: menor a mayor (↑)</option>
                                    </select>
                                </div>
                            </div>
                            <div id="swal-grp-cat-lista" class="catalogo-lista">
                                <div class="catalogo-cargando">Cargando categorías...</div>
                            </div>
                            <div id="swal-grp-cat-paginacion"></div>
                        </div>
                        <div id="swal-grp-vista-desglose" class="catalogo-desglose-vista" style="display:none;text-align:left;">
                            <div class="catalogo-desglose-barra-top" style="margin-bottom:10px;">
                                <div class="catalogo-desglose-barra-izq">
                                    <button type="button" id="swal-grp-desglose-volver" class="btn btn-secundario btn-desglose-volver">
                                        ← Volver al catálogo
                                    </button>
                                    <div id="swal-grp-desglose-titulo" class="catalogo-desglose-titulo"></div>
                                </div>
                                <div id="swal-grp-desglose-accion"></div>
                            </div>
                            ${construirHtmlPanelDesglose("swal-grp-cat-desglose")}
                        </div>
                    `,
            showCancelButton: true,
            confirmButtonColor: COLOR_BTN_PRIMARIO,
            cancelButtonColor: "#64748b",
            confirmButtonText: esEdicion ? "Guardar cambios" : "Crear grupo",
            cancelButtonText: "Cancelar",
            reverseButtons: true,
            didClose: () => {
              clearTimeout(catTimerBusqueda);
              if (catAbortController) {
                catAbortController.abort();
                catAbortController = null;
              }
              if (controladorDesgloseCat) {
                controladorDesgloseCat.cancelar();
                controladorDesgloseCat = null;
              }
            },
            didOpen: () => {
              const vistaForm = document.getElementById("swal-grp-vista-form");
              const vistaCatalogo = document.getElementById(
                "swal-grp-vista-catalogo",
              );
              const vistaDesglose = document.getElementById(
                "swal-grp-vista-desglose",
              );
              const accionesSwal = Swal.getActions();
              const inpNom = document.getElementById("swal-grp-nombre");
              const inpBusq = document.getElementById("swal-grp-buscar-cat");
              const lista = document.getElementById("swal-grp-lista-cats");
              const contador = document.getElementById("swal-grp-contador");
              const totalCatsEl = document.getElementById(
                "swal-grp-total-cats",
              );
              const totalStockEl = document.getElementById(
                "swal-grp-total-stock",
              );
              const btnAbrirCat = document.getElementById(
                "swal-grp-btn-catalogo",
              );
              const btnVolverForm = document.getElementById(
                "swal-grp-volver-form",
              );
              const btnVolverCatDesglose = document.getElementById(
                "swal-grp-desglose-volver",
              );
              const desgloseTituloEl = document.getElementById(
                "swal-grp-desglose-titulo",
              );
              const desgloseAccionEl = document.getElementById(
                "swal-grp-desglose-accion",
              );

              const catBuscador = document.getElementById(
                "swal-grp-cat-buscador",
              );
              const catBtnSoloStock = document.getElementById(
                "swal-grp-cat-solo-stock",
              );
              const catSelectOrden =
                document.getElementById("swal-grp-cat-orden");
              const catLista = document.getElementById("swal-grp-cat-lista");
              const catPag = document.getElementById("swal-grp-cat-paginacion");

              function actualizarStockFilaCategoriaEnGrupo(
                linCod,
                stockValor,
                unidadStr,
              ) {
                if (!lista) return;
                const chkCat = lista.querySelector(
                  `.js-chk-cat-grupo[value="${CSS.escape(linCod)}"]`,
                );
                if (!chkCat) return;
                chkCat.dataset.stock = String(stockValor);
                if (unidadStr) chkCat.dataset.unidad = unidadStr;
                const filaLabel = chkCat.closest(".modal-grupo-cat-item");
                const stockSpan = filaLabel
                  ? filaLabel.querySelector(".modal-grupo-cat-stock")
                  : null;
                if (stockSpan) {
                  stockSpan.textContent = formatearStockOCero(
                    stockValor,
                    "",
                    unidadStr || chkCat.dataset.unidad || "",
                  );
                }
                actualizarContador();
              }

              controladorDesgloseCat = crearControladorDesgloseCategoria(
                "swal-grp-cat-desglose",
                {
                  usarCache: false,
                  permitirGestionEstado: () => origenDesglose === "form",
                  permitirSinControlPersistido: true,
                  obtenerSeleccionInicial: (linCod) =>
                    seleccionesPendientesGrupo.get(linCod) || null,
                  alGuardarSeleccion: async (seleccion, datosDesg) => {
                    if (!Array.isArray(seleccion) || seleccion.length === 0) {
                      return;
                    }
                    const linCod = String(
                      (datosDesg && datosDesg.lin_codigo) ||
                        (seleccion[0] && seleccion[0].lin_codigo) ||
                        "",
                    ).trim();
                    const mapaArts = new Map();
                    ((datosDesg && datosDesg.articulos) || []).forEach((a) => {
                      mapaArts.set(String(a.codigo || ""), a);
                    });

                    let nuevoStockCat = 0;
                    const umesSel = new Set();
                    const mapaBool = new Map();
                    seleccion.forEach((it) => {
                      const esActivo =
                        String(it.estado || "").toUpperCase() === "ACTIVO";
                      mapaBool.set(String(it.art_codigo || ""), esActivo);
                      if (esActivo) {
                        const objA = mapaArts.get(String(it.art_codigo || ""));
                        if (objA) {
                          nuevoStockCat += Number(objA.stock_actual) || 0;
                          if (objA.unidad_medida)
                            umesSel.add(String(objA.unidad_medida));
                        }
                      }
                    });
                    const umeCat =
                      umesSel.size === 1
                        ? Array.from(umesSel)[0]
                        : datosDesg &&
                            datosDesg.unidad_medida &&
                            datosDesg.unidad_medida !== "MIX"
                          ? String(datosDesg.unidad_medida)
                          : "";

                    if (datosDesg && datosDesg.control_articulos_activo) {
                      if (desgloseAccionEl) {
                        desgloseAccionEl.innerHTML =
                          '<span class="badge badge-inactivo badge-sm">Guardando...</span>';
                      }
                      try {
                        const fd = new FormData();
                        fd.append("csrf_token", csrfTokenIndex);
                        fd.append("accion", "guardar_seleccion");
                        fd.append("almacen", almCodigoActivo);
                        fd.append("seleccion", JSON.stringify(seleccion));

                        const resp = await enviarPeticionEstadoArticulos(fd);
                        seleccionesPendientesGrupo.delete(linCod);
                        actualizarStockFilaCategoriaEnGrupo(
                          linCod,
                          nuevoStockCat,
                          umeCat,
                        );
                        if (resp.conteos) {
                          actualizarIndicadoresPendientes(resp.conteos);
                        }
                        cargarTablaIndex();
                        controladorDesgloseCat.recargar();
                        if (desgloseAccionEl) {
                          desgloseAccionEl.innerHTML =
                            '<span class="badge badge-activo badge-sm">✓ Selección guardada</span>';
                        }
                      } catch (err) {
                        if (desgloseAccionEl) {
                          desgloseAccionEl.innerHTML = `<span class="badge badge-alerta badge-sm">${escapeHtml((err && err.message) || "Error al guardar")}</span>`;
                        }
                      }
                    } else {
                      seleccionesPendientesGrupo.set(linCod, mapaBool);
                      actualizarStockFilaCategoriaEnGrupo(
                        linCod,
                        nuevoStockCat,
                        umeCat,
                      );
                      if (desgloseAccionEl) {
                        desgloseAccionEl.innerHTML =
                          '<span class="badge badge-activo badge-sm">✓ Se guardará con el grupo</span>';
                      }
                    }
                  },
                },
              );

              function actualizarContador() {
                if (!lista) return;
                const marcadas = Array.from(
                  lista.querySelectorAll(".js-chk-cat-grupo:checked"),
                );
                const n = marcadas.length;
                if (contador) {
                  contador.textContent = `${n} ${n === 1 ? "seleccionada" : "seleccionadas"}`;
                }

                let sumaStock = 0;
                const unidades = new Set();
                marcadas.forEach((el) => {
                  sumaStock += Number(el.dataset.stock) || 0;
                  const u = String(el.dataset.unidad || "").trim();
                  if (u && u !== "MIX") unidades.add(u);
                });
                const unidadTotal =
                  unidades.size === 1 ? Array.from(unidades)[0] : "";

                if (totalCatsEl) {
                  totalCatsEl.textContent = `${n} ${n === 1 ? "categoría" : "categorías"}`;
                }
                if (totalStockEl) {
                  totalStockEl.textContent = formatearStockOCero(
                    sumaStock,
                    "",
                    unidadTotal,
                  );
                }
              }

              function obtenerCodigosEnLista() {
                const set = new Set();
                if (!lista) return set;
                lista
                  .querySelectorAll(".js-chk-cat-grupo:checked")
                  .forEach((el) => set.add(el.value));
                return set;
              }

              function agregarCategoriaDesdeCatalogo(catObj) {
                if (!lista || !catObj || !catObj.codigo) return;
                const stockNum = Number(catObj.stock_actual) || 0;
                const ume = String(catObj.unidad_medida || "").trim();
                const stockTxt = formatearStockOCero(
                  stockNum,
                  catObj.stock_formateado || "",
                  ume,
                );
                const existente = lista.querySelector(
                  `.js-chk-cat-grupo[value="${CSS.escape(catObj.codigo)}"]`,
                );
                if (existente) {
                  existente.checked = true;
                  existente.dataset.stock = String(stockNum);
                  existente.dataset.unidad = ume;
                } else {
                  const vacio = lista.querySelector(".modal-grupo-vacio");
                  if (vacio) vacio.remove();
                  const textoBusqueda =
                    `${catObj.codigo} ${catObj.nombre}`.toLowerCase();
                  const itemHtml = `
                                    <label class="modal-grupo-cat-item" data-texto="${escapeHtml(textoBusqueda)}">
                                        <input type="checkbox" class="js-chk-cat-grupo" value="${escapeHtml(catObj.codigo)}" data-stock="${stockNum}" data-unidad="${escapeHtml(ume)}" checked>
                                        <span class="modal-grupo-cat-cod">${escapeHtml(catObj.codigo)}</span>
                                        <span class="modal-grupo-cat-nom">${escapeHtml(catObj.nombre)} <span class="badge-cat-nueva">Catálogo</span></span>
                                        <button type="button" class="btn btn-desglose js-grp-ver-arts-lista" data-codigo="${escapeHtml(catObj.codigo)}" data-nombre="${escapeHtml(catObj.nombre)}" style="height:26px;padding:0 9px;font-size:11.5px;flex-shrink:0;" title="Elegir qué artículos contar en esta categoría">Seleccionar artículos</button>
                                        <span class="modal-grupo-cat-stock">${escapeHtml(stockTxt)}</span>
                                    </label>
                                `;
                  lista.insertAdjacentHTML("afterbegin", itemHtml);
                }
                actualizarContador();
              }

              let origenDesglose = "catalogo";

              function abrirDesgloseCatGrupo(catObj, origen = "catalogo") {
                if (
                  !catObj ||
                  !catObj.codigo ||
                  !vistaDesglose ||
                  !controladorDesgloseCat
                ) {
                  return;
                }
                origenDesglose = origen;
                if (vistaForm) vistaForm.style.display = "none";
                if (vistaCatalogo) vistaCatalogo.style.display = "none";
                if (accionesSwal) accionesSwal.style.display = "none";
                vistaDesglose.style.display = "block";

                if (btnVolverCatDesglose) {
                  btnVolverCatDesglose.textContent =
                    origen === "form"
                      ? "← Volver al grupo"
                      : "← Volver al catálogo";
                }
                if (desgloseTituloEl) {
                  desgloseTituloEl.textContent = catObj.nombre
                    ? `Artículos de ${catObj.nombre} (${catObj.codigo})`
                    : `Artículos de la categoría ${catObj.codigo}`;
                }
                if (desgloseAccionEl) {
                  if (origen === "form") {
                    desgloseAccionEl.innerHTML = "";
                  } else {
                    const yaAgregada = obtenerCodigosEnLista().has(
                      catObj.codigo,
                    );
                    desgloseAccionEl.innerHTML = yaAgregada
                      ? '<span class="badge badge-activo badge-sm">✓ Agregada</span>'
                      : `<button type="button" id="swal-grp-desglose-agregar" class="btn btn-primario btn-elegir-art" data-codigo="${escapeHtml(catObj.codigo)}">Agregar al grupo</button>`;
                  }
                }
                controladorDesgloseCat.cargar(
                  catObj.codigo,
                  almCodigoActivo || "",
                );
              }

              function volverDeDesgloseACatalogo() {
                if (controladorDesgloseCat) controladorDesgloseCat.cancelar();
                if (vistaDesglose) vistaDesglose.style.display = "none";
                if (origenDesglose === "form") {
                  if (vistaForm) vistaForm.style.display = "flex";
                  if (accionesSwal) accionesSwal.style.display = "";
                } else {
                  if (vistaCatalogo) vistaCatalogo.style.display = "block";
                  renderizarCatalogoGrupo(catItemsPagina);
                  if (catBuscador) setTimeout(() => catBuscador.focus(), 40);
                }
              }

              function renderizarCatalogoGrupo(items) {
                catItemsPagina = Array.isArray(items) ? items : [];
                if (!catLista) return;

                if (catItemsPagina.length === 0) {
                  catLista.innerHTML =
                    '<div class="catalogo-vacio">No se encontraron categorías disponibles en el catálogo.</div>';
                  return;
                }

                const seleccionadasSet = obtenerCodigosEnLista();
                let html = `
                                <table class="catalogo-tabla">
                                    <thead>
                                        <tr>
                                            <th class="catalogo-th-codigo">Código</th>
                                            <th>Categoría</th>
                                            <th class="catalogo-th-articulos">Artículos</th>
                                            <th class="catalogo-th-stock">Stock real</th>
                                            <th class="catalogo-th-accion">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                            `;

                catItemsPagina.forEach((cat) => {
                  const yaAgregada = seleccionadasSet.has(cat.codigo);
                  const cantArt = Number(cat.cant_articulos) || 0;
                  const celdaArticulos =
                    cantArt > 0
                      ? `<button type="button" class="btn btn-desglose js-grp-ver-desglose-cat" data-codigo="${escapeHtml(cat.codigo)}" title="Ver los ${cantArt} ${cantArt === 1 ? "artículo" : "artículos"} incluidos en esta categoría">Ver artículos (${cantArt})</button>`
                      : '<span class="badge badge-sin-datos" title="Sin movimientos registrados">0 artículos</span>';
                  const stockCatTxt = formatearStockOCero(
                    cat.stock_actual,
                    cat.stock_formateado || "",
                    cat.unidad_medida || "",
                  );
                  html += `
                                    <tr class="fila-catalogo-modal">
                                        <td class="catalogo-celda-codigo">${escapeHtml(cat.codigo)}</td>
                                        <td class="catalogo-celda-nombre">${escapeHtml(cat.nombre)}</td>
                                        <td class="catalogo-celda-articulos">${celdaArticulos}</td>
                                        <td class="catalogo-celda-stock"><span class="articulo-stock-tag">${escapeHtml(stockCatTxt)}</span></td>
                                        <td class="catalogo-celda-accion">
                                            ${
                                              yaAgregada
                                                ? '<span class="badge badge-activo badge-sm">✓ Agregada</span>'
                                                : `<button type="button" class="btn btn-primario btn-elegir-art js-elegir-cat-para-grupo" data-codigo="${escapeHtml(cat.codigo)}">Agregar</button>`
                                            }
                                        </td>
                                    </tr>
                                `;
                });

                html += "</tbody></table>";
                catLista.innerHTML = html;
              }

              function cargarCatalogoGrupo(scrollArriba = false) {
                if (!catLista) return;
                const termino = catBuscador ? catBuscador.value.trim() : "";

                if (catAbortController) catAbortController.abort();
                catAbortController = new AbortController();

                if (!catLista.querySelector("table")) {
                  catLista.innerHTML =
                    '<div class="catalogo-cargando">Cargando categorías...</div>';
                } else {
                  catLista.classList.add("catalogo-cargando-estado");
                }

                const paramsCat = new URLSearchParams({
                  catalogo: "1",
                  alm: almCodigoActivo || "",
                  q: termino,
                  solo_stock: catSoloStock ? "1" : "0",
                  orden: catOrden,
                  pagina: String(catPagina),
                  por_pagina: String(catPorPagina),
                });

                fetch(`consultar_articulo.php?${paramsCat.toString()}`, {
                  signal: catAbortController.signal,
                })
                  .then((r) => r.json())
                  .then((res) => {
                    if (!res || !res.exito || !Array.isArray(res.articulos)) {
                      throw new Error(
                        (res && res.error) || "No se pudo cargar el catálogo.",
                      );
                    }
                    catUltimaBusqueda = termino;
                    catPagina = Number(res.pagina) || 1;
                    catPorPagina = Number(res.por_pagina) || catPorPagina;
                    renderizarCatalogoGrupo(res.articulos);

                    if (
                      catPag &&
                      typeof construirHtmlPaginacion === "function"
                    ) {
                      catPag.innerHTML = construirHtmlPaginacion({
                        pagina: catPagina,
                        totalPaginas: Number(res.total_paginas) || 1,
                        total: Number(res.total) || 0,
                        porPagina: catPorPagina,
                        etiquetaItem: "categorías",
                        sufijoExtra: catSoloStock ? "(solo con stock)" : "",
                      });
                    }
                    if (scrollArriba) catLista.scrollTop = 0;
                  })
                  .catch((err) => {
                    if (err && err.name === "AbortError") return;
                    catLista.innerHTML = `<div class="catalogo-error">Error: ${escapeHtml((err && err.message) || "No se pudo cargar el catálogo.")}</div>`;
                    if (catPag) catPag.innerHTML = "";
                  })
                  .finally(() => {
                    catLista.classList.remove("catalogo-cargando-estado");
                  });
              }

              if (lista) {
                lista.addEventListener("change", actualizarContador);
                lista.addEventListener("click", (ev) => {
                  const btnVer = ev.target.closest
                    ? ev.target.closest(".js-grp-ver-arts-lista")
                    : null;
                  if (!btnVer) return;
                  ev.preventDefault();
                  ev.stopPropagation();
                  const cod = btnVer.dataset.codigo || "";
                  const nom = btnVer.dataset.nombre || "";
                  if (cod) {
                    abrirDesgloseCatGrupo({ codigo: cod, nombre: nom }, "form");
                  }
                });
                actualizarContador();
              }

              if (inpBusq && lista) {
                inpBusq.addEventListener("input", () => {
                  const q = inpBusq.value.trim().toLowerCase();
                  lista
                    .querySelectorAll(".modal-grupo-cat-item")
                    .forEach((el) => {
                      const txt = el.dataset.texto || "";
                      el.style.display =
                        q === "" || txt.includes(q) ? "" : "none";
                    });
                });
              }

              if (btnAbrirCat && vistaForm && vistaCatalogo) {
                btnAbrirCat.addEventListener("click", () => {
                  vistaForm.style.display = "none";
                  vistaCatalogo.style.display = "block";
                  if (accionesSwal) accionesSwal.style.display = "none";
                  cargarCatalogoGrupo(true);
                  if (catBuscador) setTimeout(() => catBuscador.focus(), 60);
                });
              }

              if (btnVolverForm && vistaForm && vistaCatalogo) {
                btnVolverForm.addEventListener("click", () => {
                  if (catAbortController) catAbortController.abort();
                  if (controladorDesgloseCat) controladorDesgloseCat.cancelar();
                  if (vistaDesglose) vistaDesglose.style.display = "none";
                  vistaCatalogo.style.display = "none";
                  vistaForm.style.display = "flex";
                  if (accionesSwal) accionesSwal.style.display = "";
                });
              }

              if (btnVolverCatDesglose) {
                btnVolverCatDesglose.addEventListener(
                  "click",
                  volverDeDesgloseACatalogo,
                );
              }

              if (desgloseAccionEl) {
                desgloseAccionEl.addEventListener("click", (ev) => {
                  const btnAg = ev.target.closest
                    ? ev.target.closest("#swal-grp-desglose-agregar")
                    : null;
                  if (!btnAg) return;
                  const cod = btnAg.dataset.codigo || "";
                  const catObj = catItemsPagina.find((x) => x.codigo === cod);
                  if (catObj) {
                    agregarCategoriaDesdeCatalogo(catObj);
                    desgloseAccionEl.innerHTML =
                      '<span class="badge badge-activo badge-sm">✓ Agregada</span>';
                  }
                });
              }

              if (catLista) {
                catLista.addEventListener("click", (ev) => {
                  const btnVer = ev.target.closest
                    ? ev.target.closest(".js-grp-ver-desglose-cat")
                    : null;
                  if (btnVer) {
                    const cod = btnVer.dataset.codigo || "";
                    const catObj = catItemsPagina.find((x) => x.codigo === cod);
                    if (catObj) abrirDesgloseCatGrupo(catObj);
                    return;
                  }

                  const btnEl = ev.target.closest
                    ? ev.target.closest(".js-elegir-cat-para-grupo")
                    : null;
                  if (!btnEl) return;
                  const cod = btnEl.dataset.codigo || "";
                  const catObj = catItemsPagina.find((x) => x.codigo === cod);
                  if (catObj) {
                    agregarCategoriaDesdeCatalogo(catObj);
                    renderizarCatalogoGrupo(catItemsPagina);
                  }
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
                  cargarCatalogoGrupo(true);
                });
              }

              if (catSelectOrden) {
                catSelectOrden.addEventListener("change", () => {
                  catOrden = catSelectOrden.value;
                  catPagina = 1;
                  cargarCatalogoGrupo(true);
                });
              }

              if (catBuscador) {
                catBuscador.addEventListener("input", () => {
                  clearTimeout(catTimerBusqueda);
                  catTimerBusqueda = setTimeout(() => {
                    const nuevoQ = catBuscador.value.trim();
                    if (nuevoQ === catUltimaBusqueda) return;
                    catPagina = 1;
                    cargarCatalogoGrupo(true);
                  }, 300);
                });
                catBuscador.addEventListener("search", () => {
                  clearTimeout(catTimerBusqueda);
                  const nuevoQ = catBuscador.value.trim();
                  if (nuevoQ !== catUltimaBusqueda) {
                    catPagina = 1;
                    cargarCatalogoGrupo(true);
                  }
                });
              }

              if (catPag) {
                catPag.addEventListener("click", (ev) => {
                  const b = ev.target.closest
                    ? ev.target.closest(".js-paginacion-btn[data-pagina]")
                    : null;
                  if (!b || b.disabled) return;
                  catPagina = Number(b.dataset.pagina) || 1;
                  cargarCatalogoGrupo(true);
                });
                catPag.addEventListener("change", (ev) => {
                  if (
                    ev.target &&
                    ev.target.classList.contains("js-paginacion-tamano")
                  ) {
                    catPorPagina = Number(ev.target.value) || 10;
                    catPagina = 1;
                    cargarCatalogoGrupo(true);
                  }
                });
              }

              const inpMinGrp = document.getElementById("swal-grp-minimo");
              if (
                inpMinGrp &&
                typeof vincularInputEnteroConComas === "function"
              ) {
                vincularInputEnteroConComas(inpMinGrp);
              }
              if (inpNom) inpNom.focus();
            },
            preConfirm: () => {
              const nombre = (
                document.getElementById("swal-grp-nombre")?.value || ""
              ).trim();
              const minimoRaw = (
                document.getElementById("swal-grp-minimo")?.value || ""
              ).trim();
              const minimo =
                typeof limpiarEnteroComas === "function"
                  ? limpiarEnteroComas(minimoRaw)
                  : minimoRaw.replace(/,/g, "");
              const disponible =
                document.getElementById("swal-grp-disponible")?.value || "1";
              const seleccionadas = Array.from(
                document.querySelectorAll(
                  "#swal-grp-lista-cats .js-chk-cat-grupo:checked",
                ),
              ).map((el) => el.value);

              if (!nombre) {
                Swal.showValidationMessage("Ingresa el nombre del grupo.");
                return false;
              }
              if (nombre.length > 50) {
                Swal.showValidationMessage(
                  "El nombre admite máximo 50 caracteres.",
                );
                return false;
              }
              if (minimo === "" || !/^\d{1,9}$/.test(minimo)) {
                Swal.showValidationMessage(
                  "Ingresa un stock mínimo válido (entero positivo o cero).",
                );
                return false;
              }

              return {
                nombre,
                minimo,
                disponible,
                categorias: seleccionadas,
                seleccionesPendientes: Array.from(
                  seleccionesPendientesGrupo.entries(),
                ).flatMap(([linCod, mapaBool]) => {
                  if (!seleccionadas.includes(linCod)) return [];
                  return Array.from(mapaBool.entries()).map(
                    ([artCod, act]) => ({
                      lin_codigo: linCod,
                      art_codigo: artCod,
                      estado: act ? "ACTIVO" : "EXCLUIDO",
                    }),
                  );
                }),
              };
            },
          }).then((res) => {
            if (!res.isConfirmed || !res.value) return;

            const datos = res.value;
            const catsNuevasOrdenadas = [...datos.categorias]
              .map((c) => String(c).trim())
              .sort();

            // Detectar si realmente hubo cambios al editar un grupo
            if (esEdicion) {
              const mismoNombre = datos.nombre === nombreInit;
              const mismoMinimo =
                normalizarNumeroComparacion(datos.minimo) ===
                normalizarNumeroComparacion(stockMinInit);
              const mismoEstado = Number(datos.disponible) === dispInit;
              const mismasCategorias =
                catsNuevasOrdenadas.length === catsIniciales.length &&
                catsNuevasOrdenadas.every((cod, i) => cod === catsIniciales[i]);

              const haySeleccionesPendientes =
                Array.isArray(datos.seleccionesPendientes) &&
                datos.seleccionesPendientes.length > 0;

              if (
                mismoNombre &&
                mismoMinimo &&
                mismoEstado &&
                mismasCategorias &&
                !haySeleccionesPendientes
              ) {
                Swal.fire({
                  icon: "info",
                  title: "Sin cambios",
                  text: "No se realizaron modificaciones en el grupo.",
                  timer: 2800,
                  timerProgressBar: true,
                  confirmButtonColor: COLOR_BTN_PRIMARIO,
                  confirmButtonText: "Aceptar",
                });
                return;
              }
            }

            const cantCats = datos.categorias.length;
            const etiquetaCats = `${cantCats} ${cantCats === 1 ? "categoría" : "categorías"}`;
            const tituloConfirm = esEdicion
              ? "¿Guardar cambios del grupo?"
              : "¿Crear nuevo grupo?";
            const minimoFmtConfirm =
              typeof formatearEnteroComas === "function"
                ? formatearEnteroComas(datos.minimo)
                : datos.minimo;
            const htmlConfirm = esEdicion
              ? `¿Estás seguro de actualizar el grupo <strong>${escapeHtml(datos.nombre)}</strong>?<br><small style="color:var(--color-texto-muted);">Stock mínimo: <strong>${escapeHtml(minimoFmtConfirm)}</strong> · ${etiquetaCats}</small>`
              : `¿Estás seguro de crear el grupo <strong>${escapeHtml(datos.nombre)}</strong>?<br><small style="color:var(--color-texto-muted);">Stock mínimo: <strong>${escapeHtml(minimoFmtConfirm)}</strong> · ${etiquetaCats}</small>`;

            Swal.fire({
              title: tituloConfirm,
              html: htmlConfirm,
              icon: "question",
              showCancelButton: true,
              confirmButtonColor: COLOR_BTN_PRIMARIO,
              cancelButtonColor: "#64748b",
              confirmButtonText: esEdicion
                ? "Sí, guardar cambios"
                : "Sí, crear grupo",
              cancelButtonText: "Cancelar",
              reverseButtons: true,
              focusCancel: true,
            }).then((confirmRes) => {
              if (!confirmRes.isConfirmed) return;

              Swal.fire({
                title: esEdicion ? "Guardando grupo..." : "Creando grupo...",
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => Swal.showLoading(),
              });

              const fd = new FormData();
              fd.append("accion", esEdicion ? "editar_grupo" : "crear_grupo");
              fd.append("csrf_token", csrfTokenIndex);
              fd.append("almacen", almCodigoActivo);
              if (esEdicion) fd.append("id_grupo", String(idGrupoEditar));
              fd.append("nombre", datos.nombre);
              fd.append("stock_minimo", datos.minimo);
              fd.append("disponible", datos.disponible);
              datos.categorias.forEach((cod) => fd.append("categorias[]", cod));
              if (
                Array.isArray(datos.seleccionesPendientes) &&
                datos.seleccionesPendientes.length > 0
              ) {
                fd.append(
                  "selecciones_articulos",
                  JSON.stringify(datos.seleccionesPendientes),
                );
              }

              fetch("gestionar_grupos.php", {
                method: "POST",
                headers: {
                  Accept: "application/json",
                  "X-Requested-With": "XMLHttpRequest",
                },
                body: fd,
              })
                .then((r) => r.json().then((d) => ({ ok: r.ok, data: d })))
                .then(({ ok, data }) => {
                  if (ok && data && data.exito) {
                    Swal.fire({
                      icon: "success",
                      title: esEdicion
                        ? "¡Grupo actualizado!"
                        : "¡Grupo creado!",
                      text: data.mensaje || "Operación completada.",
                      timer: 2400,
                      timerProgressBar: true,
                      showConfirmButton: false,
                    }).then(() => window.location.reload());
                  } else {
                    throw new Error(
                      (data && data.error) || "No se pudo guardar el grupo.",
                    );
                  }
                })
                .catch((err) => {
                  Swal.fire({
                    icon: "error",
                    title: "Error",
                    text:
                      (err && err.message) ||
                      "No se pudo completar la operación.",
                    confirmButtonColor: COLOR_BTN_PRIMARIO,
                  });
                });
            });
          });
        })
        .catch((err) => {
          Swal.fire({
            icon: "error",
            title: "Error",
            text:
              (err && err.message) ||
              "No se pudo abrir el formulario de grupo.",
            confirmButtonColor: COLOR_BTN_PRIMARIO,
          });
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
          const url = `consultar_articulo.php?desglose=1&grupo=${encodeURIComponent(idGrupo)}&alm=${encodeURIComponent(almacenParam || almCodigoActivo || "")}`;
          fetch(url, { headers: { Accept: "application/json" } })
            .then((r) => r.json())
            .then((data) => {
              if (!data || !data.exito) {
                throw new Error(
                  (data && data.error) ||
                    "No se pudo cargar el desglose del grupo.",
                );
              }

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
                const thAlms = almacenes
                  .map((codAlm) => {
                    const nomAlm = almNombres[codAlm] || "";
                    return (
                      `<th class="col-numerica">${escapeHtml(nomAlm ? `${nomAlm} (${codAlm})` : codAlm)}</th>` +
                      `<th class="col-numerica" title="Prom. Costo ${escapeHtml(nomAlm || codAlm)} (${escapeHtml(codAlm)})">Prom. Costo (${escapeHtml(codAlm)})</th>`
                    );
                  })
                  .join("");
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
                    const totStockAlm = {};
                    const totCostoSumaAlm = {};
                    const totCostoCntAlm = {};
                    almacenes.forEach((codAlm) => {
                      totStockAlm[codAlm] = 0;
                      totCostoSumaAlm[codAlm] = 0;
                      totCostoCntAlm[codAlm] = 0;
                    });
                    let totStockCat = 0;
                    let totCostoSumaCat = 0;
                    let totCostoCntCat = 0;
                    const uCat =
                      cat.unidad_medida && cat.unidad_medida !== "MIX"
                        ? cat.unidad_medida
                        : "";

                    rowsHtml = arts
                      .map((a) => {
                        const tdsAlm = almacenes
                          .map((codAlm) => {
                            const stObj = (a.stock_por_almacen &&
                              a.stock_por_almacen[codAlm]) || {
                              valor: 0,
                              formateado: "",
                              costo_dolar: null,
                              costo_dolar_formateado: "",
                              costo_dolar_suma: 0,
                              costo_dolar_cnt: 0,
                            };
                            const valAlm = Number(stObj.valor) || 0;
                            totStockAlm[codAlm] += valAlm;
                            totCostoSumaAlm[codAlm] +=
                              Number(stObj.costo_dolar_suma) || 0;
                            totCostoCntAlm[codAlm] +=
                              Number(stObj.costo_dolar_cnt) || 0;
                            const txtAlm = formatearStockOCero(
                              valAlm,
                              stObj.formateado || "",
                              a.unidad_medida || "",
                            );
                            const clsCero =
                              Math.abs(valAlm) < 0.000001
                                ? " desglose-valor-cero"
                                : "";
                            const txtCostoAlm = formatearCostoDolar(
                              stObj.costo_dolar,
                              stObj.costo_dolar_formateado || "",
                            );
                            const clsCeroCostoAlm =
                              txtCostoAlm === "-" ? " desglose-valor-cero" : "";
                            return (
                              `<td class="col-numerica${clsCero}">${escapeHtml(txtAlm)}</td>` +
                              `<td class="col-numerica${clsCeroCostoAlm}">${escapeHtml(txtCostoAlm)}</td>`
                            );
                          })
                          .join("");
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

                    const tdsFootAlm = almacenes
                      .map((codAlm) => {
                        const promAlm =
                          totCostoCntAlm[codAlm] > 0
                            ? totCostoSumaAlm[codAlm] / totCostoCntAlm[codAlm]
                            : null;
                        return (
                          `<td class="col-numerica">${escapeHtml(formatearStockOCero(totStockAlm[codAlm], "", uCat))}</td>` +
                          `<td class="col-numerica">${escapeHtml(formatearCostoDolar(promAlm))}</td>`
                        );
                      })
                      .join("");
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
          const url = `gestionar_articulos_categoria.php?accion=listar_pendientes&alm=${encodeURIComponent(almCodigoActivo)}`;
          fetch(url, {
            headers: {
              Accept: "application/json",
              "X-Requested-With": "XMLHttpRequest",
            },
          })
            .then(async (r) => {
              const data = await r.json();
              if (!r.ok || !data || !data.exito) {
                throw new Error(
                  (data && data.error) ||
                    "No se pudieron consultar los artículos pendientes.",
                );
              }
              return data;
            })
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

              const thAlms = almacenes
                .map((codAlm) => {
                  const nomAlm = String(almNombres[codAlm] || "").trim();
                  const thStock = !nomAlm
                    ? `<th class="desglose-col-num">Stock ${escapeHtml(codAlm)}</th>`
                    : `<th class="desglose-col-num desglose-th-almacen"><span class="desglose-th-alm-nombre">${escapeHtml(nomAlm)}</span><span class="desglose-th-alm-cod">(${escapeHtml(codAlm)})</span></th>`;
                  const thCosto = `<th class="desglose-col-num desglose-th-almacen" title="Prom. Costo (${escapeHtml(codAlm)})"><span class="desglose-th-alm-nombre">Prom. Costo</span><span class="desglose-th-alm-cod">(${escapeHtml(codAlm)})</span></th>`;
                  return thStock + thCosto;
                })
                .join("");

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

                    const tdsAlm = almacenes
                      .map((codAlm) => {
                        const infoAlm =
                          a.stock_por_almacen && a.stock_por_almacen[codAlm];
                        const val = infoAlm ? Number(infoAlm.valor) || 0 : 0;
                        const txt = formatearStockOCero(
                          val,
                          infoAlm && infoAlm.formateado
                            ? infoAlm.formateado
                            : "",
                          a.unidad_medida || "",
                        );
                        const clsCero =
                          Math.abs(val) < 0.000001
                            ? " desglose-valor-cero"
                            : "";
                        const txtCostoAlm = formatearCostoDolar(
                          infoAlm ? infoAlm.costo_dolar : null,
                          infoAlm && infoAlm.costo_dolar_formateado
                            ? infoAlm.costo_dolar_formateado
                            : "",
                        );
                        const clsCostoAlm =
                          txtCostoAlm === "-" ? " desglose-valor-cero" : "";
                        return (
                          `<td class="desglose-col-num${clsCero}">${escapeHtml(txt)}</td>` +
                          `<td class="desglose-col-num${clsCostoAlm}">${escapeHtml(txtCostoAlm)}</td>`
                        );
                      })
                      .join("");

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
                        <td>${grupoTxt}</td>
                        <td>${escapeHtml(catTxt)}</td>
                        <td class="catalogo-celda-codigo">${escapeHtml(a.art_codigo)}</td>
                        <td class="catalogo-celda-nombre">${escapeHtml(a.art_nombre)}</td>
                        ${tdsAlm}
                        <td class="desglose-col-num desglose-col-total${clsTot}">${escapeHtml(txtTot)}</td>
                        <td class="desglose-col-num${clsCostoPend}">${escapeHtml(txtCostoPend)}</td>
                        <td style="white-space:nowrap;font-size:12px;">${escapeHtml(a.fecha_deteccion || "-")}</td>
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
                            <th>Grupo</th>
                            <th>Categoría</th>
                            <th class="catalogo-th-codigo">Código</th>
                            <th class="catalogo-th-nombre">Artículo</th>
                            ${thAlms}
                            <th class="desglose-col-num">Stock Total</th>
                            <th class="desglose-col-num">Prom. Costo</th>
                            <th>Detectado</th>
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
                  Swal.fire({
                    icon: "success",
                    title: "¡Todo revisado!",
                    text:
                      resp.mensaje ||
                      "No quedan artículos pendientes de revisión.",
                    timer: 2200,
                    showConfirmButton: false,
                  });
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
                const btnTodos = ev.target.closest
                  ? ev.target.closest(".js-pend-sel-todos")
                  : null;
                if (btnTodos) {
                  ev.preventDefault();
                  seleccionPend.forEach((_v, k) => seleccionPend.set(k, true));
                  renderizarTablaPendientes();
                  return;
                }

                const btnNinguno = ev.target.closest
                  ? ev.target.closest(".js-pend-sel-ninguno")
                  : null;
                if (btnNinguno) {
                  ev.preventDefault();
                  seleccionPend.forEach((_v, k) => seleccionPend.set(k, false));
                  renderizarTablaPendientes();
                  return;
                }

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

    const btnRevisarPendientes = document.getElementById(
      "btn-revisar-pendientes",
    );
    if (btnRevisarPendientes) {
      btnRevisarPendientes.addEventListener("click", abrirModalPendientes);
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

        Swal.fire({
          title: "¿Asignar categoría al grupo?",
          html: `¿Estás seguro de mover la categoría ${textoCat} al grupo <strong>${escapeHtml(grupoNombreNuevo)}</strong>?<br><small style="color:#64748b;">Su stock pasará a sumarse dentro de ese grupo y se evaluará con el stock mínimo del grupo.</small>`,
          icon: "question",
          showCancelButton: true,
          confirmButtonColor: COLOR_BTN_PRIMARIO,
          cancelButtonColor: "#64748b",
          confirmButtonText: "Sí, asignar",
          cancelButtonText: "Cancelar",
          reverseButtons: true,
          focusCancel: true,
        }).then((result) => {
          if (!result.isConfirmed) return;

          Swal.fire({
            title: "Asignando al grupo...",
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => Swal.showLoading(),
          });

          const fd = new FormData();
          fd.append("accion", "asignar_grupo");
          fd.append("csrf_token", csrfTokenIndex);
          fd.append("almacen", almCodigoActivo);
          fd.append("lin_codigo", linCodigo);
          fd.append("id_grupo", idGrupoNuevo);

          fetch("gestionar_grupos.php", {
            method: "POST",
            headers: {
              Accept: "application/json",
              "X-Requested-With": "XMLHttpRequest",
            },
            body: fd,
          })
            .then((r) => r.json().then((d) => ({ ok: r.ok, data: d })))
            .then(({ ok, data }) => {
              if (ok && data && data.exito) {
                Swal.fire({
                  icon: "success",
                  title: "¡Categoría asignada!",
                  text: data.mensaje || "Cambio guardado.",
                  timer: 2400,
                  timerProgressBar: true,
                  showConfirmButton: false,
                }).then(() => window.location.reload());
              } else {
                throw new Error(
                  (data && data.error) || "No se pudo asignar la categoría.",
                );
              }
            })
            .catch((err) => {
              Swal.fire({
                icon: "error",
                title: "Error",
                text:
                  (err && err.message) || "No se pudo completar la operación.",
                confirmButtonColor: COLOR_BTN_PRIMARIO,
              });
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
        !href.startsWith("index.php") &&
        !href.startsWith("?") &&
        !href.startsWith("#")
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
