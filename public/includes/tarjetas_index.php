<?php

declare(strict_types=1);

/**
 * Vista móvil y tablet (<= 1024px) para index.php:
 * barra de filtros bajo el buscador y tarjetas expandibles con menú de 3 puntos.
 * Reutiliza los helpers atómicos compartidos de componentes_index.php.
 */

/**
 * Renderiza los botones de filtro y ordenamiento para vista móvil/tablet debajo del buscador.
 *
 * @param array<int, array{titulo: string, menuId: string, activo: bool, title: string, opciones: array}> $filtros
 */
function renderBarraFiltrosMovil(array $filtros): void
{
    if (empty($filtros)) {
        return;
    }
    ?>
    <div class="filtros-movil-barra" role="region" aria-label="Filtros y ordenamiento">
        <div class="filtros-movil-lista">
            <?php foreach ($filtros as $filtro): ?>
                <?php
                $menuIdMovil = $filtro['menuId'] . '-movil';
                $activo = !empty($filtro['activo']);
                $etiquetaActiva = '';
                if ($activo) {
                    foreach ($filtro['opciones'] as $op) {
                        if (!empty($op['seleccionada'])) {
                            $etiquetaActiva = (string) ($op['texto'] ?? '');
                            break;
                        }
                    }
                }
                ?>
                <div class="filtro-movil-wrap">
                    <button
                        type="button"
                        class="btn-filtro-movil <?= $activo ? 'filtro-movil-activo' : '' ?>"
                        title="<?= h($filtro['title']) ?>"
                        aria-expanded="false"
                        onclick="toggleMenuFiltro(event, '<?= h($menuIdMovil) ?>')"
                    >
                        <svg class="icono-filtro" viewBox="0 0 16 16" width="12" height="12" fill="currentColor" aria-hidden="true">
                            <path d="M1.5 2.5a.5.5 0 0 1 .5-.5h12a.5.5 0 0 1 .38.82L9 8.24V13.5a.5.5 0 0 1-.76.42l-2-1.25A.5.5 0 0 1 6 12.25V8.24L1.62 2.82a.5.5 0 0 1-.12-.32z"/>
                        </svg>
                        <span><?= h($filtro['titulo']) ?></span>
                        <?php if ($activo && $etiquetaActiva !== ''): ?>
                            <span class="filtro-movil-valor"><?= h($etiquetaActiva) ?></span>
                        <?php endif; ?>
                        <svg class="filtro-movil-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>
                    <div id="<?= h($menuIdMovil) ?>" class="menu-filtro menu-filtro-movil">
                        <?php renderOpcionesMenuFiltro($filtro['opciones']); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

/**
 * Renderiza las tarjetas responsivas (móvil y tablet) del listado principal en index.php.
 */
function renderTarjetasMovilConfiguracion(
    array $registros,
    bool $hayFiltrosActivos,
    bool $esPorCategoria = false,
    array $grupos = [],
    array $pendientesInfo = []
): void {
    if (empty($registros)) {
        ?>
        <div class="tarjetas-vacia">
            <?= $hayFiltrosActivos
                ? 'No existen configuraciones que coincidan con la búsqueda o filtros aplicados en la base de datos.'
                : 'No existen configuraciones registradas.' ?>
        </div>
        <?php
        return;
    }

    foreach ($registros as $idx => $registro) {
        $ctx = normalizarRegistroVistaIndex($registro, $esPorCategoria, $pendientesInfo);
        $detalleId = 'tarjeta-detalle-' . $idx . '-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $ctx['art_codigo']);
        $cantCatsGrp = count($ctx['categorias_grupo']);
        ?>
        <article class="tarjeta-registro <?= $ctx['disponible'] ? '' : 'tarjeta-inactiva' ?><?= $ctx['es_grupo'] ? ' tarjeta-es-grupo' : '' ?>">
            <div class="tarjeta-registro-header">
                <div class="tarjeta-registro-identidad">
                    <?php if ($ctx['es_grupo']): ?>
                        <div class="tarjeta-titulo-fila">
                            <span class="badge-grupo-nombre"><?= h($ctx['grupo_nombre']) ?></span>
                            <span class="tarjeta-subcodigo"><?= $cantCatsGrp ?> <?= $cantCatsGrp === 1 ? 'categoría' : 'categorías' ?></span>
                        </div>
                    <?php else: ?>
                        <div class="tarjeta-titulo-fila">
                            <strong class="tarjeta-titulo">
                                <?= $ctx['encontrado'] ? h($ctx['art_nombre']) : '<span class="badge badge-alerta">No encontrado</span>' ?>
                            </strong>
                        </div>
                        <span class="tarjeta-subcodigo"><?= h($ctx['art_codigo']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="tarjeta-acciones-wrap">
                    <button
                        type="button"
                        class="btn-tarjeta-menu-acciones js-toggle-tarjeta-menu"
                        aria-expanded="false"
                        aria-haspopup="true"
                        aria-label="Acciones del registro"
                        title="Acciones"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <circle cx="12" cy="5" r="2"></circle>
                            <circle cx="12" cy="12" r="2"></circle>
                            <circle cx="12" cy="19" r="2"></circle>
                        </svg>
                    </button>
                    <div class="tarjeta-menu-acciones" role="menu">
                        <?php renderBotonEditarRegistro($ctx, 'tarjeta-menu-item', 'menuitem'); ?>
                        <div class="tarjeta-menu-divisor"></div>
                        <?php renderFormCambioEstado($registro, !$ctx['disponible'], $esPorCategoria); ?>
                    </div>
                </div>
            </div>

            <div class="tarjeta-registro-resumen">
                <div class="tarjeta-metricas">
                    <div class="tarjeta-metrica">
                        <span class="tarjeta-metrica-label">Stock físico</span>
                        <strong class="tarjeta-metrica-valor"><?= h($ctx['stock_fisico']) ?></strong>
                    </div>
                    <div class="tarjeta-metrica">
                        <span class="tarjeta-metrica-label">Stock mínimo</span>
                        <span class="tarjeta-metrica-valor"><?= h($ctx['stock_minimo']) ?></span>
                    </div>
                </div>
                <div class="tarjeta-badges">
                    <?php renderBadgeStock($ctx, 'Sin catálogo'); ?>
                    <?php renderBadgeEstado($ctx['disponible']); ?>
                    <?php if ($ctx['pendientes'] > 0): ?>
                        <button
                            type="button"
                            class="badge-pendiente-articulos js-revisar-pendientes-fila"
                            title="<?= $ctx['pendientes'] ?> <?= $ctx['pendientes'] === 1 ? 'artículo nuevo pendiente' : 'artículos nuevos pendientes' ?> de revisión"
                        >
                            +<?= $ctx['pendientes'] ?> <?= $ctx['pendientes'] === 1 ? 'nuevo' : 'nuevos' ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div id="<?= h($detalleId) ?>" class="tarjeta-registro-detalles" hidden>
                <div class="tarjeta-detalles-grid">
                    <?php if ($esPorCategoria): ?>
                        <div class="tarjeta-detalle-item tarjeta-detalle-completo">
                            <span class="tarjeta-detalle-clave"><?= $ctx['es_grupo'] ? 'Categorías del grupo' : 'Grupo' ?></span>
                            <?php if ($ctx['es_grupo']): ?>
                                <?php renderListaCategoriasGrupo($ctx['categorias_grupo']); ?>
                            <?php else: ?>
                                <?php renderSelectorGrupoRapido($ctx['art_codigo'], $ctx['art_nombre'], $grupos); ?>
                            <?php endif; ?>
                        </div>
                        <div class="tarjeta-detalle-item tarjeta-detalle-completo">
                            <span class="tarjeta-detalle-clave">Artículos</span>
                            <div class="tarjeta-detalle-articulos">
                                <?php renderBotonVerArticulos($ctx, false); ?>
                            </div>
                        </div>
                        <div class="tarjeta-detalle-item">
                            <span class="tarjeta-detalle-clave">Prom. Costo</span>
                            <span class="tarjeta-detalle-valor">
                                <?= ($ctx['costo_dolar'] !== null && $ctx['costo_dolar'] > 0) ? '<strong>' . h(formatearCostoDolar($ctx['costo_dolar'])) . '</strong>' : '<span class="badge badge-sin-datos">—</span>' ?>
                            </span>
                        </div>
                    <?php else: ?>
                        <div class="tarjeta-detalle-item">
                            <span class="tarjeta-detalle-clave">Categoría</span>
                            <span class="tarjeta-detalle-valor"><?= ($ctx['encontrado'] && $ctx['categoria'] !== '') ? h($ctx['categoria']) : '<span class="badge badge-sin-datos">-</span>' ?></span>
                        </div>
                        <div class="tarjeta-detalle-item">
                            <span class="tarjeta-detalle-clave">Familia</span>
                            <span class="tarjeta-detalle-valor"><?= ($ctx['encontrado'] && $ctx['fam_nombre'] !== '') ? h($ctx['fam_nombre']) : '<span class="badge badge-sin-datos">-</span>' ?></span>
                        </div>
                        <div class="tarjeta-detalle-item">
                            <span class="tarjeta-detalle-clave">Tipo familia</span>
                            <span class="tarjeta-detalle-valor"><?= ($ctx['encontrado'] && $ctx['tfa_nombre'] !== '') ? h($ctx['tfa_nombre']) : '<span class="badge badge-sin-datos">-</span>' ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="tarjeta-detalle-item">
                        <span class="tarjeta-detalle-clave">Band. correo</span>
                        <span class="tarjeta-detalle-valor"><?php renderBadgeCorreo($ctx); ?></span>
                    </div>
                </div>
            </div>

            <div class="tarjeta-registro-pie">
                <button
                    type="button"
                    class="btn-tarjeta-expandir js-toggle-tarjeta-detalle"
                    aria-expanded="false"
                    aria-controls="<?= h($detalleId) ?>"
                >
                    <span class="btn-tarjeta-expandir-texto">Ver todos los datos</span>
                    <svg class="btn-tarjeta-expandir-icono" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </button>
            </div>
        </article>
        <?php
    }
}
