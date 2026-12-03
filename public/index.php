<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\StockRepository;

// 1.1 Protección del formulario de eliminación y componentes visuales
require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/includes/componentes_index.php';

// 2. Cargar las variables de entorno.
$raizProyecto = dirname(__DIR__);

// Validar autorización y recuperar almacén activo
$almActivo = requerirAlmacenAutorizado($_GET['alm'] ?? null);
$nombreAlmacen = getNombreAlmacen($almActivo);
$esPorCategoria = esMonitoreoPorCategoria($almActivo);

$conexion = null;
$registros = [];
$totalRegistrosFiltrados = 0;
$paginaActual = 1;
$totalPaginas = 1;
$error = null;
// Filtros recibidos por GET (consultados directamente a la base de datos)
$filtroDisponible = isset($_GET['disponible']) && in_array((string)$_GET['disponible'], ['0', '1'], true)
    ? (string)$_GET['disponible']
    : '';

$filtroStock = isset($_GET['stock']) && in_array((string)$_GET['stock'], ['0', '1'], true)
    ? (string)$_GET['stock']
    : '';

$filtroCorreo = isset($_GET['correo']) && in_array((string)$_GET['correo'], ['0', '1'], true)
    ? (string)$_GET['correo']
    : '';

$filtroCatalogo = isset($_GET['catalogo']) && $_GET['catalogo'] === 'no_encontrado'
    ? 'no_encontrado'
    : '';

$filtroGrupoRaw = ($esPorCategoria && isset($_GET['grupo'])) ? trim((string)$_GET['grupo']) : '';
$filtroGrupo = (in_array($filtroGrupoRaw, ['sin_grupo', 'solo_grupos'], true) || ($filtroGrupoRaw !== '' && ctype_digit($filtroGrupoRaw) && (int)$filtroGrupoRaw > 0))
    ? $filtroGrupoRaw
    : '';
$filtroCategoria = (!$esPorCategoria && isset($_GET['categoria'])) ? trim((string)$_GET['categoria']) : '';
$filtroFamilia = (!$esPorCategoria && isset($_GET['familia'])) ? trim((string)$_GET['familia']) : '';
$filtroTfa = (!$esPorCategoria && isset($_GET['tfa'])) ? trim((string)$_GET['tfa']) : '';

$ordenValidos = ['stock_desc', 'stock_asc', 'minimo_desc', 'minimo_asc'];
$orden = isset($_GET['orden']) && in_array((string)$_GET['orden'], $ordenValidos, true)
    ? (string)$_GET['orden']
    : '';

$busqueda = substr(trim((string) ($_GET['q'] ?? '')), 0, 50);
$pagina = max(1, (int) ($_GET['pagina'] ?? 1));
$porPaginaRaw = (int) ($_GET['por_pagina'] ?? 10);
$porPagina = in_array($porPaginaRaw, [10, 15, 25, 50], true) ? $porPaginaRaw : 10;
$esAjax = (($_GET['ajax'] ?? '') === '1');

$opcionesCategoria = [];
$opcionesFamilia = [];
$opcionesTfa = [];
$listaGrupos = [];

$totales = [
    'total' => 0,
    'disponibles' => 0,
    'no_disponibles' => 0,
    'con_stock' => 0,
    'sin_stock' => 0,
    'correo_enviado' => 0,
    'correo_no_enviado' => 0,
    'no_encontrados' => 0
];

try {

    // 4. Obtener la conexión y el repositorio.
    $conexion = getSqlServerConn();
    $repositorio = new StockRepository($conexion);

    // 5. Totales generales del almacén activo
    if (!$esAjax) {
        $totales = $repositorio->obtenerTotalesConfiguracion($almActivo);
    }

    // 6. Registros del almacén activo paginados con filtros, búsqueda y orden en BD
    $resultadoPaginado = $repositorio->listarConfiguracionPaginada($almActivo, [
        'disponible' => $filtroDisponible,
        'catalogo' => $filtroCatalogo,
        'stock' => $filtroStock,
        'correo' => $filtroCorreo,
        'grupo' => $filtroGrupo,
        'categoria' => $filtroCategoria,
        'familia' => $filtroFamilia,
        'tfa' => $filtroTfa,
        'busqueda' => $busqueda
    ], $orden, $pagina, $porPagina);

    $registros = $resultadoPaginado['items'];
    $totalRegistrosFiltrados = $resultadoPaginado['total'];
    $paginaActual = $resultadoPaginado['pagina'];
    $porPagina = $resultadoPaginado['por_pagina'];
    $totalPaginas = $resultadoPaginado['total_paginas'];

    if ($esPorCategoria) {
        $listaGrupos = $repositorio->listarGrupos(getEmpresaDefecto(), $almActivo);
    }

    // 7. Opciones de Detalle (Categoría, Familia, Tipo familia) para los filtros (solo modo artículo)
    if (!$esAjax && !$esPorCategoria) {
        $opcionesDetalle = $repositorio->obtenerOpcionesClasificacion($almActivo);
        $opcionesCategoria = $opcionesDetalle['categorias'];
        $opcionesFamilia = $opcionesDetalle['familias'];
        $opcionesTfa = $opcionesDetalle['tipos_familia'];
    }

} catch (Throwable $e) {

    $error = $e->getMessage();

} finally {

    if ($conexion !== null && $conexion !== false) {
        sqlsrv_close($conexion);
    }
}

/**
 * Genera URLs acumulativas o conmutables para los filtros en BD
 */
if (!function_exists('urlConFiltros')) {
    function urlConFiltros(array $cambios = []): string
    {
        $parametros = $_GET;
        unset($parametros['ok'], $parametros['error'], $parametros['ajax']);

        foreach ($cambios as $clave => $valor) {
            if ($valor === null || $valor === '') {
                unset($parametros[$clave]);
            } else {
                $parametros[$clave] = (string) $valor;
            }
        }

        $query = http_build_query($parametros);
        return 'index.php' . ($query !== '' ? '?' . $query : '');
    }
}

$hayFiltrosActivos = (
    $filtroDisponible !== '' ||
    $filtroStock !== '' ||
    $filtroCorreo !== '' ||
    $filtroCatalogo !== '' ||
    $filtroGrupo !== '' ||
    $filtroCategoria !== '' ||
    $filtroFamilia !== '' ||
    $filtroTfa !== '' ||
    $orden !== '' ||
    $busqueda !== ''
);

$urlPagina = static fn(int $p): string => urlConFiltros(['pagina' => $p > 1 ? (string) $p : '']);

if ($esAjax) {
    header('Content-Type: application/json; charset=utf-8');
    if ($error !== null) {
        http_response_code(500);
        echo json_encode([
            'exito' => false,
            'error' => $error,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    ob_start();
    renderFilasTablaConfiguracion($registros, $hayFiltrosActivos, $esPorCategoria, $listaGrupos);
    $tbodyHtml = (string) ob_get_clean();

    ob_start();
    renderPaginacionIndex($paginaActual, $totalPaginas, $totalRegistrosFiltrados, $porPagina, $urlPagina);
    $paginacionHtml = (string) ob_get_clean();

    ob_start();
    renderResumenFiltrosIndex($hayFiltrosActivos, $busqueda, $totalRegistrosFiltrados);
    $resumenHtml = trim((string) ob_get_clean());

    echo json_encode([
        'exito' => true,
        'tbody_html' => $tbodyHtml,
        'paginacion_html' => $paginacionHtml,
        'resumen_html' => $resumenHtml,
        'hay_filtros_activos' => $hayFiltrosActivos,
        'total_registros' => $totalRegistrosFiltrados,
        'pagina' => $paginaActual,
        'por_pagina' => $porPagina,
        'total_paginas' => $totalPaginas,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Gestión de mensajes de notificación (éxito, advertencia o error)
$mensajeExito = null;
$mensajeAdvertencia = null;
$ok = $_GET['ok'] ?? '';
$artParam = trim((string) ($_GET['art'] ?? ''));
$nomParam = trim((string) ($_GET['nom'] ?? ''));

$detalleArticuloParam = '';
$etiquetaParaObjeto = $esPorCategoria ? 'para la categoría' : 'para el artículo';
if ($artParam !== '') {
    $detalleArticuloParam = ' ' . $etiquetaParaObjeto . ' <strong>' . htmlspecialchars($artParam, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong>';
    if ($nomParam !== '') {
        $detalleArticuloParam .= '<br><span class="articulo-nombre-secundario">' . htmlspecialchars($nomParam, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
    }
}

if ($ok === 'ejecutado') {
    $detalleEjecucion = $_SESSION['flash_ejecucion'] ?? '';
    $tipoEjecucion = $_SESSION['flash_ejecucion_tipo'] ?? 'success';
    unset($_SESSION['flash_ejecucion'], $_SESSION['flash_ejecucion_tipo']);
    if ($tipoEjecucion === 'warning') {
        $mensajeAdvertencia = $detalleEjecucion !== ''
            ? $detalleEjecucion
            : 'El stock se revisó, pero ocurrió un problema al enviar el correo de notificación.';
    } else {
        $mensajeExito = $detalleEjecucion !== '' ? $detalleEjecucion : 'Stock revisado correctamente.';
    }
} elseif ($ok === 'creado') {
    $mensajeExito = 'Configuración de stock' . $detalleArticuloParam . ' registrada exitosamente.';
} elseif ($ok === 'editado') {
    $mensajeExito = 'Configuración de stock' . $detalleArticuloParam . ' actualizada exitosamente.';
} elseif ($ok === 'eliminado') {
    $mensajeExito = 'Configuración de stock' . $detalleArticuloParam . ' desactivada exitosamente.';
} elseif ($ok === 'reactivado') {
    $mensajeExito = 'Configuración de stock' . $detalleArticuloParam . ' reactivada exitosamente.';
}

if (!empty($_SESSION['flash_error'])) {
    $error = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// Modo oscuro (cookie compartida entre todas las páginas)
$darkMode = aplicarModoOscuro();

// Obtener la base de datos seleccionada
$nombreBD = getDatabaseName();

?>
<!DOCTYPE html>
<html lang="es" class="<?php echo $darkMode ? 'dark-mode' : ''; ?>">
<head>
    <meta charset="UTF-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >
    <title>Almacén <?= h(getNombreAlmacen($almActivo)) ?> - Alertas de Stock</title>
    <script src="<?= h(assetUrl('js/comun.js')) ?>"></script>
    <link rel="stylesheet" href="<?= h(assetUrl('css/estilos.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/index.css')) ?>">
    <script src="<?= h(assetUrl('js/sweetalert2.all.min.js')) ?>"></script>
</head>
<body>
<main class="contenedor">
    <?php
    $tituloEncabezado = 'ALMACÉN - ' . strtoupper(getNombreAlmacen($almActivo));
    $etiquetaAlmsActivo = getEtiquetaAlmacenes($almActivo);
    $prefijoAlmsActivo = esAlmacenCompuesto($almActivo) ? 'Almacenes' : 'Almacén';
    ob_start();
    ?>
        <a href="seleccionar_almacen.php" class="btn btn-secundario" title="Cambiar de almacén">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                <polyline points="9 22 9 12 15 12 15 22"></polyline>
            </svg>
            Cambiar Almacén
        </a>
        <form action="ejecutar_manual.php" method="POST" class="form-ejecutar-manual" title="revisar stock manualmente">
            <input type="hidden" name="csrf_token" value="<?= h(generarTokenCsrf()) ?>">
            <input type="hidden" name="almacen" value="<?= h($almActivo) ?>">
            <button type="submit" class="btn btn-ejecutar">
                Revisar Stock
            </button>
        </form>
        <?php if ($esPorCategoria): ?>
            <button type="button" id="btn-crear-grupo" class="btn btn-grupo-header" title="Crear un nuevo grupo de categorías">
                + Crear grupo
            </button>
        <?php endif; ?>
        <a href="crear.php" class="btn btn-primario" title="Crear nuevo registro">
            + Nuevo registro
        </a>
    <?php
    $accionesEncabezadoHtml = ob_get_clean();
    require __DIR__ . '/includes/encabezado_usuario.php';
    ?>

    <?php if ($error === null || !empty($registros) || $hayFiltrosActivos): ?>
        <!-- PANEL RESUMEN CON LOS TOTALES DE LOS ARTÍCULOS -->
        <?php require __DIR__ . '/includes/tarjetas_resumen.php'; ?>
    <?php endif; ?>

    <!-- PANEL DE BÚSQUEDA, TABLA Y PAGINACIÓN (SOPORTA PANTALLA COMPLETA) -->
    <div id="panel-tabla-index" class="panel-tabla-index">
        <!-- BUSCADOR POR CÓDIGO O NOMBRE DE ARTÍCULO -->
        <div class="busqueda-contenedor">
            <form
                    action="index.php"
                    method="GET"
                    class="busqueda-form"
            >
                <?php if ($filtroDisponible !== ''): ?>
                    <input type="hidden" name="disponible" value="<?= h($filtroDisponible) ?>">
                <?php endif; ?>
                <?php if ($filtroStock !== ''): ?>
                    <input type="hidden" name="stock" value="<?= h($filtroStock) ?>">
                <?php endif; ?>
                <?php if ($filtroCorreo !== ''): ?>
                    <input type="hidden" name="correo" value="<?= h($filtroCorreo) ?>">
                <?php endif; ?>
                <?php if ($filtroCatalogo !== ''): ?>
                    <input type="hidden" name="catalogo" value="<?= h($filtroCatalogo) ?>">
                <?php endif; ?>
                <?php if ($esPorCategoria && $filtroGrupo !== ''): ?>
                    <input type="hidden" name="grupo" value="<?= h($filtroGrupo) ?>">
                <?php endif; ?>
                <?php if (!$esPorCategoria && $filtroCategoria !== ''): ?>
                    <input type="hidden" name="categoria" value="<?= h($filtroCategoria) ?>">
                <?php endif; ?>
                <?php if (!$esPorCategoria && $filtroFamilia !== ''): ?>
                    <input type="hidden" name="familia" value="<?= h($filtroFamilia) ?>">
                <?php endif; ?>
                <?php if (!$esPorCategoria && $filtroTfa !== ''): ?>
                    <input type="hidden" name="tfa" value="<?= h($filtroTfa) ?>">
                <?php endif; ?>
                <?php if ($orden !== ''): ?>
                    <input type="hidden" name="orden" value="<?= h($orden) ?>">
                <?php endif; ?>
                <input type="hidden" name="por_pagina" id="hidden-por-pagina" value="<?= (int) $porPagina ?>">

                <div class="busqueda-campo busqueda-campo-texto">
                    <label for="articulo">
                        <?= $esPorCategoria ? 'Buscar grupo o categoría por código o nombre' : 'Buscar artículo por código o nombre' ?>
                    </label>
                    <input
                            type="search"
                            id="articulo"
                            name="q"
                            maxlength="50"
                            value="<?= h($busqueda) ?>"
                            placeholder="<?= $esPorCategoria ? 'USO PESADO | 044 | MB COLORES' : '020100427 | ROJO BANDERA 409' ?>"
                            autocomplete="off"
                    >
                </div>
                <div class="busqueda-acciones">
                    <a
                            href="index.php"
                            id="btn-limpiar-filtros"
                            class="btn btn-secundario"
                            style="<?= $hayFiltrosActivos ? '' : 'display: none;' ?>"
                    >
                        Limpiar filtros
                    </a>
                    <?php if ($error === null || !empty($registros) || $hayFiltrosActivos): ?>
                        <button
                                type="button"
                                id="btn-exportar-excel"
                                class="btn btn-excel"
                                data-csrf="<?= h(generarTokenCsrf()) ?>"
                                data-almacen="<?= h($almActivo) ?>"
                                title="Revisar stock del almacén y exportar todos los registros filtrados a Excel"
                                aria-label="Exportar tabla a Excel"
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <path d="M12 18v-6"></path>
                                <path d="M9 15l3 3 3-3"></path>
                            </svg>
                            Exportar Excel
                        </button>
                        <button
                                type="button"
                                id="btn-pantalla-completa"
                                class="btn btn-secundario btn-accion-icono btn-pantalla-completa"
                                aria-pressed="false"
                                title="Ver tabla en pantalla completa"
                                aria-label="Ver tabla en pantalla completa"
                        >
                            <svg class="icono-expandir" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="15 3 21 3 21 9"></polyline>
                                <polyline points="9 21 3 21 3 15"></polyline>
                                <line x1="21" y1="3" x2="14" y2="10"></line>
                                <line x1="3" y1="21" x2="10" y2="14"></line>
                            </svg>
                            <svg class="icono-contraer" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="4 14 10 14 10 20"></polyline>
                                <polyline points="20 10 14 10 14 4"></polyline>
                                <line x1="14" y1="10" x2="21" y2="3"></line>
                                <line x1="3" y1="21" x2="10" y2="14"></line>
                            </svg>
                        </button>
                    <?php endif; ?>
                    <a
                            href="<?= h(urlConFiltros()) ?>"
                            id="btn-recargar-pagina"
                            class="btn btn-secundario btn-accion-icono"
                            title="Recargar página"
                            aria-label="Recargar página"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <polyline points="1 20 1 14 7 14"></polyline>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                        </svg>
                    </a>
                </div>
            </form>

            <p id="busqueda-resultados" class="busqueda-resultados" style="<?= $hayFiltrosActivos ? '' : 'display: none;' ?>">
                <?php renderResumenFiltrosIndex($hayFiltrosActivos, $busqueda, $totalRegistrosFiltrados); ?>
            </p>
        </div>

        <?php if ($error === null || !empty($registros) || $hayFiltrosActivos): ?>
            <div class="tabla-contenedor">
                <table class="<?= $esPorCategoria ? 'tabla-modo-categoria' : '' ?>">
                    <thead>
                    <tr>
                        <?php if ($esPorCategoria): ?>
                            <?php
                            $opcionesFiltroGrupo = [
                                [
                                    'href' => urlConFiltros(['grupo' => '', 'pagina' => '']),
                                    'seleccionada' => ($filtroGrupo === ''),
                                    'texto' => 'Todos',
                                ],
                                [
                                    'href' => urlConFiltros(['grupo' => ($filtroGrupo === 'solo_grupos' ? '' : 'solo_grupos'), 'pagina' => '']),
                                    'seleccionada' => ($filtroGrupo === 'solo_grupos'),
                                    'texto' => 'Solo grupos',
                                ],
                                [
                                    'href' => urlConFiltros(['grupo' => ($filtroGrupo === 'sin_grupo' ? '' : 'sin_grupo'), 'pagina' => '']),
                                    'seleccionada' => ($filtroGrupo === 'sin_grupo'),
                                    'texto' => 'Sin grupo',
                                ],
                            ];
                            foreach ($listaGrupos as $grpItem) {
                                $idGrpStr = (string) $grpItem['id_grupo'];
                                $opcionesFiltroGrupo[] = [
                                    'href' => urlConFiltros(['grupo' => ($filtroGrupo === $idGrpStr ? '' : $idGrpStr), 'pagina' => '']),
                                    'seleccionada' => ($filtroGrupo === $idGrpStr),
                                    'texto' => $grpItem['nombre'],
                                    'title' => $grpItem['nombre'],
                                ];
                            }
                            renderThFiltro(
                                'Grupo',
                                'menu-filtro-grupo',
                                $filtroGrupo !== '',
                                'Filtrar por Grupo',
                                $opcionesFiltroGrupo
                            );
                            ?>
                        <?php endif; ?>
                        <th><?= $esPorCategoria ? 'Categoría' : 'Artículo' ?></th>
                        <?php if ($esPorCategoria): ?>
                            <th>Artículos</th>
                        <?php else: ?>
                            <?php
                            $construirOpcionesClasificacion = static function (string $claveParam, string $valorActivo, array $lista): array {
                                $opciones = [[
                                    'href' => urlConFiltros([$claveParam => '', 'pagina' => '']),
                                    'seleccionada' => ($valorActivo === ''),
                                    'texto' => 'Todas las opciones',
                                ]];
                                foreach ($lista as $item) {
                                    $opciones[] = [
                                        'href' => urlConFiltros([$claveParam => ($valorActivo === $item ? '' : $item), 'pagina' => '']),
                                        'seleccionada' => ($valorActivo === $item),
                                        'texto' => $item,
                                        'title' => $item,
                                    ];
                                }
                                return $opciones;
                            };

                            renderThFiltro(
                                'Categoría',
                                'menu-filtro-categoria',
                                $filtroCategoria !== '',
                                'Filtrar por Categoría',
                                $construirOpcionesClasificacion('categoria', $filtroCategoria, $opcionesCategoria)
                            );
                            renderThFiltro(
                                'Familia',
                                'menu-filtro-familia',
                                $filtroFamilia !== '',
                                'Filtrar por Familia',
                                $construirOpcionesClasificacion('familia', $filtroFamilia, $opcionesFamilia)
                            );
                            renderThFiltro(
                                'Tipo familia',
                                'menu-filtro-tfa',
                                $filtroTfa !== '',
                                'Filtrar por Tipo familia',
                                $construirOpcionesClasificacion('tfa', $filtroTfa, $opcionesTfa)
                            );
                            ?>
                        <?php endif; ?>

                        <?php
                        renderThFiltro(
                            'Stock físico',
                            'menu-filtro-stock-fisico',
                            in_array($orden, ['stock_desc', 'stock_asc'], true),
                            'Ordenar por Stock físico',
                            [
                                [
                                    'href' => urlConFiltros(['orden' => '', 'pagina' => '']),
                                    'seleccionada' => !in_array($orden, ['stock_desc', 'stock_asc'], true),
                                    'texto' => 'Por defecto',
                                ],
                                [
                                    'href' => urlConFiltros(['orden' => ($orden === 'stock_desc' ? '' : 'stock_desc'), 'pagina' => '']),
                                    'seleccionada' => ($orden === 'stock_desc'),
                                    'texto' => 'De mayor a menor (↓)',
                                ],
                                [
                                    'href' => urlConFiltros(['orden' => ($orden === 'stock_asc' ? '' : 'stock_asc'), 'pagina' => '']),
                                    'seleccionada' => ($orden === 'stock_asc'),
                                    'texto' => 'De menor a mayor (↑)',
                                ],
                            ],
                            'col-numerica'
                        );

                        renderThFiltro(
                            'Stock mínimo',
                            'menu-filtro-stock-minimo',
                            in_array($orden, ['minimo_desc', 'minimo_asc'], true),
                            'Ordenar por Stock mínimo',
                            [
                                [
                                    'href' => urlConFiltros(['orden' => '', 'pagina' => '']),
                                    'seleccionada' => !in_array($orden, ['minimo_desc', 'minimo_asc'], true),
                                    'texto' => 'Por defecto',
                                ],
                                [
                                    'href' => urlConFiltros(['orden' => ($orden === 'minimo_desc' ? '' : 'minimo_desc'), 'pagina' => '']),
                                    'seleccionada' => ($orden === 'minimo_desc'),
                                    'texto' => 'De mayor a menor (↓)',
                                ],
                                [
                                    'href' => urlConFiltros(['orden' => ($orden === 'minimo_asc' ? '' : 'minimo_asc'), 'pagina' => '']),
                                    'seleccionada' => ($orden === 'minimo_asc'),
                                    'texto' => 'De menor a mayor (↑)',
                                ],
                            ],
                            'col-numerica'
                        );

                        $opcionesFiltroStock = [
                            [
                                'href' => urlConFiltros(['stock' => '', 'catalogo' => '', 'pagina' => '']),
                                'seleccionada' => ($filtroStock === '' && $filtroCatalogo === ''),
                                'texto' => 'Todas las opciones',
                            ],
                            [
                                'href' => urlConFiltros(['stock' => '0', 'catalogo' => '', 'pagina' => '']),
                                'seleccionada' => ($filtroStock === '0'),
                                'texto' => 'Con Stock',
                            ],
                            [
                                'href' => urlConFiltros(['stock' => '1', 'catalogo' => '', 'pagina' => '']),
                                'seleccionada' => ($filtroStock === '1'),
                                'texto' => 'Sin Stock',
                            ],
                        ];
                        if ($totales['no_encontrados'] > 0) {
                            $opcionesFiltroStock[] = [
                                'href' => urlConFiltros(['catalogo' => 'no_encontrado', 'stock' => '', 'correo' => '', 'pagina' => '']),
                                'seleccionada' => ($filtroCatalogo === 'no_encontrado'),
                                'texto' => 'No encontrado en catálogo',
                            ];
                        }
                        renderThFiltro(
                            'Band. stock',
                            'menu-filtro-stock',
                            ($filtroStock !== '' || $filtroCatalogo === 'no_encontrado'),
                            'Filtrar por Stock',
                            $opcionesFiltroStock
                        );

                        renderThFiltro(
                            'Band. correo',
                            'menu-filtro-correo',
                            $filtroCorreo !== '',
                            'Filtrar por Correo',
                            [
                                [
                                    'href' => urlConFiltros(['correo' => '', 'catalogo' => '', 'pagina' => '']),
                                    'seleccionada' => ($filtroCorreo === ''),
                                    'texto' => 'Todas las opciones',
                                ],
                                [
                                    'href' => urlConFiltros(['correo' => '1', 'catalogo' => '', 'pagina' => '']),
                                    'seleccionada' => ($filtroCorreo === '1'),
                                    'texto' => 'Correo enviado',
                                ],
                                [
                                    'href' => urlConFiltros(['correo' => '0', 'catalogo' => '', 'pagina' => '']),
                                    'seleccionada' => ($filtroCorreo === '0'),
                                    'texto' => 'Correo no enviado',
                                ],
                            ]
                        );

                        renderThFiltro(
                            'Estado',
                            'menu-filtro-estado',
                            $filtroDisponible !== '',
                            'Filtrar por Estado',
                            [
                                [
                                    'href' => urlConFiltros(['disponible' => '', 'pagina' => '']),
                                    'seleccionada' => ($filtroDisponible === ''),
                                    'texto' => 'Todas las opciones',
                                ],
                                [
                                    'href' => urlConFiltros(['disponible' => '1', 'pagina' => '']),
                                    'seleccionada' => ($filtroDisponible === '1'),
                                    'texto' => 'Disponible',
                                ],
                                [
                                    'href' => urlConFiltros(['disponible' => '0', 'pagina' => '']),
                                    'seleccionada' => ($filtroDisponible === '0'),
                                    'texto' => 'No disponible',
                                ],
                            ]
                        );
                        ?>

                        <th>Acciones</th>
                    </tr>
                    </thead>
                    <tbody id="tabla-configuraciones-body">
                    <?php renderFilasTablaConfiguracion($registros, $hayFiltrosActivos, $esPorCategoria, $listaGrupos); ?>
                    </tbody>
                </table>
            </div>

            <div id="paginacion-index">
                <?php renderPaginacionIndex($paginaActual, $totalPaginas, $totalRegistrosFiltrados, $porPagina, $urlPagina); ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<script src="<?= h(assetUrl('js/index.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    iniciarIndex({
        mensajeExito: <?= json_encode($mensajeExito, JSON_UNESCAPED_UNICODE) ?>,
        mensajeAdvertencia: <?= json_encode($mensajeAdvertencia, JSON_UNESCAPED_UNICODE) ?>,
        error: <?= json_encode($error, JSON_UNESCAPED_UNICODE) ?>,
        hayFiltrosActivos: <?= json_encode($hayFiltrosActivos) ?>,
        totalRegistros: <?= (int) $totalRegistrosFiltrados ?>,
        pagina: <?= (int) $paginaActual ?>,
        porPagina: <?= (int) $porPagina ?>,
        totalPaginas: <?= (int) $totalPaginas ?>,
        busqueda: <?= json_encode($busqueda, JSON_UNESCAPED_UNICODE) ?>,
        esPorCategoria: <?= json_encode($esPorCategoria) ?>,
        almCodigo: <?= json_encode($almActivo, JSON_UNESCAPED_UNICODE) ?>,
        csrfToken: <?= json_encode(generarTokenCsrf(), JSON_UNESCAPED_UNICODE) ?>
    });
});
</script>
<script>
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

    const estaAbierto = menu.classList.contains('menu-abierto');

    // Cerrar cualquier otro menú de filtro abierto
    document.querySelectorAll('.menu-filtro').forEach(function(m) {
        m.classList.remove('menu-abierto');
        const th = m.closest('.th-filtrable');
        if (th) th.classList.remove('th-menu-activo');
    });

    if (!estaAbierto) {
        menu.classList.add('menu-abierto');
        const thActual = menu.closest('.th-filtrable');
        if (thActual) thActual.classList.add('th-menu-activo');
    }
}

// Exponer en el objeto global window
window.toggleMenuFiltro = toggleMenuFiltro;

// Cerrar menús al hacer clic fuera de los encabezados filtrables
document.addEventListener('click', function(e) {
    if (!e.target.closest('.th-filtrable')) {
        document.querySelectorAll('.menu-filtro').forEach(function(m) {
            m.classList.remove('menu-abierto');
            const th = m.closest('.th-filtrable');
            if (th) th.classList.remove('th-menu-activo');
        });
    }
});

// Cerrar menús o salir de pantalla completa con la tecla Escape (priorizando SweetAlert y menús abiertos)
document.addEventListener('keydown', function(e) {
    if (e.key !== 'Escape') return;

    const menusAbiertos = document.querySelectorAll('.menu-filtro.menu-abierto');
    if (menusAbiertos.length > 0) {
        menusAbiertos.forEach(function(m) {
            m.classList.remove('menu-abierto');
            const th = m.closest('.th-filtrable');
            if (th) th.classList.remove('th-menu-activo');
        });
        return;
    }

    const swalAbierto = typeof Swal !== 'undefined' && typeof Swal.isVisible === 'function' && Swal.isVisible();
    if (!swalAbierto && typeof window.establecerPantallaCompletaTabla === 'function') {
        const panelTabla = document.getElementById('panel-tabla-index');
        if (panelTabla && panelTabla.classList.contains('tabla-pantalla-completa')) {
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
    url.searchParams.delete('ok');
    url.searchParams.delete('error');
    window.history.replaceState({}, document.title, url.pathname + (url.search ? url.search : ''));
}

/**
 * Muestra el modal de resultado tras ejecutar la revisión manual de stock,
 * indicando de forma simple si el correo se envió correctamente o si hubo un error.
 *
 * @param {Object} data Respuesta JSON de ejecutar_manual.php
 */
function mostrarResultadoRevisionStock(data) {
    const estadoCorreo = data.estado_correo || 'ninguno';

    if (estadoCorreo !== 'enviado' && estadoCorreo !== 'error') {
        Swal.fire({
            icon: 'success',
            title: '¡Stock revisado correctamente!',
            confirmButtonColor: '#059669',
            confirmButtonText: 'Aceptar'
        }).then(() => {
            window.location.reload();
        });
        return;
    }

    const esError = (estadoCorreo === 'error');
    const mensajeBanner = data.correo_estado_mensaje || (
        esError
            ? 'Hubo un error al enviar el correo de notificación.'
            : 'El correo de notificación se envió correctamente.'
    );

    const svgIcono = esError
        ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>'
        : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>';

    const claseBanner = esError ? 'swal-correo-banner--error' : 'swal-correo-banner--exito';

    Swal.fire({
        icon: esError ? 'warning' : 'success',
        title: esError ? 'Stock revisado' : '¡Stock revisado correctamente!',
        html: `
            <div class="swal-correo-banner ${claseBanner}">
                <span class="swal-correo-banner-icono">${svgIcono}</span>
                <span>${escapeHtml(mensajeBanner)}</span>
            </div>
        `,
        confirmButtonColor: esError ? '#d97706' : '#059669',
        confirmButtonText: 'Aceptar'
    }).then(() => {
        window.location.reload();
    });
}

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

    const estaAbierto = menu.classList.contains('menu-abierto');

    // Cerrar cualquier otro menú de filtro abierto
    document.querySelectorAll('.menu-filtro').forEach(function(m) {
        m.classList.remove('menu-abierto');
        const th = m.closest('.th-filtrable');
        if (th) th.classList.remove('th-menu-activo');
    });

    if (!estaAbierto) {
        menu.classList.add('menu-abierto');
        const thActual = menu.closest('.th-filtrable');
        if (thActual) thActual.classList.add('th-menu-activo');
    }
}

// Exponer en el objeto global window
window.toggleMenuFiltro = toggleMenuFiltro;

// Cerrar menús al hacer clic fuera de los encabezados filtrables
document.addEventListener('click', function(e) {
    if (!e.target.closest('.th-filtrable')) {
        document.querySelectorAll('.menu-filtro').forEach(function(m) {
            m.classList.remove('menu-abierto');
            const th = m.closest('.th-filtrable');
            if (th) th.classList.remove('th-menu-activo');
        });
    }
});

// Cerrar menús o salir de pantalla completa con la tecla Escape (priorizando SweetAlert y menús abiertos)
document.addEventListener('keydown', function(e) {
    if (e.key !== 'Escape') return;

    const menusAbiertos = document.querySelectorAll('.menu-filtro.menu-abierto');
    if (menusAbiertos.length > 0) {
        menusAbiertos.forEach(function(m) {
            m.classList.remove('menu-abierto');
            const th = m.closest('.th-filtrable');
            if (th) th.classList.remove('th-menu-activo');
        });
        return;
    }

    const swalAbierto = typeof Swal !== 'undefined' && typeof Swal.isVisible === 'function' && Swal.isVisible();
    if (!swalAbierto && typeof window.establecerPantallaCompletaTabla === 'function') {
        const panelTabla = document.getElementById('panel-tabla-index');
        if (panelTabla && panelTabla.classList.contains('tabla-pantalla-completa')) {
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
    url.searchParams.delete('ok');
    url.searchParams.delete('error');
    window.history.replaceState({}, document.title, url.pathname + (url.search ? url.search : ''));
}

/**
 * Muestra el modal de resultado tras ejecutar la revisión manual de stock,
 * indicando de forma simple si el correo se envió correctamente o si hubo un error.
 *
 * @param {Object} data Respuesta JSON de ejecutar_manual.php
 */
function mostrarResultadoRevisionStock(data) {
    const estadoCorreo = data.estado_correo || 'ninguno';

    if (estadoCorreo !== 'enviado' && estadoCorreo !== 'error') {
        Swal.fire({
            icon: 'success',
            title: '¡Stock revisado correctamente!',
            confirmButtonColor: '#059669',
            confirmButtonText: 'Aceptar'
        }).then(() => {
            window.location.reload();
        });
        return;
    }

    const esError = (estadoCorreo === 'error');
    const mensajeBanner = data.correo_estado_mensaje || (
        esError
            ? 'Hubo un error al enviar el correo de notificación.'
            : 'El correo de notificación se envió correctamente.'
    );

    const svgIcono = esError
        ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>'
        : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>';

    const claseBanner = esError ? 'swal-correo-banner--error' : 'swal-correo-banner--exito';

    Swal.fire({
        icon: esError ? 'warning' : 'success',
        title: esError ? 'Stock revisado' : '¡Stock revisado correctamente!',
        html: `
            <div class="swal-correo-banner ${claseBanner}">
                <span class="swal-correo-banner-icono">${svgIcono}</span>
                <span>${escapeHtml(mensajeBanner)}</span>
            </div>
        `,
        confirmButtonColor: esError ? '#d97706' : '#059669',
        confirmButtonText: 'Aceptar'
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
    const almCodigoActivo = config.almCodigo ? String(config.almCodigo) : '';
    const csrfTokenIndex = config.csrfToken ? String(config.csrfToken) : '';

    // 1. Mostrar modales para mensajes de sesión o URL (sin alertas estáticas en HTML)
    if (config.mensajeAdvertencia) {
        Swal.fire({
            icon: 'warning',
            title: 'Stock revisado',
            html: config.mensajeAdvertencia,
            confirmButtonColor: '#d97706',
            confirmButtonText: 'Aceptar'
        });
        limpiarParametrosEstadoUrl();
    } else if (config.mensajeExito) {
        Swal.fire({
            icon: 'success',
            title: '¡Operación Exitosa!',
            html: config.mensajeExito,
            timer: 3500,
            timerProgressBar: true,
            confirmButtonColor: '#2563eb',
            confirmButtonText: 'Aceptar'
        });
        limpiarParametrosEstadoUrl();
    } else if (config.error) {
        Swal.fire({
            icon: 'error',
            title: 'Atención',
            html: config.error,
            confirmButtonColor: '#dc2626',
            confirmButtonText: 'Entendido'
        });
    }

    // 2. Control animado para "Revisar Stock" (con modal de progreso según tiempo de respuesta)
    const formEjecutar = document.querySelector('.form-ejecutar-manual');
    if (formEjecutar) {
        formEjecutar.addEventListener('submit', function(e) {
            e.preventDefault();

            Swal.fire({
                title: '¿Estás seguro de revisar el inventario?',
                text: 'Se analizará el inventario actual y se enviarán correos si existen alertas de stock que no se enviaron por correo.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#059669',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Sí, ejecutar ahora',
                cancelButtonText: 'No',
                reverseButtons: true,
                focusCancel: true
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Ejecutando alertas...',
                        html: 'Por favor espera un momento...',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    });

                    const formData = new FormData(formEjecutar);
                    formData.append('formato', 'json');

                    fetch('ejecutar_manual.php', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: formData
                    })
                    .then(response => {
                        return response.json().then(data => ({
                            status: response.status,
                            data: data
                        })).catch(() => ({
                            status: response.status,
                            data: { exito: false, error: 'Respuesta inválida del servidor.' }
                        }));
                    })
                    .then(({ status, data }) => {
                        if (status === 200 && data.exito) {
                            if (data.en_curso) {
                                Swal.fire({
                                    icon: 'info',
                                    title: 'Proceso en curso',
                                    text: data.mensaje || 'Ya hay una revisión de alertas en ejecución en este momento. Por favor espera a que finalice.',
                                    confirmButtonColor: '#2563eb',
                                    confirmButtonText: 'Entendido'
                                });
                            } else {
                                mostrarResultadoRevisionStock(data);
                            }
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error en la ejecución',
                                text: data.error || 'Ocurrió un error inesperado al procesar las alertas.',
                                confirmButtonColor: '#dc2626'
                            });
                        }
                    })
                    .catch(err => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error de conexión',
                            text: 'No se pudo comunicar con el servidor: ' + err.message,
                            confirmButtonColor: '#dc2626'
                        });
                    });
                }
            });
        });
    }

    // 3. Control animado para botones "Desactivar" y "Reactivar" (delegado para soportar paginación AJAX)
    document.addEventListener('submit', function(e) {
        const form = e.target.closest ? e.target.closest('.form-eliminar') : null;
        if (!form) return;

        e.preventDefault();

        const accion = form.querySelector('input[name="accion"]')?.value || 'eliminar';
        const artCodigo = form.querySelector('input[name="art_codigo"]')?.value || '';
        const artNombre = form.querySelector('input[name="art_nombre"]')?.value || '';
        const categoria = form.querySelector('input[name="categoria"]')?.value || '';
        const famNombre = form.querySelector('input[name="fam_nombre"]')?.value || '';
        const tfaNombre = form.querySelector('input[name="tfa_nombre"]')?.value || '';
        const idGrupoItem = form.querySelector('input[name="id_grupo"]')?.value || '';
        const esGrupoItem = (idGrupoItem !== '');
        const esCategoriaItem = (form.querySelector('input[name="es_categoria"]')?.value === '1') || esPorCategoria;
        const esReactivar = (accion === 'reactivar');

        let detalleArticulo = '';
        if (artNombre && !esGrupoItem) {
            detalleArticulo += `<div class="swal-articulo-nombre">${escapeHtml(artNombre)}</div>`;
        }

        if (!esCategoriaItem && !esGrupoItem && (categoria || famNombre || tfaNombre)) {
            detalleArticulo += `
                <div class="swal-articulo-detalle">
                    <div class="swal-articulo-detalle-fila"><span>Categoría:</span> <strong>${escapeHtml(categoria || '—')}</strong></div>
                    <div class="swal-articulo-detalle-fila"><span>Familia:</span> <strong>${escapeHtml(famNombre || '—')}</strong></div>
                    <div class="swal-articulo-detalle-fila"><span>Tipo familia:</span> <strong>${escapeHtml(tfaNombre || '—')}</strong></div>
                </div>
            `;
        }

        const objetoTexto = esGrupoItem ? 'el grupo' : (esCategoriaItem ? 'la categoría' : 'el artículo');
        const etiquetaObjetivo = esGrupoItem ? (artNombre || artCodigo) : artCodigo;
        const titulo = esReactivar ? '¿Reactivar configuración?' : '¿Desactivar configuración?';
        const mensaje = esReactivar
            ? `¿Deseas volver a habilitar ${objetoTexto} <strong>${escapeHtml(etiquetaObjetivo)}</strong> para el monitoreo de stock?${detalleArticulo}`
            : `¿Estás seguro de desactivar ${objetoTexto} <strong>${escapeHtml(etiquetaObjetivo)}</strong>?${detalleArticulo}`;
        const icono = esReactivar ? 'question' : 'warning';
        const colorConfirmar = esReactivar ? '#059669' : '#dc2626';
        const textoConfirmar = esReactivar ? 'Sí, reactivar' : 'Sí, desactivar';

        Swal.fire({
            title: titulo,
            html: mensaje,
            icon: icono,
            showCancelButton: true,
            confirmButtonColor: colorConfirmar,
            cancelButtonColor: '#64748b',
            confirmButtonText: textoConfirmar,
            cancelButtonText: 'No',
            reverseButtons: true,
            focusCancel: true
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    title: esReactivar ? 'Reactivando...' : 'Desactivando...',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: () => {
                        Swal.showLoading();
                    }
                });

                const formData = new FormData(form);
                formData.append('formato', 'json');

                fetch('cambiar_estado.php', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                })
                .then(response => {
                    return response.json().then(data => ({
                        status: response.status,
                        data: data
                    })).catch(() => ({
                        status: response.status,
                        data: { exito: false, error: 'Respuesta inválida del servidor.' }
                    }));
                })
                .then(({ status, data }) => {
                    if (status === 200 && data.exito) {
                        Swal.fire({
                            icon: 'success',
                            title: esReactivar ? '¡Reactivado!' : '¡Desactivado!',
                            text: data.mensaje,
                            timer: 3000,
                            timerProgressBar: true,
                            showConfirmButton: false
                        }).then(() => {
                            window.location.reload();
                        });
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: data.error || 'No se pudo completar la operación.',
                            confirmButtonColor: '#dc2626'
                        });
                    }
                })
                .catch(err => {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error de conexión',
                        text: err.message,
                        confirmButtonColor: '#dc2626'
                    });
                });
            }
        });
    });

    // 4. Búsqueda de artículos en BD con timer de 300ms y paginación AJAX en index
    const inputArticulo = document.getElementById('articulo');
    const formBusqueda = document.querySelector('.busqueda-form');
    const tablaContenedor = document.querySelector('.tabla-contenedor');
    const tablaCuerpo = document.getElementById('tabla-configuraciones-body');
    const parrafoResultados = document.getElementById('busqueda-resultados');
    const paginacionContenedor = document.getElementById('paginacion-index');
    const btnLimpiarFiltros = document.getElementById('btn-limpiar-filtros');

    let busquedaActual = (config.busqueda !== undefined && config.busqueda !== null)
        ? String(config.busqueda).trim()
        : (inputArticulo ? inputArticulo.value.trim() : '');
    let paginaActual = Number(config.pagina) || 1;
    let porPaginaActual = Number(config.porPagina) || 10;
    let timerBusqueda = null;
    let abortController = null;

    function sincronizarEnlacesFiltros(q, porPagina) {
        document.querySelectorAll('.menu-filtro a.opcion-filtro').forEach(enlace => {
            try {
                const urlEnlace = new URL(enlace.href, window.location.origin);
                if (q !== '') {
                    urlEnlace.searchParams.set('q', q);
                } else {
                    urlEnlace.searchParams.delete('q');
                }
                if (porPagina !== 10) {
                    urlEnlace.searchParams.set('por_pagina', String(porPagina));
                } else {
                    urlEnlace.searchParams.delete('por_pagina');
                }
                urlEnlace.searchParams.delete('pagina');
                const query = urlEnlace.searchParams.toString();
                enlace.setAttribute('href', 'index.php' + (query ? `?${query}` : ''));
            } catch (_) {}
        });

        const hiddenPorPagina = document.getElementById('hidden-por-pagina');
        if (hiddenPorPagina) {
            hiddenPorPagina.value = String(porPagina);
        }
    }

    function cargarTablaIndex(opciones = {}) {
        if (!tablaCuerpo) return;

        const q = opciones.q !== undefined ? String(opciones.q).trim() : busquedaActual;
        const pagina = opciones.pagina !== undefined ? Math.max(1, Number(opciones.pagina) || 1) : paginaActual;
        const porPagina = opciones.porPagina !== undefined ? (Number(opciones.porPagina) || 10) : porPaginaActual;

        const urlNavegador = new URL(window.location.href);
        urlNavegador.searchParams.delete('ok');
        urlNavegador.searchParams.delete('error');
        urlNavegador.searchParams.delete('ajax');

        if (q !== '') {
            urlNavegador.searchParams.set('q', q);
        } else {
            urlNavegador.searchParams.delete('q');
        }

        if (pagina > 1) {
            urlNavegador.searchParams.set('pagina', String(pagina));
        } else {
            urlNavegador.searchParams.delete('pagina');
        }

        if (porPagina !== 10) {
            urlNavegador.searchParams.set('por_pagina', String(porPagina));
        } else {
            urlNavegador.searchParams.delete('por_pagina');
        }

        const urlFetch = new URL(urlNavegador.toString());
        urlFetch.searchParams.set('ajax', '1');

        if (abortController) {
            abortController.abort();
        }
        abortController = new AbortController();

        if (tablaContenedor) {
            tablaContenedor.classList.add('tabla-cargando');
        }

        fetch(urlFetch.toString(), {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            signal: abortController.signal
        })
        .then(res => res.json())
        .then(data => {
            if (!data || !data.exito) {
                throw new Error((data && data.error) || 'No se pudo actualizar la tabla.');
            }

            busquedaActual = q;
            paginaActual = Number(data.pagina) || 1;
            porPaginaActual = Number(data.por_pagina) || porPagina;

            if (paginaActual > 1) {
                urlNavegador.searchParams.set('pagina', String(paginaActual));
            } else {
                urlNavegador.searchParams.delete('pagina');
            }

            if (window.history.replaceState) {
                const searchStr = urlNavegador.searchParams.toString();
                window.history.replaceState({}, document.title, urlNavegador.pathname + (searchStr ? `?${searchStr}` : ''));
            }

            tablaCuerpo.innerHTML = data.tbody_html || '';

            if (paginacionContenedor && data.paginacion_html !== undefined) {
                paginacionContenedor.innerHTML = data.paginacion_html;
            }

            if (parrafoResultados) {
                if (data.hay_filtros_activos && data.resumen_html) {
                    parrafoResultados.style.display = 'block';
                    parrafoResultados.innerHTML = data.resumen_html;
                } else {
                    parrafoResultados.style.display = 'none';
                    parrafoResultados.innerHTML = '';
                }
            }

            if (btnLimpiarFiltros) {
                btnLimpiarFiltros.style.display = data.hay_filtros_activos ? '' : 'none';
            }

            sincronizarEnlacesFiltros(q, porPaginaActual);

            if (opciones.scrollTabla && tablaContenedor) {
                tablaContenedor.scrollTop = 0;
            }
        })
        .catch(err => {
            if (err && err.name === 'AbortError') {
                return;
            }
            Swal.fire({
                icon: 'error',
                title: 'Error al consultar',
                text: (err && err.message) || 'No se pudo actualizar el listado.',
                confirmButtonColor: '#dc2626'
            });
        })
        .finally(() => {
            if (tablaContenedor) {
                tablaContenedor.classList.remove('tabla-cargando');
            }
        });
    }

    if (inputArticulo && tablaCuerpo) {
        if (formBusqueda) {
            formBusqueda.addEventListener('submit', function(e) {
                e.preventDefault();
                clearTimeout(timerBusqueda);
                const nuevoTermino = inputArticulo.value.trim();
                if (nuevoTermino !== busquedaActual) {
                    cargarTablaIndex({ q: nuevoTermino, pagina: 1 });
                }
            });
        }

        inputArticulo.addEventListener('input', function() {
            clearTimeout(timerBusqueda);
            timerBusqueda = setTimeout(() => {
                const nuevoTermino = inputArticulo.value.trim();
                if (nuevoTermino === busquedaActual) {
                    return;
                }
                cargarTablaIndex({ q: nuevoTermino, pagina: 1 });
            }, 300);
        });

        inputArticulo.addEventListener('search', function() {
            clearTimeout(timerBusqueda);
            const nuevoTermino = inputArticulo.value.trim();
            if (nuevoTermino !== busquedaActual) {
                cargarTablaIndex({ q: nuevoTermino, pagina: 1 });
            }
        });
    }

    if (paginacionContenedor) {
        paginacionContenedor.addEventListener('click', function(e) {
            const enlace = e.target.closest ? e.target.closest('a.paginacion-btn[data-pagina]') : null;
            if (!enlace) return;
            e.preventDefault();
            clearTimeout(timerBusqueda);
            const nuevaPagina = Number(enlace.dataset.pagina) || 1;
            cargarTablaIndex({ pagina: nuevaPagina, scrollTabla: true });
        });

        paginacionContenedor.addEventListener('change', function(e) {
            if (e.target && e.target.id === 'por-pagina-index') {
                clearTimeout(timerBusqueda);
                const nuevoTam = Number(e.target.value) || 10;
                cargarTablaIndex({ pagina: 1, porPagina: nuevoTam, scrollTabla: true });
            }
        });
    }

    // 5. Modo pantalla completa para el panel de búsqueda, tabla y paginación
    const panelTabla = document.getElementById('panel-tabla-index');
    const btnPantallaCompleta = document.getElementById('btn-pantalla-completa');
    const STORAGE_FULLSCREEN_KEY = 'index_tabla_fullscreen';

    function establecerPantallaCompletaTabla(activo) {
        if (!panelTabla || !btnPantallaCompleta) return;

        const activar = Boolean(activo);
        panelTabla.classList.toggle('tabla-pantalla-completa', activar);
        document.body.classList.toggle('tabla-fullscreen-abierta', activar);
        btnPantallaCompleta.classList.toggle('activo', activar);
        btnPantallaCompleta.setAttribute('aria-pressed', activar ? 'true' : 'false');
        const tituloFullscreen = activar ? 'Salir de pantalla completa (Esc)' : 'Ver tabla en pantalla completa';
        btnPantallaCompleta.setAttribute('title', tituloFullscreen);
        btnPantallaCompleta.setAttribute('aria-label', tituloFullscreen);

        try {
            if (activar) {
                sessionStorage.setItem(STORAGE_FULLSCREEN_KEY, '1');
            } else {
                sessionStorage.removeItem(STORAGE_FULLSCREEN_KEY);
            }
        } catch (_) {}
    }

    window.establecerPantallaCompletaTabla = establecerPantallaCompletaTabla;

    const btnRecargarPagina = document.getElementById('btn-recargar-pagina');
    if (btnRecargarPagina) {
        btnRecargarPagina.addEventListener('click', function(e) {
            e.preventDefault();
            window.location.reload();
        });
    }

    // 6. Exportar tabla completa (o con filtros activos) y hora de exportación a Excel (.xlsx)
    //    revisando primero el stock actualizado del almacén correspondiente.
    const btnExportarExcel = document.getElementById('btn-exportar-excel');
    if (btnExportarExcel) {
        const CLAVES_FILTROS_EXCEL = ['disponible', 'stock', 'correo', 'catalogo', 'grupo', 'categoria', 'familia', 'tfa', 'orden'];

        function ejecutarExportacionExcel(csrfToken, almacenCodigo, aplicarFiltros, urlActual, valorBusqueda) {
            Swal.fire({
                title: 'Generando Excel...',
                html: 'Revisando el stock del almacén y preparando el archivo.<br><small style="color: #64748b;">Por favor espera un momento...</small>',
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            const formData = new FormData();
            formData.append('csrf_token', csrfToken);
            formData.append('almacen', almacenCodigo);
            formData.append('formato', 'json');

            if (aplicarFiltros) {
                CLAVES_FILTROS_EXCEL.forEach((clave) => {
                    const valor = urlActual.searchParams.get(clave);
                    if (valor !== null && valor !== '') {
                        formData.append(clave, valor);
                    }
                });

                if (valorBusqueda !== '') {
                    formData.append('q', valorBusqueda);
                }
            }

            fetch('exportar_excel.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(async (response) => {
                const contentType = (response.headers.get('Content-Type') || '').toLowerCase();

                if (!response.ok || contentType.includes('application/json')) {
                    let dataError = { error: 'No se pudo generar el archivo Excel.' };
                    try {
                        dataError = await response.json();
                    } catch (_) {}
                    const err = new Error(dataError.error || 'No se pudo generar el archivo Excel.');
                    err.redirigir = dataError.redirigir || null;
                    throw err;
                }

                const blob = await response.blob();
                const disposition = response.headers.get('Content-Disposition') || '';
                let nombreArchivo = 'reporte_stock.xlsx';
                const matchNombre = disposition.match(/filename="?([^";]+)"?/i);
                if (matchNombre && matchNombre[1]) {
                    nombreArchivo = matchNombre[1].trim();
                }

                return { blob, nombreArchivo };
            })
            .then(({ blob, nombreArchivo }) => {
                const urlDescarga = URL.createObjectURL(blob);
                const enlace = document.createElement('a');
                enlace.href = urlDescarga;
                enlace.download = nombreArchivo;
                document.body.appendChild(enlace);
                enlace.click();
                enlace.remove();
                setTimeout(() => URL.revokeObjectURL(urlDescarga), 4000);

                Swal.fire({
                    icon: 'success',
                    title: '¡Excel generado correctamente!',
                    confirmButtonColor: '#15803d',
                    confirmButtonText: 'Aceptar'
                }).then(() => {
                    window.location.reload();
                });
            })
            .catch((err) => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error al exportar',
                    text: (err && err.message) || 'Ocurrió un error inesperado al exportar el reporte.',
                    confirmButtonColor: '#dc2626',
                    confirmButtonText: 'Entendido'
                }).then(() => {
                    if (err && err.redirigir) {
                        window.location.href = err.redirigir;
                    }
                });
            });
        }

        btnExportarExcel.addEventListener('click', function() {
            const csrfToken = btnExportarExcel.dataset.csrf || '';
            const almacenCodigo = btnExportarExcel.dataset.almacen || '';
            const urlActual = new URL(window.location.href);
            const valorBusqueda = inputArticulo
                ? inputArticulo.value.trim()
                : (urlActual.searchParams.get('q') || '').trim();

            const hayFiltrosDetectados = valorBusqueda !== '' || CLAVES_FILTROS_EXCEL.some((clave) => {
                const valor = urlActual.searchParams.get(clave);
                return valor !== null && valor.trim() !== '';
            });

            if (hayFiltrosDetectados) {
                Swal.fire({
                    title: '¿Cómo deseas exportar a Excel?',
                    text: 'Se detectaron filtros activos. Antes de generar el Excel se revisará el stock del almacén. ¿Deseas exportar solo con los filtros aplicados o exportar todos los registros?',
                    icon: 'question',
                    showDenyButton: true,
                    showCancelButton: true,
                    confirmButtonColor: '#15803d',
                    denyButtonColor: '#2563eb',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Con filtros aplicados',
                    denyButtonText: 'Exportar todo',
                    cancelButtonText: 'Cancelar',
                    reverseButtons: true,
                    focusCancel: true
                }).then((result) => {
                    if (result.isConfirmed) {
                        ejecutarExportacionExcel(csrfToken, almacenCodigo, true, urlActual, valorBusqueda);
                    } else if (result.isDenied) {
                        ejecutarExportacionExcel(csrfToken, almacenCodigo, false, urlActual, valorBusqueda);
                    }
                });
                return;
            }

            Swal.fire({
                title: '¿Exportar tabla a Excel?',
                text: 'Antes de generar el archivo Excel se revisará el stock actual del almacén y se exportarán todos los registros.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#15803d',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Sí, exportar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                focusCancel: true
            }).then((result) => {
                if (result.isConfirmed) {
                    ejecutarExportacionExcel(csrfToken, almacenCodigo, false, urlActual, valorBusqueda);
                }
            });
        });
    }

    // 7. Modal de desglose de artículos por categoría (modo Materia Prima)
    function abrirModalDesgloseCategoria(linCodigo, linNombre, almacenParam) {
        if (typeof Swal === 'undefined') return;

        let controlador = null;

        const tituloModal = linNombre
            ? `Artículos de ${escapeHtml(linNombre)} (${escapeHtml(linCodigo)})`
            : `Artículos de la categoría ${escapeHtml(linCodigo)}`;

        Swal.fire({
            title: tituloModal,
            html: `<div class="desglose-modal">${construirHtmlPanelDesglose('swal-desglose', 'Cargando artículos de la categoría...')}</div>`,
            width: 'min(1160px, 96vw)',
            customClass: { popup: 'swal-catalogo-ancho' },
            showConfirmButton: false,
            showCloseButton: true,
            didClose: () => {
                if (controlador) {
                    controlador.cancelar();
                    controlador = null;
                }
            },
            didOpen: () => {
                controlador = crearControladorDesgloseCategoria('swal-desglose');
                controlador.cargar(linCodigo, almacenParam || almCodigoActivo || '');
            }
        });
    }

    document.addEventListener('click', function(e) {
        const btnDesglose = e.target.closest ? e.target.closest('.js-ver-desglose') : null;
        if (!btnDesglose) return;

        const linCodigo = btnDesglose.dataset.codigo || '';
        const linNombre = btnDesglose.dataset.nombre || '';
        const almBtn = btnDesglose.dataset.almacen || almCodigoActivo || '';
        if (linCodigo) {
            abrirModalDesgloseCategoria(linCodigo, linNombre, almBtn);
        }
    });

    // 8. Gestión completa de Grupos (Crear, Editar, Asignar rápido y Desglose por categoría)
    if (esPorCategoria) {
        function cerrarMenusGrupo() {
            document.querySelectorAll('.grupo-dropdown-wrap.abierto').forEach((wrap) => {
                wrap.classList.remove('abierto');
                const btn = wrap.querySelector('.js-toggle-grupo-menu');
                if (btn) btn.setAttribute('aria-expanded', 'false');
            });
        }

        function abrirModalGrupo(idGrupoEditar = null, preseleccionarLin = '') {
            const esEdicion = Boolean(idGrupoEditar);
            Swal.fire({
                title: esEdicion ? 'Cargando grupo...' : 'Cargando categorías...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            const params = new URLSearchParams({
                accion: 'datos_modal_grupo',
                alm: almCodigoActivo
            });
            if (esEdicion) {
                params.set('id_grupo', String(idGrupoEditar));
            }

            fetch(`gestionar_grupos.php?${params.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then((r) => r.json().then((d) => ({ ok: r.ok, data: d })))
            .then(({ ok, data }) => {
                if (!ok || !data || !data.exito) {
                    throw new Error((data && data.error) || 'No se pudieron cargar los datos del grupo.');
                }

                const grupo = data.grupo || null;
                const categorias = Array.isArray(data.categorias) ? data.categorias : [];

                const nombreInit = grupo ? (grupo.nombre || '') : '';
                const stockMinInit = grupo ? (grupo.stock_minimo || '0.00000') : '';
                const dispInit = grupo ? Number(grupo.disponible) : 1;

                let listaCatsHtml = '';
                if (categorias.length === 0) {
                    listaCatsHtml = '<div class="modal-grupo-vacio">No hay categorías libres configuradas en este almacén. Primero registra categorías con "+ Nuevo registro".</div>';
                } else {
                    listaCatsHtml = categorias.map((cat) => {
                        const checked = Boolean(cat.seleccionada) || (preseleccionarLin !== '' && cat.lin_codigo === preseleccionarLin);
                        const textoBusqueda = `${cat.lin_codigo} ${cat.lin_nombre}`.toLowerCase();
                        const badgeEstado = cat.seleccionada
                            ? '<span class="badge-cat-en-grupo">En el grupo</span>'
                            : '<span class="badge-cat-sin-grupo">Sin grupo</span>';
                        return `
                            <label class="modal-grupo-cat-item" data-texto="${escapeHtml(textoBusqueda)}">
                                <input type="checkbox" class="js-chk-cat-grupo" value="${escapeHtml(cat.lin_codigo)}" ${checked ? 'checked' : ''}>
                                <span class="modal-grupo-cat-cod">${escapeHtml(cat.lin_codigo)}</span>
                                <span class="modal-grupo-cat-nom">${escapeHtml(cat.lin_nombre)} ${badgeEstado}</span>
                                <span class="modal-grupo-cat-stock">${escapeHtml(cat.stock_formateado || '0.000')}</span>
                            </label>
                        `;
                    }).join('');
                }

                let catAbortController = null;
                let catTimerBusqueda = null;
                let catPagina = 1;
                let catPorPagina = 10;
                let catSoloStock = false;
                let catOrden = 'defecto';
                let catUltimaBusqueda = '';
                let catItemsPagina = [];

                Swal.fire({
                    title: esEdicion ? `Editar grupo: ${escapeHtml(nombreInit)}` : 'Crear nuevo grupo',
                    width: 'min(920px, 95vw)',
                    html: `
                        <div id="swal-grp-vista-form" class="modal-grupo-form">
                            <div class="modal-grupo-campo">
                                <label for="swal-grp-nombre">Nombre del grupo</label>
                                <input type="text" id="swal-grp-nombre" maxlength="50" value="${escapeHtml(nombreInit)}" placeholder="Ej. USO PESADO" autocomplete="off">
                            </div>
                            <div class="modal-grupo-fila-2">
                                <div class="modal-grupo-campo">
                                    <label for="swal-grp-minimo">Stock mínimo del grupo</label>
                                    <input type="number" id="swal-grp-minimo" min="0" max="999999999.99999" step="0.00001" value="${escapeHtml(stockMinInit)}" placeholder="0.00000">
                                </div>
                                <div class="modal-grupo-campo">
                                    <label for="swal-grp-disponible">Estado</label>
                                    <select id="swal-grp-disponible">
                                        <option value="1" ${dispInit === 1 ? 'selected' : ''}>Disponible (Activo)</option>
                                        <option value="0" ${dispInit === 0 ? 'selected' : ''}>No disponible (Inactivo)</option>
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
                    `,
                    showCancelButton: true,
                    confirmButtonColor: '#2563eb',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: esEdicion ? 'Guardar cambios' : 'Crear grupo',
                    cancelButtonText: 'Cancelar',
                    reverseButtons: true,
                    didClose: () => {
                        clearTimeout(catTimerBusqueda);
                        if (catAbortController) {
                            catAbortController.abort();
                            catAbortController = null;
                        }
                    },
                    didOpen: () => {
                        const vistaForm = document.getElementById('swal-grp-vista-form');
                        const vistaCatalogo = document.getElementById('swal-grp-vista-catalogo');
                        const accionesSwal = Swal.getActions();
                        const inpNom = document.getElementById('swal-grp-nombre');
                        const inpBusq = document.getElementById('swal-grp-buscar-cat');
                        const lista = document.getElementById('swal-grp-lista-cats');
                        const contador = document.getElementById('swal-grp-contador');
                        const btnAbrirCat = document.getElementById('swal-grp-btn-catalogo');
                        const btnVolverForm = document.getElementById('swal-grp-volver-form');

                        const catBuscador = document.getElementById('swal-grp-cat-buscador');
                        const catBtnSoloStock = document.getElementById('swal-grp-cat-solo-stock');
                        const catSelectOrden = document.getElementById('swal-grp-cat-orden');
                        const catLista = document.getElementById('swal-grp-cat-lista');
                        const catPag = document.getElementById('swal-grp-cat-paginacion');

                        function actualizarContador() {
                            if (!lista || !contador) return;
                            const n = lista.querySelectorAll('.js-chk-cat-grupo:checked').length;
                            contador.textContent = `${n} ${n === 1 ? 'seleccionada' : 'seleccionadas'}`;
                        }

                        function obtenerCodigosEnLista() {
                            const set = new Set();
                            if (!lista) return set;
                            lista.querySelectorAll('.js-chk-cat-grupo:checked').forEach((el) => set.add(el.value));
                            return set;
                        }

                        function agregarCategoriaDesdeCatalogo(catObj) {
                            if (!lista || !catObj || !catObj.codigo) return;
                            const existente = lista.querySelector(`.js-chk-cat-grupo[value="${CSS.escape(catObj.codigo)}"]`);
                            if (existente) {
                                existente.checked = true;
                            } else {
                                const vacio = lista.querySelector('.modal-grupo-vacio');
                                if (vacio) vacio.remove();
                                const textoBusqueda = `${catObj.codigo} ${catObj.nombre}`.toLowerCase();
                                const itemHtml = `
                                    <label class="modal-grupo-cat-item" data-texto="${escapeHtml(textoBusqueda)}">
                                        <input type="checkbox" class="js-chk-cat-grupo" value="${escapeHtml(catObj.codigo)}" checked>
                                        <span class="modal-grupo-cat-cod">${escapeHtml(catObj.codigo)}</span>
                                        <span class="modal-grupo-cat-nom">${escapeHtml(catObj.nombre)} <span class="badge-cat-nueva">Catálogo</span></span>
                                        <span class="modal-grupo-cat-stock">${escapeHtml(catObj.stock_formateado || '0.000')}</span>
                                    </label>
                                `;
                                lista.insertAdjacentHTML('afterbegin', itemHtml);
                            }
                            actualizarContador();
                        }

                        function renderizarCatalogoGrupo(items) {
                            catItemsPagina = Array.isArray(items) ? items : [];
                            if (!catLista) return;

                            if (catItemsPagina.length === 0) {
                                catLista.innerHTML = '<div class="catalogo-vacio">No se encontraron categorías disponibles en el catálogo.</div>';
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
                                html += `
                                    <tr class="fila-catalogo-modal">
                                        <td class="catalogo-celda-codigo">${escapeHtml(cat.codigo)}</td>
                                        <td class="catalogo-celda-nombre">${escapeHtml(cat.nombre)}</td>
                                        <td class="catalogo-celda-articulos"><span class="badge badge-sin-datos">${cantArt} ${cantArt === 1 ? 'artículo' : 'artículos'}</span></td>
                                        <td class="catalogo-celda-stock"><span class="articulo-stock-tag">${escapeHtml(cat.stock_formateado || '0.000')}</span></td>
                                        <td class="catalogo-celda-accion">
                                            ${yaAgregada
                                                ? '<span class="badge badge-activo badge-sm">✓ Agregada</span>'
                                                : `<button type="button" class="btn btn-primario btn-elegir-art js-elegir-cat-para-grupo" data-codigo="${escapeHtml(cat.codigo)}">Agregar</button>`
                                            }
                                        </td>
                                    </tr>
                                `;
                            });

                            html += '</tbody></table>';
                            catLista.innerHTML = html;
                        }

                        function cargarCatalogoGrupo(scrollArriba = false) {
                            if (!catLista) return;
                            const termino = catBuscador ? catBuscador.value.trim() : '';

                            if (catAbortController) catAbortController.abort();
                            catAbortController = new AbortController();

                            if (!catLista.querySelector('table')) {
                                catLista.innerHTML = '<div class="catalogo-cargando">Cargando categorías...</div>';
                            } else {
                                catLista.classList.add('catalogo-cargando-estado');
                            }

                            const paramsCat = new URLSearchParams({
                                catalogo: '1',
                                alm: almCodigoActivo || '',
                                q: termino,
                                solo_stock: catSoloStock ? '1' : '0',
                                orden: catOrden,
                                pagina: String(catPagina),
                                por_pagina: String(catPorPagina)
                            });

                            fetch(`consultar_articulo.php?${paramsCat.toString()}`, { signal: catAbortController.signal })
                                .then((r) => r.json())
                                .then((res) => {
                                    if (!res || !res.exito || !Array.isArray(res.articulos)) {
                                        throw new Error((res && res.error) || 'No se pudo cargar el catálogo.');
                                    }
                                    catUltimaBusqueda = termino;
                                    catPagina = Number(res.pagina) || 1;
                                    catPorPagina = Number(res.por_pagina) || catPorPagina;
                                    renderizarCatalogoGrupo(res.articulos);

                                    if (catPag && typeof construirHtmlPaginacion === 'function') {
                                        catPag.innerHTML = construirHtmlPaginacion({
                                            pagina: catPagina,
                                            totalPaginas: Number(res.total_paginas) || 1,
                                            total: Number(res.total) || 0,
                                            porPagina: catPorPagina,
                                            etiquetaItem: 'categorías',
                                            sufijoExtra: catSoloStock ? '(solo con stock)' : ''
                                        });
                                    }
                                    if (scrollArriba) catLista.scrollTop = 0;
                                })
                                .catch((err) => {
                                    if (err && err.name === 'AbortError') return;
                                    catLista.innerHTML = `<div class="catalogo-error">Error: ${escapeHtml((err && err.message) || 'No se pudo cargar el catálogo.')}</div>`;
                                    if (catPag) catPag.innerHTML = '';
                                })
                                .finally(() => {
                                    catLista.classList.remove('catalogo-cargando-estado');
                                });
                        }

                        if (lista) {
                            lista.addEventListener('change', actualizarContador);
                            actualizarContador();
                        }

                        if (inpBusq && lista) {
                            inpBusq.addEventListener('input', () => {
                                const q = inpBusq.value.trim().toLowerCase();
                                lista.querySelectorAll('.modal-grupo-cat-item').forEach((el) => {
                                    const txt = el.dataset.texto || '';
                                    el.style.display = (q === '' || txt.includes(q)) ? '' : 'none';
                                });
                            });
                        }

                        if (btnAbrirCat && vistaForm && vistaCatalogo) {
                            btnAbrirCat.addEventListener('click', () => {
                                vistaForm.style.display = 'none';
                                vistaCatalogo.style.display = 'block';
                                if (accionesSwal) accionesSwal.style.display = 'none';
                                cargarCatalogoGrupo(true);
                                if (catBuscador) setTimeout(() => catBuscador.focus(), 60);
                            });
                        }

                        if (btnVolverForm && vistaForm && vistaCatalogo) {
                            btnVolverForm.addEventListener('click', () => {
                                if (catAbortController) catAbortController.abort();
                                vistaCatalogo.style.display = 'none';
                                vistaForm.style.display = 'flex';
                                if (accionesSwal) accionesSwal.style.display = '';
                            });
                        }

                        if (catLista) {
                            catLista.addEventListener('click', (ev) => {
                                const btnEl = ev.target.closest ? ev.target.closest('.js-elegir-cat-para-grupo') : null;
                                if (!btnEl) return;
                                const cod = btnEl.dataset.codigo || '';
                                const catObj = catItemsPagina.find((x) => x.codigo === cod);
                                if (catObj) {
                                    agregarCategoriaDesdeCatalogo(catObj);
                                    renderizarCatalogoGrupo(catItemsPagina);
                                }
                            });
                        }

                        if (catBtnSoloStock) {
                            catBtnSoloStock.addEventListener('click', () => {
                                catSoloStock = !catSoloStock;
                                catBtnSoloStock.classList.toggle('activo', catSoloStock);
                                catBtnSoloStock.setAttribute('aria-pressed', catSoloStock ? 'true' : 'false');
                                catBtnSoloStock.textContent = catSoloStock ? '✓ Solo con stock' : 'Solo con stock';
                                catPagina = 1;
                                cargarCatalogoGrupo(true);
                            });
                        }

                        if (catSelectOrden) {
                            catSelectOrden.addEventListener('change', () => {
                                catOrden = catSelectOrden.value;
                                catPagina = 1;
                                cargarCatalogoGrupo(true);
                            });
                        }

                        if (catBuscador) {
                            catBuscador.addEventListener('input', () => {
                                clearTimeout(catTimerBusqueda);
                                catTimerBusqueda = setTimeout(() => {
                                    const nuevoQ = catBuscador.value.trim();
                                    if (nuevoQ === catUltimaBusqueda) return;
                                    catPagina = 1;
                                    cargarCatalogoGrupo(true);
                                }, 300);
                            });
                            catBuscador.addEventListener('search', () => {
                                clearTimeout(catTimerBusqueda);
                                const nuevoQ = catBuscador.value.trim();
                                if (nuevoQ !== catUltimaBusqueda) {
                                    catPagina = 1;
                                    cargarCatalogoGrupo(true);
                                }
                            });
                        }

                        if (catPag) {
                            catPag.addEventListener('click', (ev) => {
                                const b = ev.target.closest ? ev.target.closest('.js-paginacion-btn[data-pagina]') : null;
                                if (!b || b.disabled) return;
                                catPagina = Number(b.dataset.pagina) || 1;
                                cargarCatalogoGrupo(true);
                            });
                            catPag.addEventListener('change', (ev) => {
                                if (ev.target && ev.target.classList.contains('js-paginacion-tamano')) {
                                    catPorPagina = Number(ev.target.value) || 10;
                                    catPagina = 1;
                                    cargarCatalogoGrupo(true);
                                }
                            });
                        }

                        if (inpNom) inpNom.focus();
                    },
                    preConfirm: () => {
                        const nombre = (document.getElementById('swal-grp-nombre')?.value || '').trim();
                        const minimo = (document.getElementById('swal-grp-minimo')?.value || '').trim();
                        const disponible = document.getElementById('swal-grp-disponible')?.value || '1';
                        const seleccionadas = Array.from(document.querySelectorAll('#swal-grp-lista-cats .js-chk-cat-grupo:checked'))
                            .map((el) => el.value);

                        if (!nombre) {
                            Swal.showValidationMessage('Ingresa el nombre del grupo.');
                            return false;
                        }
                        if (nombre.length > 50) {
                            Swal.showValidationMessage('El nombre admite máximo 50 caracteres.');
                            return false;
                        }
                        if (minimo === '' || !/^\d{1,9}(?:\.\d{1,5})?$/.test(minimo)) {
                            Swal.showValidationMessage('Ingresa un stock mínimo válido (positivo o cero, máximo 5 decimales).');
                            return false;
                        }

                        return { nombre, minimo, disponible, categorias: seleccionadas };
                    }
                }).then((res) => {
                    if (!res.isConfirmed || !res.value) return;

                    Swal.fire({
                        title: esEdicion ? 'Guardando grupo...' : 'Creando grupo...',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: () => Swal.showLoading()
                    });

                    const fd = new FormData();
                    fd.append('accion', esEdicion ? 'editar_grupo' : 'crear_grupo');
                    fd.append('csrf_token', csrfTokenIndex);
                    fd.append('almacen', almCodigoActivo);
                    if (esEdicion) fd.append('id_grupo', String(idGrupoEditar));
                    fd.append('nombre', res.value.nombre);
                    fd.append('stock_minimo', res.value.minimo);
                    fd.append('disponible', res.value.disponible);
                    res.value.categorias.forEach((cod) => fd.append('categorias[]', cod));

                    fetch('gestionar_grupos.php', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: fd
                    })
                    .then((r) => r.json().then((d) => ({ ok: r.ok, data: d })))
                    .then(({ ok, data }) => {
                        if (ok && data && data.exito) {
                            Swal.fire({
                                icon: 'success',
                                title: esEdicion ? '¡Grupo actualizado!' : '¡Grupo creado!',
                                text: data.mensaje || 'Operación completada.',
                                timer: 2400,
                                timerProgressBar: true,
                                showConfirmButton: false
                            }).then(() => window.location.reload());
                        } else {
                            throw new Error((data && data.error) || 'No se pudo guardar el grupo.');
                        }
                    })
                    .catch((err) => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: (err && err.message) || 'No se pudo completar la operación.',
                            confirmButtonColor: '#dc2626'
                        });
                    });
                });
            })
            .catch((err) => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: (err && err.message) || 'No se pudo abrir el formulario de grupo.',
                    confirmButtonColor: '#dc2626'
                });
            });
        }

        function abrirModalDesgloseGrupo(idGrupo, grupoNombre, almacenParam) {
            if (typeof Swal === 'undefined') return;

            Swal.fire({
                title: `Grupo: ${escapeHtml(grupoNombre || ('#' + idGrupo))}`,
                html: '<div style="padding:24px;text-align:center;color:var(--color-texto-muted);">Cargando categorías y artículos del grupo...</div>',
                width: 'min(1160px, 96vw)',
                customClass: { popup: 'swal-catalogo-ancho' },
                showConfirmButton: false,
                showCloseButton: true,
                didOpen: () => {
                    const url = `consultar_articulo.php?desglose=1&grupo=${encodeURIComponent(idGrupo)}&alm=${encodeURIComponent(almacenParam || almCodigoActivo || '')}`;
                    fetch(url, { headers: { 'Accept': 'application/json' } })
                        .then((r) => r.json())
                        .then((data) => {
                            if (!data || !data.exito) {
                                throw new Error((data && data.error) || 'No se pudo cargar el desglose del grupo.');
                            }

                            const almacenes = Array.isArray(data.almacenes) ? data.almacenes : [];
                            const almNombres = data.almacenes_nombres || {};
                            const categorias = Array.isArray(data.categorias) ? data.categorias : [];

                            let html = `
                                <div class="desglose-grupo-resumen">
                                    <span><strong>${categorias.length}</strong> ${categorias.length === 1 ? 'categoría' : 'categorías'}</span>
                                    <span>·</span>
                                    <span><strong>${Number(data.total_articulos) || 0}</strong> ${Number(data.total_articulos) === 1 ? 'artículo' : 'artículos'}</span>
                                    <span>·</span>
                                    <span>Stock consolidado: <strong>${escapeHtml(data.stock_total_formateado || '0.000')}</strong></span>
                                </div>
                                <div class="desglose-grupo-scroll">
                            `;

                            if (categorias.length === 0) {
                                html += '<div class="catalogo-vacio">Este grupo aún no tiene categorías asignadas.</div>';
                            } else {
                                const thAlms = almacenes.map((codAlm) => {
                                    const nomAlm = almNombres[codAlm] || '';
                                    return `<th class="col-numerica">${escapeHtml(nomAlm ? `${nomAlm} (${codAlm})` : codAlm)}</th>`;
                                }).join('');

                                categorias.forEach((cat) => {
                                    const arts = Array.isArray(cat.articulos) ? cat.articulos : [];
                                    let rowsHtml = '';
                                    if (arts.length === 0) {
                                        rowsHtml = `<tr><td colspan="${3 + almacenes.length}" class="tabla-vacia">Sin artículos con movimientos registrados.</td></tr>`;
                                    } else {
                                        rowsHtml = arts.map((a) => {
                                            const tdsAlm = almacenes.map((codAlm) => {
                                                const stObj = (a.stock_por_almacen && a.stock_por_almacen[codAlm]) || { formateado: '0.000' };
                                                return `<td class="col-numerica">${escapeHtml(stObj.formateado || '0.000')}</td>`;
                                            }).join('');
                                            return `
                                                <tr>
                                                    <td style="font-family:Consolas,monospace;font-weight:600;">${escapeHtml(a.codigo)}</td>
                                                    <td style="white-space:normal;text-align:left;">${escapeHtml(a.nombre)}</td>
                                                    ${tdsAlm}
                                                    <td class="col-numerica"><strong>${escapeHtml(a.stock_formateado || '0.000')}</strong></td>
                                                </tr>
                                            `;
                                        }).join('');
                                    }

                                    html += `
                                        <div class="desglose-grupo-bloque">
                                            <div class="desglose-grupo-cat-titulo">
                                                <span><strong>${escapeHtml(cat.lin_codigo)}</strong> — ${escapeHtml(cat.lin_nombre)}</span>
                                                <span class="desglose-grupo-cat-total">Stock categoría: <strong>${escapeHtml(cat.stock_total_formateado || '0.000')}</strong> (${cat.total_articulos} art.)</span>
                                            </div>
                                            <div class="desglose-grupo-tabla-wrap">
                                                <table class="catalogo-tabla">
                                                    <thead>
                                                        <tr>
                                                            <th>Código</th>
                                                            <th>Artículo</th>
                                                            ${thAlms}
                                                            <th class="col-numerica">Stock Total</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>${rowsHtml}</tbody>
                                                </table>
                                            </div>
                                        </div>
                                    `;
                                });
                            }

                            html += '</div>';
                            const cont = Swal.getHtmlContainer();
                            if (cont) cont.innerHTML = html;
                        })
                        .catch((err) => {
                            const cont = Swal.getHtmlContainer();
                            if (cont) {
                                cont.innerHTML = `<div class="catalogo-error">${escapeHtml((err && err.message) || 'Error al cargar el desglose.')}</div>`;
                            }
                        });
                }
            });
        }

        const btnCrearGrupoHeader = document.getElementById('btn-crear-grupo');
        if (btnCrearGrupoHeader) {
            btnCrearGrupoHeader.addEventListener('click', () => abrirModalGrupo(null, ''));
        }

        document.addEventListener('click', function(e) {
            const btnEditGrp = e.target.closest ? e.target.closest('.js-editar-grupo') : null;
            if (btnEditGrp) {
                const idG = Number(btnEditGrp.dataset.idGrupo || 0);
                if (idG > 0) abrirModalGrupo(idG, '');
                return;
            }

            const btnDesgGrp = e.target.closest ? e.target.closest('.js-ver-desglose-grupo') : null;
            if (btnDesgGrp) {
                const idG = btnDesgGrp.dataset.grupo || '';
                const nomG = btnDesgGrp.dataset.nombre || '';
                const almB = btnDesgGrp.dataset.almacen || almCodigoActivo || '';
                if (idG) abrirModalDesgloseGrupo(idG, nomG, almB);
                return;
            }

            const btnToggle = e.target.closest ? e.target.closest('.js-toggle-grupo-menu') : null;
            if (btnToggle) {
                e.stopPropagation();
                const wrap = btnToggle.closest('.grupo-dropdown-wrap');
                if (!wrap) return;
                const estabaAbierto = wrap.classList.contains('abierto');
                cerrarMenusGrupo();
                if (!estabaAbierto) {
                    wrap.classList.add('abierto');
                    btnToggle.setAttribute('aria-expanded', 'true');
                }
                return;
            }

            const btnCrearDesdeFila = e.target.closest ? e.target.closest('.js-crear-grupo-modal') : null;
            if (btnCrearDesdeFila) {
                e.stopPropagation();
                cerrarMenusGrupo();
                abrirModalGrupo(null, btnCrearDesdeFila.dataset.lin || '');
                return;
            }

            const btnAsignar = e.target.closest ? e.target.closest('.js-asignar-grupo') : null;
            if (btnAsignar) {
                e.stopPropagation();
                cerrarMenusGrupo();

                const linCodigo = btnAsignar.dataset.lin || '';
                const linNombre = btnAsignar.dataset.linNombre || '';
                const idGrupoNuevo = btnAsignar.dataset.idGrupo || '';
                const grupoNombreNuevo = btnAsignar.dataset.grupoNombre || '';
                if (!linCodigo || !idGrupoNuevo) return;

                const textoCat = linNombre
                    ? `<strong>${escapeHtml(linCodigo)}</strong> - ${escapeHtml(linNombre)}`
                    : `<strong>${escapeHtml(linCodigo)}</strong>`;

                Swal.fire({
                    title: '¿Asignar categoría al grupo?',
                    html: `¿Estás seguro de mover la categoría ${textoCat} al grupo <strong>${escapeHtml(grupoNombreNuevo)}</strong>?<br><small style="color:#64748b;">Su stock pasará a sumarse dentro de ese grupo y se evaluará con el stock mínimo del grupo.</small>`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#2563eb',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Sí, asignar',
                    cancelButtonText: 'Cancelar',
                    reverseButtons: true,
                    focusCancel: true
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    Swal.fire({
                        title: 'Asignando al grupo...',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: () => Swal.showLoading()
                    });

                    const fd = new FormData();
                    fd.append('accion', 'asignar_grupo');
                    fd.append('csrf_token', csrfTokenIndex);
                    fd.append('almacen', almCodigoActivo);
                    fd.append('lin_codigo', linCodigo);
                    fd.append('id_grupo', idGrupoNuevo);

                    fetch('gestionar_grupos.php', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: fd
                    })
                    .then((r) => r.json().then((d) => ({ ok: r.ok, data: d })))
                    .then(({ ok, data }) => {
                        if (ok && data && data.exito) {
                            Swal.fire({
                                icon: 'success',
                                title: '¡Categoría asignada!',
                                text: data.mensaje || 'Cambio guardado.',
                                timer: 2400,
                                timerProgressBar: true,
                                showConfirmButton: false
                            }).then(() => window.location.reload());
                        } else {
                            throw new Error((data && data.error) || 'No se pudo asignar la categoría.');
                        }
                    })
                    .catch((err) => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: (err && err.message) || 'No se pudo completar la operación.',
                            confirmButtonColor: '#dc2626'
                        });
                    });
                });
                return;
            }

            if (!e.target.closest || !e.target.closest('.grupo-dropdown-wrap')) {
                cerrarMenusGrupo();
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') cerrarMenusGrupo();
        });
    }

    if (btnPantallaCompleta && panelTabla && tablaContenedor) {
        btnPantallaCompleta.addEventListener('click', function() {
            const estaActiva = panelTabla.classList.contains('tabla-pantalla-completa');
            establecerPantallaCompletaTabla(!estaActiva);
        });

        // Al salir hacia otras vistas (Editar, Crear, Cambiar almacén, Logout), restaurar vista normal
        document.addEventListener('click', function(e) {
            const enlace = e.target.closest ? e.target.closest('a[href]') : null;
            if (!enlace) return;
            const href = enlace.getAttribute('href') || '';
            if (href && !href.startsWith('index.php') && !href.startsWith('?') && !href.startsWith('#')) {
                try {
                    sessionStorage.removeItem(STORAGE_FULLSCREEN_KEY);
                } catch (_) {}
            }
        });

        try {
            if (sessionStorage.getItem(STORAGE_FULLSCREEN_KEY) === '1') {
                establecerPantallaCompletaTabla(true);
            }
        } catch (_) {}
    }
}

window.iniciarIndex = iniciarIndex;
</script>
</body>
</html>
