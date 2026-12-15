<?php

declare(strict_types=1);

/**
 * Componentes compartidos y vista de tabla (escritorio) para index.php.
 * La vista móvil/tablet (barra de filtros y tarjetas) vive en tarjetas_index.php.
 */

/**
 * Renderiza los enlaces <a class="opcion-filtro"> dentro de cualquier menú desplegable de filtro.
 *
 * @param array<int, array{href: string, seleccionada: bool, texto: string, title?: ?string}> $opciones
 */
function renderOpcionesMenuFiltro(array $opciones): void
{
    foreach ($opciones as $opcion) {
        $seleccionada = !empty($opcion['seleccionada']);
        $tituloOpcion = $opcion['title'] ?? null;
        ?>
        <a
            href="<?= h($opcion['href']) ?>"
            class="opcion-filtro <?= $seleccionada ? 'seleccionada' : '' ?>"
            <?= $tituloOpcion !== null && $tituloOpcion !== '' ? 'title="' . h($tituloOpcion) . '"' : '' ?>
        >
            <span class="indicador-check"><?= $seleccionada ? '✓' : '' ?></span> <?= h($opcion['texto']) ?>
        </a>
        <?php
    }
}

/**
 * Renderiza una cabecera de tabla con menú desplegable de filtro u ordenación (escritorio).
 */
function renderThFiltro(
    string $titulo,
    string $menuId,
    bool $activo,
    string $tituloBoton,
    array $opciones,
    string $claseExtra = ''
): void {
    $clasesTh = trim('th-filtrable ' . $claseExtra);
    ?>
    <th class="<?= h($clasesTh) ?>">
        <div class="th-contenido">
            <span><?= h($titulo) ?></span>
            <button
                type="button"
                class="btn-filtro-columna <?= $activo ? 'filtro-activo' : '' ?>"
                title="<?= h($tituloBoton) ?>"
                onclick="toggleMenuFiltro(event, '<?= h($menuId) ?>')"
            >
                <svg class="icono-filtro" viewBox="0 0 16 16" width="12" height="12" fill="currentColor" aria-hidden="true">
                    <path d="M1.5 2.5a.5.5 0 0 1 .5-.5h12a.5.5 0 0 1 .38.82L9 8.24V13.5a.5.5 0 0 1-.76.42l-2-1.25A.5.5 0 0 1 6 12.25V8.24L1.62 2.82a.5.5 0 0 1-.12-.32z"/>
                </svg>
            </button>
        </div>
        <div id="<?= h($menuId) ?>" class="menu-filtro">
            <?php renderOpcionesMenuFiltro($opciones); ?>
        </div>
    </th>
    <?php
}

/**
 * Construye las opciones de ordenación numérica estándar (Por defecto / ↓ / ↑).
 *
 * @return array<int, array{href: string, seleccionada: bool, texto: string}>
 */
function construirOpcionesOrdenNumerico(
    string $ordenActual,
    string $claveDesc,
    string $claveAsc,
    callable $urlBuilder
): array {
    $activo = in_array($ordenActual, [$claveDesc, $claveAsc], true);
    return [
        [
            'href' => (string) $urlBuilder(['orden' => '', 'pagina' => '']),
            'seleccionada' => !$activo,
            'texto' => 'Por defecto',
        ],
        [
            'href' => (string) $urlBuilder(['orden' => ($ordenActual === $claveDesc ? '' : $claveDesc), 'pagina' => '']),
            'seleccionada' => ($ordenActual === $claveDesc),
            'texto' => 'De mayor a menor (↓)',
        ],
        [
            'href' => (string) $urlBuilder(['orden' => ($ordenActual === $claveAsc ? '' : $claveAsc), 'pagina' => '']),
            'seleccionada' => ($ordenActual === $claveAsc),
            'texto' => 'De menor a mayor (↑)',
        ],
    ];
}

/**
 * Renderiza una cabecera de columna numérica con menú de ordenación estándar (escritorio).
 */
function renderThOrdenNumerico(
    string $titulo,
    string $menuId,
    string $ordenActual,
    string $claveDesc,
    string $claveAsc,
    callable $urlBuilder
): void {
    $activo = in_array($ordenActual, [$claveDesc, $claveAsc], true);
    renderThFiltro(
        $titulo,
        $menuId,
        $activo,
        "Ordenar por {$titulo}",
        construirOpcionesOrdenNumerico($ordenActual, $claveDesc, $claveAsc, $urlBuilder),
        'col-numerica'
    );
}

/**
 * Normaliza los campos derivados de una fila/tarjeta de configuración para evitar duplicar lógica
 * entre la tabla de escritorio y las tarjetas móviles.
 *
 * @return array<string, mixed>
 */
function normalizarRegistroVistaIndex(array $registro, bool $esPorCategoria, array $pendientesInfo): array
{
    $pendPorCat = is_array($pendientesInfo['por_categoria'] ?? null) ? $pendientesInfo['por_categoria'] : [];
    $pendPorGrp = is_array($pendientesInfo['por_grupo'] ?? null) ? $pendientesInfo['por_grupo'] : [];

    $estaDisponible = ((int) ($registro['disponible'] ?? 1) === 1);
    $artCodigo = trim((string) ($registro['art_codigo'] ?? ''));
    $artNombre = trim((string) ($registro['art_nombre'] ?? ''));
    $almCodigo = trim((string) ($registro['alm_codigo'] ?? ''));
    $empCodigo = trim((string) ($registro['emp_codigo'] ?? ''));
    $artEncontrado = !empty($registro['mae_art_codigo']);
    $cantTotal = (int) ($registro['cant_articulos'] ?? 0);
    $cantConStock = (int) ($registro['cant_articulos_con_stock'] ?? $cantTotal);
    $cantSinStock = max(0, $cantTotal - $cantConStock);
    $esGrupo = $esPorCategoria && !empty($registro['es_grupo']) && !empty($registro['id_grupo']);
    $idGrupo = $esGrupo ? (int) $registro['id_grupo'] : 0;
    $grupoNombre = $esGrupo ? trim((string) ($registro['grupo_nombre'] ?? $artNombre)) : '';
    $catsGrupo = ($esGrupo && is_array($registro['categorias'] ?? null)) ? $registro['categorias'] : [];
    $pendientes = $esPorCategoria
        ? ($esGrupo ? (int) ($pendPorGrp[$idGrupo] ?? 0) : (int) ($pendPorCat[$artCodigo] ?? 0))
        : 0;
    $unidad = !empty($registro['unidad_medida']) ? ' ' . (string) $registro['unidad_medida'] : '';
    $stockFisico = $artEncontrado
        ? number_format((float) ($registro['stock_actual'] ?? 0), 0, '.', ',') . $unidad
        : '-';
    $stockMinimo = number_format((float) $registro['stock_minimo'], 0, '.', ',') . $unidad;
    $costoDolar = ($esPorCategoria && $artEncontrado && isset($registro['costo_dolar']) && $registro['costo_dolar'] !== null)
        ? (float) $registro['costo_dolar']
        : null;

    return [
        'registro' => $registro,
        'disponible' => $estaDisponible,
        'emp_codigo' => $empCodigo,
        'art_codigo' => $artCodigo,
        'art_nombre' => $artNombre,
        'alm_codigo' => $almCodigo,
        'encontrado' => $artEncontrado,
        'cant_total' => $cantTotal,
        'cant_con_stock' => $cantConStock,
        'cant_sin_stock' => $cantSinStock,
        'es_grupo' => $esGrupo,
        'id_grupo' => $idGrupo,
        'grupo_nombre' => $grupoNombre,
        'categorias_grupo' => $catsGrupo,
        'pendientes' => $pendientes,
        'stock_fisico' => $stockFisico,
        'stock_minimo' => $stockMinimo,
        'costo_dolar' => $costoDolar,
        'band_stock' => !empty($registro['band_stock']),
        'band_correo' => !empty($registro['band_correo']),
        'categoria' => trim((string) ($registro['categoria'] ?? '')),
        'fam_nombre' => trim((string) ($registro['fam_nombre'] ?? '')),
        'tfa_nombre' => trim((string) ($registro['tfa_nombre'] ?? '')),
    ];
}

/**
 * Renderiza el desplegable rápido de asignación a grupo para una categoría independiente.
 */
function renderSelectorGrupoRapido(string $artCodigo, string $artNombre, array $grupos): void
{
    ?>
    <div class="grupo-dropdown-wrap">
        <button
            type="button"
            class="btn-grupo-dropdown sin-grupo js-toggle-grupo-menu"
            aria-expanded="false"
            title="Asignar esta categoría a un grupo"
        >
            <span class="btn-grupo-texto">No aplica</span>
            <svg class="btn-grupo-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
        </button>
        <div class="menu-grupo-dropdown">
            <div class="menu-grupo-lista">
                <?php if (empty($grupos)): ?>
                    <div class="menu-grupo-vacio">No hay grupos creados</div>
                <?php else: ?>
                    <?php foreach ($grupos as $grpOpt): ?>
                        <button
                            type="button"
                            class="opcion-grupo-item js-asignar-grupo"
                            data-lin="<?= h($artCodigo) ?>"
                            data-lin-nombre="<?= h($artNombre) ?>"
                            data-id-grupo="<?= (int) $grpOpt['id_grupo'] ?>"
                            data-grupo-nombre="<?= h($grpOpt['nombre']) ?>"
                        >
                            <span class="indicador-check"></span>
                            <span class="opcion-grupo-nombre"><?= h($grpOpt['nombre']) ?></span>
                        </button>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="menu-grupo-divisor"></div>
            <button
                type="button"
                class="opcion-grupo-item opcion-grupo-crear js-crear-grupo-modal"
                data-lin="<?= h($artCodigo) ?>"
            >
                <span class="indicador-check">+</span>
                <span>Crear nuevo grupo</span>
            </button>
        </div>
    </div>
    <?php
}

/**
 * Renderiza la lista de categorías pertenecientes a un grupo.
 */
function renderListaCategoriasGrupo(array $catsGrupo): void
{
    if (empty($catsGrupo)) {
        echo '<span class="badge badge-sin-datos">Sin categorías asignadas</span>';
        return;
    }
    ?>
    <div class="lista-categorias-grupo">
        <?php foreach ($catsGrupo as $cg): ?>
            <div class="cat-grupo-item">
                <span class="cat-grupo-cod"><?= h($cg['lin_codigo']) ?></span>
                <span class="cat-grupo-nom"><?= h($cg['nombre']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Renderiza el botón "Ver artículos (X stock | Y sin stock)" y opcionalmente el badge de pendientes.
 */
function renderBotonVerArticulos(array $ctx, bool $incluirBadgePendientes = true): void
{
    $conStock = (int) $ctx['cant_con_stock'];
    $sinStock = (int) $ctx['cant_sin_stock'];
    $total = (int) $ctx['cant_total'];
    $pendientes = (int) $ctx['pendientes'];
    $etiqueta = "Ver artículos ({$conStock} stock | {$sinStock} sin stock)";

    if ($ctx['es_grupo']): ?>
        <button
            type="button"
            class="btn btn-desglose js-ver-desglose-grupo"
            data-grupo="<?= (int) $ctx['id_grupo'] ?>"
            data-nombre="<?= h($ctx['grupo_nombre']) ?>"
            data-almacen="<?= h($ctx['alm_codigo']) ?>"
            title="<?= $total > 0 ? "Ver artículos del grupo ({$conStock} con stock y {$sinStock} sin stock)" : 'Ver artículos del grupo' ?>"
        >
            <?= h($etiqueta) ?>
        </button>
    <?php elseif ($ctx['encontrado']): ?>
        <button
            type="button"
            class="btn btn-desglose js-ver-desglose"
            data-codigo="<?= h($ctx['art_codigo']) ?>"
            data-nombre="<?= h($ctx['art_nombre']) ?>"
            data-almacen="<?= h($ctx['alm_codigo']) ?>"
            title="<?= $total > 0 ? "Ver artículos de esta categoría ({$conStock} con stock y {$sinStock} sin stock)" : 'Ver artículos de esta categoría' ?>"
        >
            <?= h($etiqueta) ?>
        </button>
    <?php else: ?>
        <span class="badge badge-sin-datos" title="Categoría no encontrada en el catálogo">0 artículos</span>
    <?php endif;

    if ($incluirBadgePendientes && $pendientes > 0):
        $ambito = $ctx['es_grupo'] ? 'este grupo' : 'esta categoría';
        ?>
        <button
            type="button"
            class="badge-pendiente-articulos js-revisar-pendientes-fila"
            title="<?= $pendientes ?> <?= $pendientes === 1 ? 'artículo nuevo pendiente' : 'artículos nuevos pendientes' ?> de revisión en <?= $ambito ?>"
        >
            +<?= $pendientes ?> <?= $pendientes === 1 ? 'nuevo' : 'nuevos' ?>
        </button>
        <?php
    endif;
}

function renderBadgeStock(array $ctx, string $sinCatalogo = '-'): void
{
    if (!$ctx['encontrado']) {
        echo '<span class="badge badge-sin-datos" title="No existe en el catálogo maestro">' . h($sinCatalogo) . '</span>';
    } elseif ($ctx['band_stock']) {
        echo '<span class="badge badge-alerta">Alerta de stock</span>';
    } else {
        echo '<span class="badge badge-activo">Con Stock</span>';
    }
}

function renderBadgeCorreo(array $ctx): void
{
    if (!$ctx['encontrado']) {
        echo '<span class="badge badge-sin-datos" title="No existe en el catálogo maestro">-</span>';
    } elseif ($ctx['band_correo']) {
        echo '<span class="badge badge-alerta">Correo enviado</span>';
    } else {
        echo '<span class="badge badge-inactivo">Correo no enviado</span>';
    }
}

function renderBadgeEstado(bool $disponible): void
{
    echo $disponible
        ? '<span class="badge badge-activo">Disponible</span>'
        : '<span class="badge badge-inactivo">No disponible</span>';
}

function renderBotonEditarRegistro(array $ctx, string $claseBase = 'btn btn-editar', string $role = ''): void
{
    $roleHtml = $role !== '' ? ' role="' . h($role) . '"' : '';
    if ($ctx['es_grupo']): ?>
        <button type="button" class="<?= h($claseBase) ?> js-editar-grupo" data-id-grupo="<?= (int) $ctx['id_grupo'] ?>"<?= $roleHtml ?>>
            Editar
        </button>
    <?php else: ?>
        <button
            type="button"
            class="<?= h($claseBase) ?> js-editar-registro"
            data-emp="<?= h($ctx['emp_codigo']) ?>"
            data-art="<?= h($ctx['art_codigo']) ?>"
            data-alm="<?= h($ctx['alm_codigo']) ?>"<?= $roleHtml ?>
        >
            Editar
        </button>
    <?php endif;
}

/**
 * Renderiza el formulario POST para desactivar o reactivar un artículo, categoría o grupo.
 */
function renderFormCambioEstado(array $registro, bool $activar, bool $esPorCategoria = false): void
{
    $accion = $activar ? 'reactivar' : 'eliminar';
    $claseBtn = $activar ? 'btn-reactivar' : 'btn-eliminar';
    $textoBtn = $activar ? 'Reactivar' : 'Desactivar';
    ?>
    <form action="<?= h(urlPublic('api/almacenes/configuraciones/estado')) ?>" method="POST" class="form-eliminar">
        <input type="hidden" name="_method" value="PATCH">
        <input type="hidden" name="emp_codigo" value="<?= h(trim((string) $registro['emp_codigo'])) ?>">
        <input type="hidden" name="art_codigo" value="<?= h(trim((string) $registro['art_codigo'])) ?>">
        <input type="hidden" name="alm_codigo" value="<?= h(trim((string) $registro['alm_codigo'])) ?>">
        <input type="hidden" name="art_nombre" value="<?= h(trim((string) ($registro['art_nombre'] ?? ''))) ?>">
        <input type="hidden" name="categoria" value="<?= h(trim((string) ($registro['categoria'] ?? ''))) ?>">
        <input type="hidden" name="fam_nombre" value="<?= h(trim((string) ($registro['fam_nombre'] ?? ''))) ?>">
        <input type="hidden" name="tfa_nombre" value="<?= h(trim((string) ($registro['tfa_nombre'] ?? ''))) ?>">
        <input type="hidden" name="es_categoria" value="<?= $esPorCategoria ? '1' : '0' ?>">
        <?php if (!empty($registro['es_grupo']) && !empty($registro['id_grupo'])): ?>
            <input type="hidden" name="id_grupo" value="<?= (int) $registro['id_grupo'] ?>">
        <?php endif; ?>
        <input type="hidden" name="accion" value="<?= h($accion) ?>">
        <input type="hidden" name="_token" value="<?= h(generarTokenCsrf()) ?>">
        <input type="hidden" name="csrf_token" value="<?= h(generarTokenCsrf()) ?>">
        <button type="submit" class="btn <?= h($claseBtn) ?>">
            <?= h($textoBtn) ?>
        </button>
    </form>
    <?php
}

/**
 * Calcula una secuencia compacta de páginas con elipsis ('...') para la paginación del index.
 *
 * @return array<int, int|string>
 */
function calcularPaginasVisiblesIndex(int $paginaActual, int $totalPaginas): array
{
    if ($totalPaginas <= 7) {
        return range(1, max(1, $totalPaginas));
    }

    $paginas = [1];
    $inicio = max(2, $paginaActual - 1);
    $fin = min($totalPaginas - 1, $paginaActual + 1);

    if ($inicio > 2) $paginas[] = '...';
    for ($p = $inicio; $p <= $fin; $p++) $paginas[] = $p;
    if ($fin < $totalPaginas - 1) $paginas[] = '...';

    $paginas[] = $totalPaginas;
    return $paginas;
}

/**
 * Renderiza el texto de estado de filtros/búsqueda en base de datos para index.php.
 */
function renderResumenFiltrosIndex(bool $hayFiltrosActivos, string $busqueda, int $totalRegistros): void
{
    if (!$hayFiltrosActivos) {
        return;
    }

    $etiqueta = $totalRegistros === 1 ? 'registro encontrado' : 'registros encontrados';
    if ($busqueda !== '') {
        ?>
        Resultados para <strong>"<?= h($busqueda) ?>"</strong> - <strong><?= $totalRegistros ?></strong> <?= $etiqueta ?>.
        <a href="<?= h(urlPublic('')) ?>" class="busqueda-limpiar-enlace">Quitar todos los filtros</a>
        <?php
        return;
    }
    ?>
    Filtros activos en base de datos - <strong><?= $totalRegistros ?></strong> <?= $etiqueta ?>.
    <a href="<?= h(urlPublic('')) ?>" class="busqueda-limpiar-enlace">Quitar todos los filtros</a>
    <?php
}

/**
 * Renderiza las filas <tr> de la tabla de escritorio en index.php.
 */
function renderFilasTablaConfiguracion(
    array $registros,
    bool $hayFiltrosActivos,
    bool $esPorCategoria = false,
    array $grupos = [],
    array $pendientesInfo = []
): void {
    if (empty($registros)) {
        ?>
        <tr>
            <td colspan="10" class="tabla-vacia">
                <?= $hayFiltrosActivos
                    ? 'No existen configuraciones que coincidan con la búsqueda o filtros aplicados en la base de datos.'
                    : 'No existen configuraciones registradas.' ?>
            </td>
        </tr>
        <?php
        return;
    }

    $tituloNoEnc = $esPorCategoria
        ? 'La categoría no existe en el catálogo maestro (mae_linea)'
        : 'El artículo no existe en el catálogo maestro (mae_articulo)';

    foreach ($registros as $registro) {
        $ctx = normalizarRegistroVistaIndex($registro, $esPorCategoria, $pendientesInfo);
        ?>
        <tr class="<?= $ctx['disponible'] ? '' : 'fila-inactiva' ?><?= $ctx['es_grupo'] ? ' fila-es-grupo' : '' ?>"
            data-codigo="<?= h($ctx['art_codigo']) ?>"
            data-nombre="<?= h($ctx['art_nombre']) ?>"
            data-id-grupo="<?= $ctx['id_grupo'] > 0 ? $ctx['id_grupo'] : '' ?>">
            <?php if ($esPorCategoria): ?>
                <td class="celda-grupo">
                    <?php if ($ctx['es_grupo']): ?>
                        <span class="badge-grupo-nombre" title="Grupo de categorías"><?= h($ctx['grupo_nombre']) ?></span>
                    <?php else: ?>
                        <?php renderSelectorGrupoRapido($ctx['art_codigo'], $ctx['art_nombre'], $grupos); ?>
                    <?php endif; ?>
                </td>
            <?php endif; ?>

            <td class="<?= $esPorCategoria ? 'celda-categoria-principal' : '' ?>">
                <?php if ($ctx['es_grupo']): ?>
                    <?php renderListaCategoriasGrupo($ctx['categorias_grupo']); ?>
                <?php else: ?>
                    <strong>
                        <?= $ctx['encontrado'] ? h($ctx['art_nombre']) : '<span class="badge badge-alerta" title="' . h($tituloNoEnc) . '">No encontrado</span>' ?>
                    </strong>
                    <span class="articulo-titulo"><?= h($ctx['art_codigo']) ?></span>
                <?php endif; ?>
            </td>

            <?php if ($esPorCategoria): ?>
                <td class="celda-desglose">
                    <div class="celda-desglose-wrap">
                        <?php renderBotonVerArticulos($ctx, true); ?>
                    </div>
                </td>
            <?php else: ?>
                <td><?= ($ctx['encontrado'] && $ctx['categoria'] !== '') ? '<span class="texto-clasificacion">' . h($ctx['categoria']) . '</span>' : '<span class="badge badge-sin-datos" title="Sin categoría">-</span>' ?></td>
                <td><?= ($ctx['encontrado'] && $ctx['fam_nombre'] !== '') ? '<span class="texto-clasificacion">' . h($ctx['fam_nombre']) . '</span>' : '<span class="badge badge-sin-datos" title="Sin familia">-</span>' ?></td>
                <td><?= ($ctx['encontrado'] && $ctx['tfa_nombre'] !== '') ? '<span class="texto-clasificacion">' . h($ctx['tfa_nombre']) . '</span>' : '<span class="badge badge-sin-datos" title="Sin tipo de familia">-</span>' ?></td>
            <?php endif; ?>

            <td class="col-numerica">
                <?= $ctx['encontrado'] ? '<strong>' . h($ctx['stock_fisico']) . '</strong>' : '<span class="badge badge-sin-datos" title="No existe en el catálogo maestro">-</span>' ?>
            </td>
            <td class="col-numerica"><?= h($ctx['stock_minimo']) ?></td>

            <?php if ($esPorCategoria): ?>
                <td class="col-numerica">
                    <?= ($ctx['costo_dolar'] !== null && $ctx['costo_dolar'] > 0) ? '<strong>' . h(formatearCostoDolar($ctx['costo_dolar'])) . '</strong>' : '<span class="badge badge-sin-datos" title="Sin órdenes de compra válidas (tmo 001)">—</span>' ?>
                </td>
            <?php endif; ?>

            <td><?php renderBadgeStock($ctx); ?></td>
            <td><?php renderBadgeCorreo($ctx); ?></td>
            <td><?php renderBadgeEstado($ctx['disponible']); ?></td>
            <td>
                <div class="acciones-celda">
                    <?php renderBotonEditarRegistro($ctx); ?>
                    <?php renderFormCambioEstado($registro, !$ctx['disponible'], $esPorCategoria); ?>
                </div>
            </td>
        </tr>
        <?php
    }
}

/**
 * Renderiza la barra de paginación para el listado principal en index.php.
 *
 * @param callable(int): string $urlBuilder Función que genera el href para una página dada.
 */
function renderPaginacionIndex(
    int $paginaActual,
    int $totalPaginas,
    int $totalRegistros,
    int $porPagina,
    callable $urlBuilder
): void {
    $inicio = $totalRegistros === 0 ? 0 : (($paginaActual - 1) * $porPagina) + 1;
    $fin = $totalRegistros === 0 ? 0 : min($totalRegistros, $paginaActual * $porPagina);
    $opcionesTamano = [10, 15, 25, 50];
    $secuencia = calcularPaginasVisiblesIndex($paginaActual, $totalPaginas);
    ?>
    <div class="paginacion-contenedor">
        <div class="paginacion-info">
            <span>
                <?php if ($totalRegistros === 0): ?>
                    0 registros
                <?php else: ?>
                    Mostrando <strong><?= $inicio ?>–<?= $fin ?></strong> de <strong><?= $totalRegistros ?></strong> <?= $totalRegistros === 1 ? 'registro' : 'registros' ?>
                <?php endif; ?>
            </span>
            <label class="paginacion-tamano" for="por-pagina-index">
                <span>Por pág.:</span>
                <select id="por-pagina-index" class="paginacion-select" aria-label="Registros por página">
                    <?php foreach ($opcionesTamano as $tam): ?>
                        <option value="<?= $tam ?>" <?= $tam === $porPagina ? 'selected' : '' ?>><?= $tam ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <nav class="paginacion-controles" aria-label="Paginación de registros">
            <?php if ($paginaActual <= 1): ?>
                <span class="paginacion-btn deshabilitado" aria-disabled="true">‹ Anterior</span>
            <?php else: ?>
                <a href="<?= h($urlBuilder($paginaActual - 1)) ?>" class="paginacion-btn" data-pagina="<?= $paginaActual - 1 ?>">‹ Anterior</a>
            <?php endif; ?>

            <?php foreach ($secuencia as $item): ?>
                <?php if ($item === '...'): ?>
                    <span class="paginacion-ellipsis">…</span>
                <?php elseif ($item === $paginaActual): ?>
                    <span class="paginacion-btn activo" aria-current="page"><?= $item ?></span>
                <?php else: ?>
                    <a href="<?= h($urlBuilder((int) $item)) ?>" class="paginacion-btn" data-pagina="<?= (int) $item ?>"><?= (int) $item ?></a>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($paginaActual >= $totalPaginas): ?>
                <span class="paginacion-btn deshabilitado" aria-disabled="true">Siguiente ›</span>
            <?php else: ?>
                <a href="<?= h($urlBuilder($paginaActual + 1)) ?>" class="paginacion-btn" data-pagina="<?= $paginaActual + 1 ?>">Siguiente ›</a>
            <?php endif; ?>
        </nav>
    </div>
    <?php
}
