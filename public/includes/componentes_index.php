<?php

declare(strict_types=1);

/**
 * Renderiza una cabecera de tabla con menú desplegable de filtro u ordenación.
 *
 * @param array<int, array{href: string, seleccionada: bool, texto: string, title?: ?string}> $opciones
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
                <svg class="icono-filtro" viewBox="0 0 16 16" width="12" height="12" fill="currentColor">
                    <path d="M1.5 2.5a.5.5 0 0 1 .5-.5h12a.5.5 0 0 1 .38.82L9 8.24V13.5a.5.5 0 0 1-.76.42l-2-1.25A.5.5 0 0 1 6 12.25V8.24L1.62 2.82a.5.5 0 0 1-.12-.32z"/>
                </svg>
            </button>
        </div>
        <div id="<?= h($menuId) ?>" class="menu-filtro">
            <?php foreach ($opciones as $opcion): ?>
                <?php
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
            <?php endforeach; ?>
        </div>
    </th>
    <?php
}

/**
 * Renderiza una cabecera de columna numérica con menú de ordenación estándar (Por defecto / ↓ / ↑).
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
        [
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
        ],
        'col-numerica'
    );
}

/**
 * Renderiza el formulario POST para desactivar o reactivar un artículo o categoría configurado.
 */
function renderFormCambioEstado(array $registro, bool $activar, bool $esPorCategoria = false): void
{
    $accion = $activar ? 'reactivar' : 'eliminar';
    $claseBtn = $activar ? 'btn-reactivar' : 'btn-eliminar';
    $textoBtn = $activar ? 'Reactivar' : 'Desactivar';
    ?>
    <form action="<?= h(urlPublic('api/cambiar_estado.php')) ?>" method="POST" class="form-eliminar">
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

    if ($inicio > 2) {
        $paginas[] = '...';
    }
    for ($p = $inicio; $p <= $fin; $p++) {
        $paginas[] = $p;
    }
    if ($fin < $totalPaginas - 1) {
        $paginas[] = '...';
    }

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
 * Renderiza las filas <tr> del cuerpo de tabla de configuraciones en index.php.
 */
function renderFilasTablaConfiguracion(
    array $registros,
    bool $hayFiltrosActivos,
    bool $esPorCategoria = false,
    array $grupos = [],
    array $pendientesInfo = []
): void {
    $colspanVacia = 10;
    $pendientesPorCategoria = is_array($pendientesInfo['por_categoria'] ?? null) ? $pendientesInfo['por_categoria'] : [];
    $pendientesPorGrupo = is_array($pendientesInfo['por_grupo'] ?? null) ? $pendientesInfo['por_grupo'] : [];

    if (empty($registros)) {
        ?>
        <tr>
            <td colspan="<?= $colspanVacia ?>" class="tabla-vacia">
                <?= $hayFiltrosActivos
                    ? 'No existen configuraciones que coincidan con la búsqueda o filtros aplicados en la base de datos.'
                    : 'No existen configuraciones registradas.' ?>
            </td>
        </tr>
        <?php
        return;
    }

    foreach ($registros as $registro) {
        $estaDisponible = ((int) ($registro['disponible'] ?? 1) === 1);
        $artCodigo = trim((string) ($registro['art_codigo'] ?? ''));
        $artNombre = trim((string) ($registro['art_nombre'] ?? ''));
        $almCodigoFila = trim((string) ($registro['alm_codigo'] ?? ''));
        $artEncontrado = !empty($registro['mae_art_codigo']);
        $cantArticulosTotal = (int) ($registro['cant_articulos'] ?? 0);
        $cantArticulosConStock = (int) ($registro['cant_articulos_con_stock'] ?? $cantArticulosTotal);
        $cantArticulosSinStock = max(0, $cantArticulosTotal - $cantArticulosConStock);
        $esGrupoFila = $esPorCategoria && !empty($registro['es_grupo']) && !empty($registro['id_grupo']);
        $idGrupoFila = $esGrupoFila ? (int) $registro['id_grupo'] : 0;
        $grupoNombreFila = $esGrupoFila ? trim((string) ($registro['grupo_nombre'] ?? $artNombre)) : '';
        $catsGrupoFila = ($esGrupoFila && is_array($registro['categorias'] ?? null)) ? $registro['categorias'] : [];
        $textoNoEncontradoTitle = $esPorCategoria
            ? 'La categoría no existe en el catálogo maestro (mae_linea)'
            : 'El artículo no existe en el catálogo maestro (mae_articulo)';
        ?>
        <tr class="<?= $estaDisponible ? '' : 'fila-inactiva' ?><?= $esGrupoFila ? ' fila-es-grupo' : '' ?>"
            data-codigo="<?= h($artCodigo) ?>"
            data-nombre="<?= h($artNombre) ?>"
            data-id-grupo="<?= $idGrupoFila > 0 ? $idGrupoFila : '' ?>">
            <?php if ($esPorCategoria): ?>
                <td class="celda-grupo">
                    <?php if ($esGrupoFila): ?>
                        <span class="badge-grupo-nombre" title="Grupo de categorías">
                            <?= h($grupoNombreFila) ?>
                        </span>
                    <?php else: ?>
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
                    <?php endif; ?>
                </td>
            <?php endif; ?>
            <td class="<?= $esPorCategoria ? 'celda-categoria-principal' : '' ?>">
                <?php if ($esGrupoFila): ?>
                    <?php if (empty($catsGrupoFila)): ?>
                        <span class="badge badge-sin-datos">Sin categorías asignadas</span>
                    <?php else: ?>
                        <div class="lista-categorias-grupo">
                            <?php foreach ($catsGrupoFila as $cg): ?>
                                <div class="cat-grupo-item">
                                    <span class="cat-grupo-cod"><?= h($cg['lin_codigo']) ?></span>
                                    <span class="cat-grupo-nom"><?= h($cg['nombre']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <strong>
                        <?= $artEncontrado ? h($artNombre) : '<span class="badge badge-alerta" title="' . h($textoNoEncontradoTitle) . '">No encontrado</span>' ?>
                    </strong>
                    <span class="articulo-titulo">
                        <?= h($artCodigo) ?>
                    </span>
                <?php endif; ?>
            </td>
            <?php if ($esPorCategoria): ?>
                <?php
                $pendientesFila = $esGrupoFila
                    ? (int) ($pendientesPorGrupo[$idGrupoFila] ?? 0)
                    : (int) ($pendientesPorCategoria[$artCodigo] ?? 0);
                ?>
                <td class="celda-desglose">
                    <div class="celda-desglose-wrap">
                        <?php if ($esGrupoFila): ?>
                            <button
                                type="button"
                                class="btn btn-desglose js-ver-desglose-grupo"
                                data-grupo="<?= $idGrupoFila ?>"
                                data-nombre="<?= h($grupoNombreFila) ?>"
                                data-almacen="<?= h($almCodigoFila) ?>"
                                title="<?= $cantArticulosTotal > 0 ? "Ver artículos del grupo ({$cantArticulosConStock} con stock y {$cantArticulosSinStock} sin stock)" : 'Ver artículos del grupo' ?>"
                            >
                                Ver artículos (<?= $cantArticulosConStock ?> stock | <?= $cantArticulosSinStock ?> sin stock)
                            </button>
                            <?php if ($pendientesFila > 0): ?>
                                <button
                                    type="button"
                                    class="badge-pendiente-articulos js-revisar-pendientes-fila"
                                    title="<?= $pendientesFila ?> <?= $pendientesFila === 1 ? 'artículo nuevo pendiente' : 'artículos nuevos pendientes' ?> de revisión en este grupo"
                                >
                                    +<?= $pendientesFila ?> <?= $pendientesFila === 1 ? 'nuevo' : 'nuevos' ?>
                                </button>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if ($artEncontrado): ?>
                                <button
                                    type="button"
                                    class="btn btn-desglose js-ver-desglose"
                                    data-codigo="<?= h($artCodigo) ?>"
                                    data-nombre="<?= h($artNombre) ?>"
                                    data-almacen="<?= h($almCodigoFila) ?>"
                                    title="<?= $cantArticulosTotal > 0 ? "Ver artículos de esta categoría ({$cantArticulosConStock} con stock y {$cantArticulosSinStock} sin stock)" : 'Ver artículos de esta categoría' ?>"
                                >
                                    Ver artículos (<?= $cantArticulosConStock ?> stock | <?= $cantArticulosSinStock ?> sin stock)
                                </button>
                            <?php else: ?>
                                <span class="badge badge-sin-datos" title="Categoría no encontrada en el catálogo">0 artículos</span>
                            <?php endif; ?>
                            <?php if ($pendientesFila > 0): ?>
                                <button
                                    type="button"
                                    class="badge-pendiente-articulos js-revisar-pendientes-fila"
                                    title="<?= $pendientesFila ?> <?= $pendientesFila === 1 ? 'artículo nuevo pendiente' : 'artículos nuevos pendientes' ?> de revisión en esta categoría"
                                >
                                    +<?= $pendientesFila ?> <?= $pendientesFila === 1 ? 'nuevo' : 'nuevos' ?>
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </td>
            <?php else: ?>
                <td>
                    <?php if ($artEncontrado && !empty($registro['categoria'])): ?>
                        <span class="texto-clasificacion"><?= h($registro['categoria']) ?></span>
                    <?php else: ?>
                        <span class="badge badge-sin-datos" title="Sin categoría">-</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($artEncontrado && !empty($registro['fam_nombre'])): ?>
                        <span class="texto-clasificacion"><?= h($registro['fam_nombre']) ?></span>
                    <?php else: ?>
                        <span class="badge badge-sin-datos" title="Sin familia">-</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($artEncontrado && !empty($registro['tfa_nombre'])): ?>
                        <span class="texto-clasificacion"><?= h($registro['tfa_nombre']) ?></span>
                    <?php else: ?>
                        <span class="badge badge-sin-datos" title="Sin tipo de familia">-</span>
                    <?php endif; ?>
                </td>
            <?php endif; ?>
            <td class="col-numerica">
                <?php if (!$artEncontrado): ?>
                    <span class="badge badge-sin-datos" title="No existe en el catálogo maestro">-</span>
                <?php else: ?>
                    <strong>
                        <?= h(
                            number_format(
                                (float) ($registro['stock_actual'] ?? 0),
                                0,
                                '.',
                                ','
                            )
                        ) . (!empty($registro['unidad_medida']) ? ' ' . h($registro['unidad_medida']) : '') ?>
                    </strong>
                <?php endif; ?>
            </td>
            <td class="col-numerica">
                <?= h(
                    number_format(
                        (float) $registro['stock_minimo'],
                        0,
                        '.',
                        ','
                    )
                ) . (!empty($registro['unidad_medida']) ? ' ' . h($registro['unidad_medida']) : '') ?>
            </td>
            <?php if ($esPorCategoria): ?>
                <td class="col-numerica">
                    <?php
                    $costoDolarFila = ($artEncontrado && isset($registro['costo_dolar']) && $registro['costo_dolar'] !== null)
                        ? (float) $registro['costo_dolar']
                        : null;
                    ?>
                    <?php if ($costoDolarFila !== null && $costoDolarFila > 0): ?>
                        <strong><?= h(formatearCostoDolar($costoDolarFila)) ?></strong>
                    <?php else: ?>
                        <span class="badge badge-sin-datos" title="Sin órdenes de compra válidas (tmo 001)">—</span>
                    <?php endif; ?>
                </td>
            <?php endif; ?>
            <td>
                <?php if (!$artEncontrado): ?>
                    <span class="badge badge-sin-datos" title="No existe en el catálogo maestro">-</span>
                <?php elseif ($registro['band_stock']): ?>
                    <span class="badge badge-alerta">Alerta de stock</span>
                <?php else: ?>
                    <span class="badge badge-activo">Con Stock</span>
                <?php endif; ?>
            </td>
            <td>
                <?php if (!$artEncontrado): ?>
                    <span class="badge badge-sin-datos" title="No existe en el catálogo maestro">-</span>
                <?php elseif ($registro['band_correo']): ?>
                    <span class="badge badge-alerta">Correo enviado</span>
                <?php else: ?>
                    <span class="badge badge-inactivo">Correo no enviado</span>
                <?php endif; ?>
            </td>
            <td>
                <?php if ($estaDisponible): ?>
                    <span class="badge badge-activo">Disponible</span>
                <?php else: ?>
                    <span class="badge badge-inactivo">No disponible</span>
                <?php endif; ?>
            </td>
            <td>
                <div class="acciones-celda">
                    <?php if ($esGrupoFila): ?>
                        <button
                            type="button"
                            class="btn btn-editar js-editar-grupo"
                            data-id-grupo="<?= $idGrupoFila ?>"
                        >
                            Editar
                        </button>
                    <?php else: ?>
                        <button
                            type="button"
                            class="btn btn-editar js-editar-registro"
                            data-emp="<?= h(trim((string) $registro['emp_codigo'])) ?>"
                            data-art="<?= h($artCodigo) ?>"
                            data-alm="<?= h($almCodigoFila) ?>"
                        >
                            Editar
                        </button>
                    <?php endif; ?>

                    <?php renderFormCambioEstado($registro, !$estaDisponible, $esPorCategoria); ?>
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

