// JavaScript compartido para formularios de artículos (crear.php y editar.php)
// Conserva selectores, validaciones, autocompletado y catálogo interactivo.

let consultaArticuloAbortController = null;

/**
 * Renderiza en el DOM la información de stock, clasificación y estado de un artículo.
 *
 * @param {Object|null} data Datos devueltos por consultar_articulo.php
 * @param {Object} [opciones] Configuración opcional
 */
function renderInfoArticulo(data, opciones = {}) {
  const infoContainer = document.getElementById("info_articulo");
  const sufijoUme = document.getElementById("sufijo-unidad-minimo");
  const esPorCategoria = Boolean(
    opciones.esPorCategoria || (data && data.modo_monitoreo === "categoria"),
  );

  const inputCat = document.getElementById("art_categoria");
  const inputFam = document.getElementById("art_familia");
  const inputTfa = document.getElementById("art_tipo_familia");

  if (!data || !infoContainer) {
    if (infoContainer) infoContainer.innerHTML = "";
    if (sufijoUme) sufijoUme.textContent = "";
    if (inputCat) inputCat.value = "";
    if (inputFam) inputFam.value = "";
    if (inputTfa) inputTfa.value = "";
    return;
  }

  if (!data.encontrado) {
    const msgNoEncontrado = esPorCategoria
      ? "Esta categoría no existe en el catálogo maestro (mae_linea)."
      : "Este artículo no existe en el catálogo maestro.";
    infoContainer.innerHTML =
      '<span class="badge badge-alerta badge-sm">No encontrado</span>' +
      (opciones.modo === "editar"
        ? ` <span class="alerta-articulo-error">${msgNoEncontrado}</span>`
        : "");
    if (sufijoUme) sufijoUme.textContent = "";
    if (inputCat) inputCat.value = "";
    if (inputFam) inputFam.value = "";
    if (inputTfa) inputTfa.value = "";
    return;
  }

  if (inputCat) inputCat.value = data.categoria || "";
  if (inputFam) inputFam.value = data.fam_nombre || "";
  if (inputTfa) inputTfa.value = data.tfa_nombre || "";

  const umeTexto = data.unidad_medida || "";
  if (sufijoUme) sufijoUme.textContent = umeTexto;

  const nombreHtml = `<span class="articulo-nombre-destacado">${escapeHtml(data.art_nombre || "")}</span>`;
  const stockTexto =
    data.stock_actual_formateado ||
    (data.stock_actual !== null && data.stock_actual !== undefined
      ? formatearNumeroDesglose(data.stock_actual, data.unidad_medida || "")
      : "0");
  const cantArticulos = Number(data.cant_articulos) || 0;
  const sufijoCant = esPorCategoria
    ? ` (${cantArticulos} ${cantArticulos === 1 ? "artículo" : "artículos"})`
    : "";
  const stockHtml = `<span class="articulo-stock-tag">Stock real: <strong>${escapeHtml(stockTexto)}</strong>${escapeHtml(sufijoCant)}</span>`;

  let estadoBadge = "";
  if (
    opciones.modo === "editar" &&
    opciones.codigoOriginal &&
    data.art_codigo === opciones.codigoOriginal
  ) {
    estadoBadge =
      '<span class="badge badge-activo badge-sm">En uso actualmente</span>';
  } else if (data.registrado) {
    if (data.disponible === 1) {
      estadoBadge = `<span class="badge badge-alerta badge-sm">${esPorCategoria ? "Ya está registrada" : "Ya está registrado"}</span>`;
    } else {
      const txt =
        opciones.modo === "crear"
          ? esPorCategoria
            ? "Inactiva (se reactivará)"
            : "Inactivo (se reactivará)"
          : esPorCategoria
            ? "Ya registrada (Inactiva)"
            : "Ya registrado (Inactivo)";
      estadoBadge = `<span class="badge badge-inactivo badge-sm">${txt}</span>`;
    }
  }

  infoContainer.innerHTML = `
        <div class="info-articulo-fila">
            ${estadoBadge}
            ${nombreHtml}
            ${stockHtml}
        </div>
    `;
}

/**
 * Consulta un artículo o categoría al backend (consultar_articulo.php) y actualiza la vista.
 *
 * @param {string} codigo Código de artículo o categoría
 * @param {string} almCodigo Código del almacén activo
 * @param {Object} [opciones]
 * @returns {Promise<Object|null>}
 */
function consultarArticulo(codigo, almCodigo, opciones = {}) {
  codigo = (codigo || "").trim();
  const esPorCategoria = Boolean(opciones.esPorCategoria);
  const infoContainer = document.getElementById("info_articulo");
  const artInput = document.getElementById("art_codigo");

  if (!codigo) {
    if (consultaArticuloAbortController) {
      consultaArticuloAbortController.abort();
      consultaArticuloAbortController = null;
    }
    renderInfoArticulo(null, opciones);
    if (opciones.onData) opciones.onData(null);
    return Promise.resolve(null);
  }

  if (infoContainer) {
    infoContainer.innerHTML = `<span class="texto-buscando">${esPorCategoria ? "Buscando categoría..." : "Buscando artículo..."}</span>`;
  }

  if (consultaArticuloAbortController) {
    consultaArticuloAbortController.abort();
  }
  consultaArticuloAbortController = new AbortController();

  const url = appUrl(
    `api/consultar_articulo.php?codigo=${encodeURIComponent(codigo)}&alm=${encodeURIComponent(almCodigo || "")}`,
  );

  return fetch(url, { signal: consultaArticuloAbortController.signal })
    .then((res) => res.json())
    .then((data) => {
      if (artInput && artInput.value.trim() !== codigo) {
        return null;
      }
      renderInfoArticulo(data, opciones);
      if (opciones.onData) opciones.onData(data);
      return data;
    })
    .catch((err) => {
      if (err && err.name === "AbortError") {
        return null;
      }
      if (infoContainer) infoContainer.innerHTML = "";
      if (opciones.onData) opciones.onData(null);
      return null;
    });
}


/**
 * Inicializa el comportamiento de un formulario de artículo (crear o editar).
 *
 * @param {Object} config
 * @param {'crear'|'editar'} config.modo
 * @param {string} config.almCodigo Código del almacén actual
 * @param {string} [config.almNombre] Nombre descriptivo del almacén
 * @param {string} [config.artOriginal] Código original del artículo (en edición)
 * @param {string} [config.artNombre] Nombre original del artículo (en edición)
 */
function iniciarFormularioArticulo(config) {
  const modo = config.modo || "crear";
  const almCodigo = config.almCodigo || "";
  const almEtiqueta = config.almEtiqueta || almCodigo;
  const almNombre = config.almNombre || "";
  const artOriginal = config.artOriginal || "";
  const nombreOriginal = config.artNombre || "";
  const esPorCategoria = Boolean(config.esPorCategoria);

  // Si la página tiene botón para el modal de catálogo, vincular función global
  window.abrirModalCatalogo = function () {
    mostrarModalCatalogo(almCodigo, almNombre, almEtiqueta, esPorCategoria);
  };

  const form = document.querySelector(".formulario");
  const artInput = document.getElementById("art_codigo");
  let debounceTimer = null;
  let currentArtData = null;

  function crearSelectorArticulosFormulario() {
    const bloqueEl = document.getElementById("bloque-articulos-categoria");
    const listaEl = document.getElementById("lista-articulos-cat-form");
    const resumenEl = document.getElementById("form-articulos-resumen");
    const filtroEl = document.getElementById("filtro-articulos-cat-form");
    const btnTodosEl = document.getElementById("btn-form-arts-todos");
    const btnNingunoEl = document.getElementById("btn-form-arts-ninguno");
    const hiddenEnviada = document.getElementById(
      "articulos_seleccion_enviada",
    );
    const hiddenJson = document.getElementById("articulos_seleccion_json");

    if (!esPorCategoria || !bloqueEl || !listaEl) {
      return null;
    }

    let articulosLista = [];
    let linActual = "";
    let controlExistente = false;
    let unidadCategoria = "";
    let seleccionMapa = new Map();
    let abortCtrl = null;

    function sincronizarCamposOcultos() {
      if (!hiddenEnviada || !hiddenJson) return;
      if (!linActual || articulosLista.length === 0) {
        hiddenEnviada.value = "0";
        hiddenJson.value = "[]";
        return;
      }
      const payload = articulosLista.map((a) => ({
        lin_codigo: linActual,
        art_codigo: String(a.codigo || ""),
        estado: seleccionMapa.get(String(a.codigo || ""))
          ? "ACTIVO"
          : "EXCLUIDO",
      }));
      hiddenEnviada.value = "1";
      hiddenJson.value = JSON.stringify(payload);
    }

    function renderizar() {
      const q = filtroEl
        ? String(filtroEl.value || "")
            .trim()
            .toLowerCase()
        : "";
      let marcados = 0;
      let stockSel = 0;
      const umesSel = new Set();
      const umesTodas = new Set();

      articulosLista.forEach((a) => {
        const u = String(a.unidad_medida || "");
        if (u) umesTodas.add(u);
        if (seleccionMapa.get(String(a.codigo || ""))) {
          marcados++;
          stockSel += Number(a.stock_actual) || 0;
          if (u) umesSel.add(u);
        }
      });

      const umeMostrar =
        umesSel.size === 1
          ? Array.from(umesSel)[0]
          : umesSel.size === 0 && umesTodas.size === 1
            ? Array.from(umesTodas)[0]
            : unidadCategoria !== "MIX"
              ? unidadCategoria
              : "";

      if (resumenEl) {
        const stockFmt = formatearStockOCero(stockSel, "", umeMostrar);
        resumenEl.innerHTML = `Contando <strong>${marcados}</strong> de ${articulosLista.length} · Stock seleccionado: <strong>${escapeHtml(stockFmt)}</strong>`;
      }

      const filtrados = articulosLista.filter((a) => {
        if (!q) return true;
        return (
          String(a.codigo || "")
            .toLowerCase()
            .includes(q) ||
          String(a.nombre || "")
            .toLowerCase()
            .includes(q)
        );
      });

      if (filtrados.length === 0) {
        listaEl.innerHTML =
          '<div class="form-articulos-vacio">No hay artículos que coincidan con el filtro.</div>';
      } else {
        listaEl.innerHTML = filtrados
          .map((a) => {
            const cod = String(a.codigo || "");
            const checked = Boolean(seleccionMapa.get(cod));
            const est = String(a.estado_articulo || "").toUpperCase();
            let badgeHtml = "";
            if (controlExistente) {
              if (est === "PENDIENTE") {
                badgeHtml =
                  '<span class="badge-art-estado badge-art-pendiente">Pendiente</span>';
              } else if (est === "EXCLUIDO") {
                badgeHtml =
                  '<span class="badge-art-estado badge-art-excluido">Excluido</span>';
              } else {
                badgeHtml =
                  '<span class="badge-art-estado badge-art-activo">Activo</span>';
              }
            }
            const stockTxt = formatearStockOCero(
              Number(a.stock_actual) || 0,
              a.stock_formateado || "",
              a.unidad_medida || "",
            );
            return `
              <label class="form-articulos-item${checked ? "" : " form-articulos-item-off"}">
                <input type="checkbox" class="chk-art-contar js-form-chk-art" data-art="${escapeHtml(cod)}" ${checked ? "checked" : ""}>
                <span class="form-articulos-cod">${escapeHtml(cod)}</span>
                <span class="form-articulos-nom">${escapeHtml(a.nombre || "")}</span>
                ${badgeHtml}
                <span class="form-articulos-stock">${escapeHtml(stockTxt)}</span>
              </label>
            `;
          })
          .join("");
      }

      sincronizarCamposOcultos();
    }

    function limpiar() {
      if (abortCtrl) {
        abortCtrl.abort();
        abortCtrl = null;
      }
      articulosLista = [];
      linActual = "";
      seleccionMapa = new Map();
      bloqueEl.style.display = "none";
      listaEl.innerHTML = "";
      if (resumenEl) resumenEl.innerHTML = "";
      if (filtroEl) filtroEl.value = "";
      sincronizarCamposOcultos();
    }

    function cargar(linCodigo) {
      const cod = String(linCodigo || "").trim();
      if (!cod) {
        limpiar();
        return;
      }
      if (abortCtrl) abortCtrl.abort();
      abortCtrl = new AbortController();

      linActual = cod;
      bloqueEl.style.display = "block";
      if (resumenEl)
        resumenEl.textContent = "Cargando artículos de la categoría...";
      listaEl.innerHTML = '<div class="form-articulos-vacio">Cargando...</div>';

      const params = new URLSearchParams({
        desglose: "1",
        alm: almCodigo,
        codigo: cod,
      });

      fetchJson(appUrl(`api/consultar_articulo.php?${params.toString()}`), {
        signal: abortCtrl.signal,
      })
        .then((data) => {
          if (!data.tabla_articulos_disponible) {
            limpiar();
            return;
          }

          articulosLista = Array.isArray(data.articulos) ? data.articulos : [];
          controlExistente = Boolean(data.control_articulos_activo);
          unidadCategoria = String(data.unidad_medida || "");

          if (articulosLista.length === 0) {
            limpiar();
            return;
          }

          seleccionMapa = new Map();
          articulosLista.forEach((a) => {
            const c = String(a.codigo || "");
            if (!c) return;
            if (controlExistente) {
              seleccionMapa.set(
                c,
                String(a.estado_articulo || "").toUpperCase() === "ACTIVO",
              );
            } else {
              seleccionMapa.set(c, true);
            }
          });

          if (filtroEl) filtroEl.value = "";
          renderizar();
        })
        .catch((err) => {
          if (err && err.name === "AbortError") return;
          limpiar();
        });
    }

    listaEl.addEventListener("change", function (ev) {
      const chk = ev.target.closest
        ? ev.target.closest(".js-form-chk-art")
        : null;
      if (!chk) return;
      const c = String(chk.dataset.art || "");
      if (c) {
        seleccionMapa.set(c, Boolean(chk.checked));
        renderizar();
      }
    });

    if (filtroEl) {
      filtroEl.addEventListener("input", renderizar);
      filtroEl.addEventListener("search", renderizar);
    }

    if (btnTodosEl) {
      btnTodosEl.addEventListener("click", function () {
        articulosLista.forEach((a) => {
          const c = String(a.codigo || "");
          if (c) seleccionMapa.set(c, true);
        });
        renderizar();
      });
    }

    if (btnNingunoEl) {
      btnNingunoEl.addEventListener("click", function () {
        articulosLista.forEach((a) => {
          const c = String(a.codigo || "");
          if (c) seleccionMapa.set(c, false);
        });
        renderizar();
      });
    }

    return { cargar, limpiar };
  }

  const selectorArticulosForm = crearSelectorArticulosFormulario();

  if (artInput && modo === "crear") {
    artInput.addEventListener("input", function () {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(() => {
        consultarArticulo(artInput.value, almCodigo, {
          modo,
          codigoOriginal: artOriginal,
          esPorCategoria,
          onData: (d) => {
            currentArtData = d;
            if (selectorArticulosForm) {
              if (d && d.encontrado && d.art_codigo) {
                selectorArticulosForm.cargar(d.art_codigo);
              } else {
                selectorArticulosForm.limpiar();
              }
            }
          },
        });
      }, 300);
    });

    if (artInput.value.trim() !== "") {
      consultarArticulo(artInput.value, almCodigo, {
        modo,
        codigoOriginal: artOriginal,
        esPorCategoria,
        onData: (d) => {
          currentArtData = d;
          if (selectorArticulosForm) {
            if (d && d.encontrado && d.art_codigo) {
              selectorArticulosForm.cargar(d.art_codigo);
            } else {
              selectorArticulosForm.limpiar();
            }
          }
        },
      });
    }
  } else if (modo === "editar" && selectorArticulosForm && artOriginal) {
    selectorArticulosForm.cargar(artOriginal);
  }

  // Formateo automático con separador de miles en Stock mínimo (crear y editar)
  const selectGrupo = document.getElementById("id_grupo");
  const inputStockMin = document.getElementById("stock_minimo");
  const avisoGrupo = document.getElementById("aviso-stock-grupo");

  if (inputStockMin && typeof vincularInputEnteroConComas === "function") {
    vincularInputEnteroConComas(inputStockMin);
  }

  // Sincronización compartida: si se elige un grupo en crear.php o editar.php,
  // deshabilitar el campo Stock mínimo porque lo controla el grupo.
  if (selectGrupo && inputStockMin) {
    let stockIndividualPrevio = inputStockMin.value;

    function sincronizarEstadoStockPorGrupo() {
      const tieneGrupo = selectGrupo.value !== "";
      if (tieneGrupo) {
        if (!inputStockMin.disabled) {
          stockIndividualPrevio = inputStockMin.value;
        }
        const opt = selectGrupo.options[selectGrupo.selectedIndex];
        const rawGrpStock =
          opt && opt.dataset.stockMinimo
            ? opt.dataset.stockMinimo
            : stockIndividualPrevio || "0";
        inputStockMin.value =
          typeof formatearEnteroComas === "function"
            ? formatearEnteroComas(rawGrpStock)
            : rawGrpStock;
        inputStockMin.disabled = true;
        inputStockMin.required = false;
        if (avisoGrupo) avisoGrupo.style.display = "block";
      } else {
        inputStockMin.disabled = false;
        inputStockMin.required = true;
        inputStockMin.value =
          typeof formatearEnteroComas === "function"
            ? formatearEnteroComas(stockIndividualPrevio)
            : stockIndividualPrevio;
        if (avisoGrupo) avisoGrupo.style.display = "none";
      }
    }

    selectGrupo.addEventListener("change", sincronizarEstadoStockPorGrupo);
    sincronizarEstadoStockPorGrupo();
  }

  if (!form) return;

  let confirmado = false;

  form.addEventListener("submit", function (e) {
    if (confirmado) return;

    if (!form.checkValidity()) {
      form.reportValidity();
      return;
    }

    e.preventDefault();

    const artCodigo = artInput ? artInput.value.trim() : "";

    if (modo === "editar") {
      // En modo edición: el código es readonly y su nombre original ya vino renderizado
      if (nombreOriginal === "") {
        swalEntendido(
          "error",
          esPorCategoria ? "Categoría no encontrada" : "Artículo no encontrado",
          esPorCategoria
            ? `La categoría <strong>${escapeHtml(artCodigo)}</strong> no existe en el catálogo maestro (mae_linea).<br><br>No se puede asociar una alerta a una categoría inexistente.`
            : `El artículo <strong>${escapeHtml(artCodigo)}</strong> no existe en el catálogo maestro.<br><br>No se puede asociar una alerta a un artículo inexistente.`,
        );
        return;
      }

      const detalleArticulo = `<br><span class="swal-articulo-subtitulo">${escapeHtml(nombreOriginal)}</span>`;
      const textoObjetivoEdit = esPorCategoria ? "la categoría" : "el artículo";

      swalConfirmar({
        title: "¿Guardar cambios?",
        html: `¿Estás seguro de que deseas actualizar la configuración para ${textoObjetivoEdit} <strong>${escapeHtml(artCodigo)}</strong>?${detalleArticulo}`,
        confirmButtonText: "Sí, guardar cambios",
      }).then((result) => {
        if (result.isConfirmed) {
          confirmado = true;
          mostrarGuardando(
            "Actualizando registro...",
            "Guardando los cambios en la base de datos.",
          );
          form.submit();
        }
      });
      return;
    }

    // Modo CREAR
    const procesarConfirmacion = (data) => {
      if (
        !data ||
        typeof data !== "object" ||
        typeof data.encontrado !== "boolean"
      ) {
        swalError(
          esPorCategoria
            ? "No se pudo consultar la categoría"
            : "No se pudo consultar el artículo",
          "No se recibió una respuesta válida del servidor. Intenta nuevamente.",
        );
        return;
      }

      const artNombre =
        data.encontrado && data.art_nombre ? data.art_nombre : "";

      const estaRegistrado = data.registrado;
      const disponible = data.disponible;
      const noEncontrado = !data.encontrado;

      // 1. Ya registrado y activo en cfg_alerta_stock_articulo / cfg_alerta_stock_categoria
      if (estaRegistrado && disponible === 1) {
        swalEntendido(
          "warning",
          esPorCategoria ? "Categoría ya registrada" : "Artículo ya registrado",
          `${esPorCategoria ? "La categoría" : "El artículo"} <strong>${escapeHtml(artCodigo)}</strong>${artNombre ? `<br><small class="swal-articulo-subtitulo">${escapeHtml(artNombre)}</small>` : ""}<br><br><span class="swal-articulo-alerta">Ya cuenta con una configuración activa registrada.</span>`,
        );
        return;
      }

      // 2. Ya registrado pero inactivo (reactivación o mantener inactivo)
      if (estaRegistrado && disponible === 0) {
        const dispSelect = document.getElementById("disponible");
        const seraActivo = dispSelect ? dispSelect.value === "1" : true;
        const accionTexto = seraActivo
          ? esPorCategoria
            ? "reactivarla como <strong>activa</strong>"
            : "reactivarlo como <strong>activo</strong>"
          : esPorCategoria
            ? "actualizarla manteniéndola como <strong>inactiva</strong>"
            : "actualizarlo manteniéndolo como <strong>inactivo</strong>";

        swalConfirmar({
          title: seraActivo
            ? "¿Reactivar configuración?"
            : "¿Actualizar configuración?",
          html: `${esPorCategoria ? "La categoría" : "El artículo"} <strong>${escapeHtml(artCodigo)}</strong>${artNombre ? `<br><small class="swal-articulo-subtitulo">${escapeHtml(artNombre)}</small>` : ""}<br><br>Ya se encuentra ${esPorCategoria ? "registrada pero está <strong>inactiva</strong>" : "registrado pero está <strong>inactivo</strong>"}.<br>¿Deseas ${accionTexto} con el nuevo stock mínimo?`,
          confirmButtonText: seraActivo ? "Sí, reactivar" : "Sí, guardar",
        }).then((result) => {
          if (result.isConfirmed) {
            ejecutarEnvio();
          }
        });
        return;
      }

      // 3. No encontrado en el catálogo maestro
      if (noEncontrado) {
        swalEntendido(
          "error",
          esPorCategoria ? "Categoría no encontrada" : "Artículo no encontrado",
          `${esPorCategoria ? "La categoría" : "El artículo"} <strong>${escapeHtml(artCodigo)}</strong> no existe en el catálogo.<br><br>No se puede registrar una configuración de stock mínimo para ${esPorCategoria ? "una categoría inexistente" : "un artículo inexistente"}.<br>Utiliza el botón <strong>"Buscar en catálogo"</strong> para seleccionar ${esPorCategoria ? "una categoría válida" : "un artículo válido"}.`,
        );
        return;
      }

      // 4. Caso normal: encontrado y no registrado
      const detalleArticulo = artNombre
        ? `<span class="swal-articulo-destacado">${escapeHtml(artNombre)}</span>`
        : "";

      swalConfirmar({
        title: "¿Guardar nuevo registro?",
        html: `¿Estás seguro de que deseas registrar esta configuración para ${esPorCategoria ? "la categoría" : "el artículo"} <strong>${detalleArticulo}<br>${escapeHtml(artCodigo)}</strong>?`,
        confirmButtonText: "Sí, guardar",
      }).then((result) => {
        if (result.isConfirmed) {
          ejecutarEnvio();
        }
      });
    };

    function ejecutarEnvio() {
      confirmado = true;
      mostrarGuardando(
        "Guardando registro...",
        `Registrando ${esPorCategoria ? "categoría" : "artículo"} y stock mínimo en la base de datos.`,
      );
      form.submit();
    }

    if (currentArtData && currentArtData.art_codigo === artCodigo) {
      procesarConfirmacion(currentArtData);
    } else {
      consultarArticulo(artCodigo, almCodigo, {
        modo,
        codigoOriginal: artOriginal,
        esPorCategoria,
      }).then((data) => {
        currentArtData = data;
        procesarConfirmacion(data);
      });
    }
  });
}

