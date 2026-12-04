// Utilidades compartidas por todas las páginas (diseño unificado negro/blanco).

const COLOR_BTN_PRIMARIO = '#111318';
const COLOR_BTN_CANCELAR = '#64748b';

// Sincronizar modo oscuro antes de renderizar para evitar parpadeos
(function () {
    try {
        const modo = localStorage.getItem('dark_mode');
        if (modo === 'true') {
            document.documentElement.classList.add('dark-mode');
        } else if (modo === 'false') {
            document.documentElement.classList.remove('dark-mode');
        }
    } catch (_) {}
})();

// Alternar modo oscuro / claro compartido globalmente en todas las páginas
function toggleDarkMode(e) {
    if (e) e.preventDefault();
    const html = document.documentElement;
    const esOscuro = html.classList.toggle('dark-mode');
    const valor = esOscuro ? 'true' : 'false';

    document.cookie = "dark_mode=; path=" + window.location.pathname + "; expires=Thu, 01 Jan 1970 00:00:00 UTC;";
    const subpath = window.location.pathname.substring(0, window.location.pathname.lastIndexOf('/'));
    if (subpath) {
        document.cookie = "dark_mode=; path=" + subpath + "; expires=Thu, 01 Jan 1970 00:00:00 UTC;";
        document.cookie = "dark_mode=; path=" + subpath + "/; expires=Thu, 01 Jan 1970 00:00:00 UTC;";
    }

    document.cookie = `dark_mode=${valor}; path=/; max-age=2592000; SameSite=Lax`;
    try {
        localStorage.setItem('dark_mode', valor);
    } catch (_) {}
}

// Escapa texto para insertarlo de forma segura en HTML
function escapeHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto || '';
    return div.innerHTML;
}

// Aviso con un único botón "Entendido" (color unificado)
function swalEntendido(icon, title, html) {
    return Swal.fire({
        icon: icon,
        title: title,
        html: html,
        confirmButtonColor: COLOR_BTN_PRIMARIO,
        confirmButtonText: 'Entendido'
    });
}

// Helper reutilizable para peticiones AJAX que devuelven JSON
function fetchJson(url, opciones = {}) {
    const headers = Object.assign(
        { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        opciones.headers || {}
    );
    return fetch(url, Object.assign({}, opciones, { headers }))
        .then((r) => r.json().then((data) => ({ ok: r.ok, status: r.status, data })).catch(() => ({
            ok: false,
            status: r.status,
            data: { exito: false, error: 'Respuesta inválida del servidor.' }
        })));
}

// Helper reutilizable para confirmaciones estándar con botones unificados
function swalConfirmar(opts) {
    return Swal.fire({
        title: opts.title || '¿Estás seguro?',
        html: opts.html || undefined,
        text: opts.text || undefined,
        icon: opts.icon || 'question',
        showCancelButton: true,
        confirmButtonColor: COLOR_BTN_PRIMARIO,
        cancelButtonColor: COLOR_BTN_CANCELAR,
        confirmButtonText: opts.confirmText || 'Confirmar',
        cancelButtonText: opts.cancelText || 'Cancelar',
        reverseButtons: true,
        focusCancel: true
    });
}

// Modal de progreso mientras se guarda un formulario (requiere SweetAlert2)
function mostrarGuardando(titulo, detalle) {
    Swal.fire({
        title: titulo,
        html: detalle + '<br><small style="color: #64748b;">Por favor espera un momento...</small>',
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });
}

/**
 * Calcula la secuencia compacta de páginas con elipsis ('...') para barras de paginación.
 *
 * @param {number} actual Página actual (>= 1)
 * @param {number} total  Total de páginas (>= 1)
 * @returns {Array<number|string>}
 */
function calcularPaginasVisibles(actual, total) {
    if (total <= 7) {
        return Array.from({ length: total }, (_, idx) => idx + 1);
    }

    const paginas = [1];
    const inicio = Math.max(2, actual - 1);
    const fin = Math.min(total - 1, actual + 1);

    if (inicio > 2) {
        paginas.push('...');
    }
    for (let p = inicio; p <= fin; p++) {
        paginas.push(p);
    }
    if (fin < total - 1) {
        paginas.push('...');
    }

    paginas.push(total);
    return paginas;
}

/**
 * Construye el HTML de una barra de paginación compacta para modales u otros contenedores dinámicos.
 *
 * @param {Object} opts
 * @param {number} opts.pagina      Página actual (>= 1)
 * @param {number} opts.totalPaginas Total de páginas (>= 1)
 * @param {number} opts.total       Total de registros filtrados
 * @param {number} opts.porPagina   Registros por página
 * @param {string} [opts.etiquetaItem] Sustantivo en plural ('artículos', 'registros', etc.)
 * @param {string} [opts.sufijoExtra]  Texto adicional junto al resumen
 * @param {number[]} [opts.opcionesTamano]
 * @returns {string}
 */
function construirHtmlPaginacion(opts) {
    const pagina = Math.max(1, Number(opts.pagina) || 1);
    const totalPaginas = Math.max(1, Number(opts.totalPaginas) || 1);
    const total = Math.max(0, Number(opts.total) || 0);
    const porPagina = Math.max(1, Number(opts.porPagina) || 10);
    const etiqueta = opts.etiquetaItem || 'registros';
    const sufijo = opts.sufijoExtra ? ` <span class="paginacion-sufijo">${escapeHtml(opts.sufijoExtra)}</span>` : '';
    const opciones = Array.isArray(opts.opcionesTamano) ? opts.opcionesTamano : [10, 15, 25, 50];

    const inicio = total === 0 ? 0 : ((pagina - 1) * porPagina) + 1;
    const fin = total === 0 ? 0 : Math.min(total, pagina * porPagina);

    const resumenHtml = total === 0
        ? `0 ${escapeHtml(etiqueta)}${sufijo}`
        : `Mostrando <strong>${inicio}–${fin}</strong> de <strong>${total}</strong> ${escapeHtml(etiqueta)}${sufijo}`;

    const selectHtml = `
        <label class="paginacion-tamano">
            <span>Por pág.:</span>
            <select class="paginacion-select js-paginacion-tamano" aria-label="Registros por página">
                ${opciones.map(n => `<option value="${n}" ${n === porPagina ? 'selected' : ''}>${n}</option>`).join('')}
            </select>
        </label>
    `;

    const secuencia = calcularPaginasVisibles(pagina, totalPaginas);
    let botonesHtml = `
        <button type="button" class="paginacion-btn js-paginacion-btn" data-pagina="${pagina - 1}" ${pagina <= 1 ? 'disabled' : ''} aria-label="Página anterior">
            ‹ Anterior
        </button>
    `;

    secuencia.forEach(item => {
        if (item === '...') {
            botonesHtml += '<span class="paginacion-ellipsis">…</span>';
        } else if (item === pagina) {
            botonesHtml += `<button type="button" class="paginacion-btn activo" data-pagina="${item}" aria-current="page">${item}</button>`;
        } else {
            botonesHtml += `<button type="button" class="paginacion-btn js-paginacion-btn" data-pagina="${item}">${item}</button>`;
        }
    });

    botonesHtml += `
        <button type="button" class="paginacion-btn js-paginacion-btn" data-pagina="${pagina + 1}" ${pagina >= totalPaginas ? 'disabled' : ''} aria-label="Página siguiente">
            Siguiente ›
        </button>
    `;

    return `
        <div class="paginacion-contenedor paginacion-modal">
            <div class="paginacion-info">
                <span>${resumenHtml}</span>
                ${selectHtml}
            </div>
            <nav class="paginacion-controles" aria-label="Paginación">${botonesHtml}</nav>
        </div>
    `;
}

/**
 * Formatea una cantidad numérica del desglose con 3 decimales y su unidad de medida.
 *
 * @param {number|string} valor
 * @param {string} [unidad]
 * @returns {string}
 */
function formatearNumeroDesglose(valor, unidad = '') {
    const num = Number(valor) || 0;
    const fmt = num.toLocaleString('en-US', {
        minimumFractionDigits: 3,
        maximumFractionDigits: 3
    });
    return unidad ? `${fmt} ${unidad}` : fmt;
}

/**
 * Formatea una cantidad de stock mostrando '-' cuando el valor es 0
 * para evitar tablas saturadas de '0.000'.
 *
 * @param {number|string|null|undefined} valor
 * @param {string} [textoFormateado]
 * @param {string} [unidad]
 * @returns {string}
 */
function formatearStockOCero(valor, textoFormateado = '', unidad = '') {
    const num = Number(valor) || 0;
    if (Math.abs(num) < 0.000001) {
        return '-';
    }
    if (textoFormateado) {
        return textoFormateado;
    }
    return formatearNumeroDesglose(num, unidad);
}

/**
 * Resuelve el nombre descriptivo de un almacén desde el mapa devuelto por el backend.
 *
 * @param {string} codAlm
 * @param {Object} [mapaNombres]
 * @returns {string}
 */
function obtenerNombreAlmacenDesglose(codAlm, mapaNombres = {}) {
    if (!mapaNombres || typeof mapaNombres !== 'object') return '';
    const nombre = mapaNombres[codAlm];
    return typeof nombre === 'string' ? nombre.trim() : '';
}

/**
 * Renderiza la tabla HTML del desglose de artículos de una categoría dentro de un contenedor,
 * aplicando filtro de texto y el filtro booleano soloConStock.
 *
 * @param {HTMLElement|null} contenedorLista
 * @param {Object|null} datosDesglose
 * @param {Object} [opciones]
 * @param {string} [opciones.filtroTexto]
 * @param {boolean} [opciones.soloConStock]
 */
function renderizarTablaDesgloseArticulos(contenedorLista, datosDesglose, opciones = {}) {
    if (!contenedorLista || !datosDesglose) return;

    const almacenesLista = Array.isArray(datosDesglose.almacenes) ? datosDesglose.almacenes : [];
    const mapaNombres = (datosDesglose.almacenes_nombres && typeof datosDesglose.almacenes_nombres === 'object')
        ? datosDesglose.almacenes_nombres
        : {};
    const articulosTodos = Array.isArray(datosDesglose.articulos) ? datosDesglose.articulos : [];
    const soloConStock = Boolean(opciones.soloConStock);
    const termino = String(opciones.filtroTexto || '').trim().toLowerCase();

    const filtrados = articulosTodos.filter((art) => {
        if (soloConStock && (Number(art.stock_actual) || 0) <= 0) {
            return false;
        }
        if (termino !== '') {
            const cod = String(art.codigo || '').toLowerCase();
            const nom = String(art.nombre || '').toLowerCase();
            return cod.includes(termino) || nom.includes(termino);
        }
        return true;
    });

    if (filtrados.length === 0) {
        const msg = (soloConStock || termino !== '')
            ? 'No se encontraron artículos que coincidan con el filtro aplicado.'
            : 'No hay artículos con movimientos registrados en esta categoría.';
        contenedorLista.innerHTML = `<div class="catalogo-vacio">${msg}</div>`;
        return;
    }

    const totalesPorAlm = {};
    almacenesLista.forEach((a) => {
        totalesPorAlm[a] = 0;
    });
    let sumaTotalVisible = 0;
    const unidadesSet = new Set();

    let filasHtml = '';
    filtrados.forEach((art) => {
        const ume = String(art.unidad_medida || '');
        if (ume) unidadesSet.add(ume);

        const stockTotalArt = Number(art.stock_actual) || 0;
        sumaTotalVisible += stockTotalArt;

        let celdasAlmHtml = '';
        almacenesLista.forEach((codAlm) => {
            const infoAlm = art.stock_por_almacen && art.stock_por_almacen[codAlm];
            const valAlm = infoAlm ? (Number(infoAlm.valor) || 0) : 0;
            const txtAlm = formatearStockOCero(valAlm, infoAlm && infoAlm.formateado ? infoAlm.formateado : '', ume);
            totalesPorAlm[codAlm] += valAlm;
            const claseCero = Math.abs(valAlm) < 0.000001 ? ' desglose-valor-cero' : '';
            celdasAlmHtml += `<td class="desglose-col-num${claseCero}">${escapeHtml(txtAlm)}</td>`;
        });

        const txtTotalArt = formatearStockOCero(stockTotalArt, art.stock_formateado || '', ume);
        const claseCeroTot = Math.abs(stockTotalArt) < 0.000001 ? ' desglose-valor-cero' : '';

        filasHtml += `
            <tr class="fila-catalogo-modal">
                <td class="catalogo-celda-codigo">${escapeHtml(art.codigo)}</td>
                <td class="catalogo-celda-nombre">${escapeHtml(art.nombre)}</td>
                ${celdasAlmHtml}
                <td class="desglose-col-num desglose-col-total${claseCeroTot}">${escapeHtml(txtTotalArt)}</td>
            </tr>
        `;
    });

    const unidadFooter = unidadesSet.size === 1
        ? Array.from(unidadesSet)[0]
        : (datosDesglose.unidad_medida && datosDesglose.unidad_medida !== 'MIX' ? datosDesglose.unidad_medida : '');

    const thAlmacenesHtml = almacenesLista
        .map((codAlm) => {
            const nombreAlm = obtenerNombreAlmacenDesglose(codAlm, mapaNombres);
            if (!nombreAlm) {
                return `<th class="desglose-col-num">Stock ${escapeHtml(codAlm)}</th>`;
            }
            return `<th class="desglose-col-num desglose-th-almacen" title="Stock ${escapeHtml(nombreAlm)} (${escapeHtml(codAlm)})">`
                + `<span class="desglose-th-alm-nombre">${escapeHtml(nombreAlm)}</span>`
                + `<span class="desglose-th-alm-cod">(${escapeHtml(codAlm)})</span>`
                + `</th>`;
        })
        .join('');

    const tdTotalesAlmHtml = almacenesLista
        .map((codAlm) => `<td class="desglose-col-num">${escapeHtml(formatearStockOCero(totalesPorAlm[codAlm], '', unidadFooter))}</td>`)
        .join('');

    const etiquetaTotalVisibles = filtrados.length === 1
        ? '1 artículo'
        : `${filtrados.length} artículos`;

    contenedorLista.innerHTML = `
        <table class="catalogo-tabla desglose-tabla">
            <thead>
                <tr>
                    <th class="catalogo-th-codigo">Código</th>
                    <th>Artículo</th>
                    ${thAlmacenesHtml}
                    <th class="desglose-col-num">Stock Total</th>
                </tr>
            </thead>
            <tbody>${filasHtml}</tbody>
            <tfoot>
                <tr class="desglose-footer-total">
                    <td colspan="2">TOTAL (${escapeHtml(etiquetaTotalVisibles)})</td>
                    ${tdTotalesAlmHtml}
                    <td class="desglose-col-num">${escapeHtml(formatearStockOCero(sumaTotalVisible, '', unidadFooter))}</td>
                </tr>
            </tfoot>
        </table>
    `;
}

/**
 * Construye el HTML base del panel de desglose (buscador, filtro "Solo con stock" y contenedor de tabla).
 *
 * @param {string} prefijoId Prefijo único para los IDs de controles del panel
 * @param {string} [textoInicial] Texto opcional inicial dentro del contenedor de tabla
 * @returns {string}
 */
function construirHtmlPanelDesglose(prefijoId, textoInicial = '') {
    const prefijo = escapeHtml(prefijoId);
    const contenidoInicial = textoInicial
        ? `<div class="catalogo-cargando">${escapeHtml(textoInicial)}</div>`
        : '';

    return `
        <div class="catalogo-controles">
            <input type="search" id="${prefijo}-buscador" class="swal2-input catalogo-buscador" placeholder="Buscar artículo por código o nombre..." autocomplete="off">
            <button type="button" id="${prefijo}-solo-stock" class="btn btn-secundario catalogo-btn-solo-stock" aria-pressed="false" title="Mostrar únicamente artículos con stock físico mayor a cero">
                Solo con stock
            </button>
        </div>
        <div id="${prefijo}-lista" class="catalogo-lista">${contenidoInicial}</div>
    `;
}

/**
 * Inicializa el controlador reutilizable del panel de desglose de artículos por categoría.
 * Gestiona eventos de búsqueda, toggle "Solo con stock", peticiones fetch y cancelación.
 *
 * @param {string} prefijoId Prefijo usado en construirHtmlPanelDesglose()
 * @param {Object} [opciones]
 * @param {boolean} [opciones.usarCache] Si true, memoriza resultados por código mientras viva la instancia
 * @returns {{ cargar: function(string, string): void, cancelar: function(): void }}
 */
function crearControladorDesgloseCategoria(prefijoId, opciones = {}) {
    const buscadorEl = document.getElementById(`${prefijoId}-buscador`);
    const btnSoloStockEl = document.getElementById(`${prefijoId}-solo-stock`);
    const listaEl = document.getElementById(`${prefijoId}-lista`);
    const cache = opciones.usarCache ? new Map() : null;

    let datosActuales = null;
    let soloConStock = false;
    let abortController = null;

    function renderizar() {
        if (!datosActuales || !listaEl) return;
        renderizarTablaDesgloseArticulos(listaEl, datosActuales, {
            filtroTexto: buscadorEl ? buscadorEl.value : '',
            soloConStock
        });
    }

    function reiniciarControles() {
        datosActuales = null;
        soloConStock = false;
        if (buscadorEl) {
            buscadorEl.value = '';
        }
        if (btnSoloStockEl) {
            btnSoloStockEl.classList.remove('activo');
            btnSoloStockEl.setAttribute('aria-pressed', 'false');
            btnSoloStockEl.textContent = 'Solo con stock';
        }
    }

    if (buscadorEl) {
        buscadorEl.addEventListener('input', renderizar);
        buscadorEl.addEventListener('search', renderizar);
    }

    if (btnSoloStockEl) {
        btnSoloStockEl.addEventListener('click', function() {
            soloConStock = !soloConStock;
            btnSoloStockEl.classList.toggle('activo', soloConStock);
            btnSoloStockEl.setAttribute('aria-pressed', soloConStock ? 'true' : 'false');
            btnSoloStockEl.textContent = soloConStock ? '✓ Solo con stock' : 'Solo con stock';
            renderizar();
        });
    }

    function cancelar() {
        if (abortController) {
            abortController.abort();
            abortController = null;
        }
    }

    function cargar(linCodigo, almCodigo) {
        const codigo = String(linCodigo || '').trim();
        if (!codigo) return;

        cancelar();
        reiniciarControles();

        if (cache && cache.has(codigo)) {
            datosActuales = cache.get(codigo);
            renderizar();
            if (buscadorEl) {
                setTimeout(() => buscadorEl.focus(), 60);
            }
            return;
        }

        if (listaEl) {
            listaEl.innerHTML = '<div class="catalogo-cargando">Cargando artículos de la categoría...</div>';
        }

        const controller = new AbortController();
        abortController = controller;

        const params = new URLSearchParams({
            desglose: '1',
            alm: String(almCodigo || ''),
            codigo
        });

        fetch(`consultar_articulo.php?${params.toString()}`, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: controller.signal
        })
        .then(async (res) => {
            const data = await res.json();
            if (!res.ok || !data || !data.exito) {
                throw new Error((data && data.error) || 'No se pudo cargar el desglose de artículos.');
            }
            return data;
        })
        .then((data) => {
            if (controller.signal.aborted) return;
            if (abortController === controller) {
                abortController = null;
            }
            if (cache) {
                cache.set(codigo, data);
            }
            datosActuales = data;
            renderizar();
            if (buscadorEl) {
                setTimeout(() => buscadorEl.focus(), 60);
            }
        })
        .catch((err) => {
            if (err && err.name === 'AbortError') return;
            if (abortController === controller) {
                abortController = null;
            }
            if (listaEl) {
                listaEl.innerHTML = `<div class="catalogo-error">Error: ${escapeHtml((err && err.message) || 'No se pudo cargar el desglose.')}</div>`;
            }
        });
    }

    return {
        cargar,
        cancelar
    };
}
