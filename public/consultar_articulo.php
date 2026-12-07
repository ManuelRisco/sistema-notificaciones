<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\StockRepository;

require_once __DIR__ . '/seguridad.php';

$raizProyecto = dirname(__DIR__);
header('Content-Type: application/json; charset=utf-8');

$emp = getEmpresaDefecto();
$almParam = trim((string) ($_GET['alm'] ?? ''));
$alm = requerirAlmacenAutorizado($almParam !== '' ? $almParam : null);
$esPorCategoria = function_exists('esMonitoreoPorCategoria') && esMonitoreoPorCategoria($alm);

// Desglose de artículos que componen una categoría (almacenes en modo 'categoria')
if (isset($_GET['desglose'])) {
    if (!$esPorCategoria) {
        http_response_code(400);
        echo json_encode([
            'exito' => false,
            'error' => 'El desglose por categoría no aplica para este almacén.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Desglose de un GRUPO completo (separado por cada categoría del grupo)
    $idGrupoParam = trim((string) ($_GET['grupo'] ?? ''));
    if ($idGrupoParam !== '' && ctype_digit($idGrupoParam) && (int) $idGrupoParam > 0) {
        $idGrupo = (int) $idGrupoParam;
        $conexion = null;
        try {
            $conexion = getSqlServerConn();
            $repositorio = new StockRepository($conexion);

            $grupoObj = $repositorio->obtenerGrupoCompleto($emp, $alm, $idGrupo);
            if ($grupoObj === null) {
                http_response_code(404);
                echo json_encode([
                    'exito' => false,
                    'error' => 'El grupo solicitado no existe.',
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $almacenesConsulta = getAlmacenesConsulta($alm);
            $controlActivo = $repositorio->tieneTablaCategoriaArticulo();
            $catsGrupo = $grupoObj['categorias'] ?? [];
            $codigosCats = array_values(array_filter(array_map(
                static fn(array $c): string => trim((string) ($c['lin_codigo'] ?? '')),
                $catsGrupo
            )));

            $mapaDesglose = !empty($codigosCats)
                ? $repositorio->listarArticulosPorCategorias($emp, $alm, $codigosCats)
                : [];

            $categoriasResp = [];
            $stockTotalGrupo = 0.0;
            $costoSumaGrupo = 0.0;
            $costoCntGrupo = 0;
            $totalArticulosGrupo = 0;
            $totalListadosGrupo = 0;
            $pendientesGrupo = 0;
            $excluidosGrupo = 0;
            $unidadesGrupo = [];

            foreach ($catsGrupo as $cg) {
                $cCod = trim((string) ($cg['lin_codigo'] ?? ''));
                $cNom = trim((string) ($cg['lin_nombre'] ?? ''));
                $artsRaw = $mapaDesglose[$cCod] ?? [];
                $stockCat = 0.0;
                $costoSumaCat = 0.0;
                $costoCntCat = 0;
                $unidadesCat = [];
                $unidadesCatTodos = [];
                $activosCat = 0;
                $pendientesCat = 0;
                $excluidosCat = 0;
                $artsFmt = [];

                foreach ($artsRaw as $art) {
                    $umeArt = trim((string) ($art['unidad_medida'] ?? ''));
                    $estadoArt = strtoupper(trim((string) ($art['estado_articulo'] ?? '')));
                    $incluirEnSuma = !$controlActivo || $estadoArt === 'ACTIVO';

                    if ($estadoArt === 'PENDIENTE') {
                        $pendientesCat++;
                        $pendientesGrupo++;
                    } elseif ($estadoArt === 'EXCLUIDO') {
                        $excluidosCat++;
                        $excluidosGrupo++;
                    } elseif ($estadoArt === 'ACTIVO') {
                        $activosCat++;
                    }

                    if ($umeArt !== '') {
                        $unidadesCatTodos[$umeArt] = true;
                        if ($incluirEnSuma) {
                            $unidadesCat[$umeArt] = true;
                            $unidadesGrupo[$umeArt] = true;
                        }
                    }

                    $stockPorAlmFmt = [];
                    foreach ($almacenesConsulta as $codAlm) {
                        $valorAlm = (float) ($art['stock_por_almacen'][$codAlm] ?? 0.0);
                        $costoAlmRaw = $art['costo_dolar_por_almacen'][$codAlm] ?? null;
                        $costoAlmVal = ($costoAlmRaw !== null) ? (float) $costoAlmRaw : null;
                        $stockPorAlmFmt[$codAlm] = [
                            'valor' => $valorAlm,
                            'formateado' => formatearStockCantidad($valorAlm, $umeArt),
                            'costo_dolar' => $costoAlmVal,
                            'costo_dolar_formateado' => formatearCostoDolar($costoAlmVal, '-'),
                            'costo_dolar_suma' => (float) ($art['costo_dolar_suma_por_almacen'][$codAlm] ?? 0.0),
                            'costo_dolar_cnt' => (int) ($art['costo_dolar_cnt_por_almacen'][$codAlm] ?? 0),
                        ];
                    }
                    $stockArt = (float) ($art['stock_actual'] ?? 0.0);
                    $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                        ? (float) $art['costo_dolar']
                        : null;
                    $sumaCostoArt = (float) ($art['costo_dolar_suma'] ?? 0.0);
                    $cntCostoArt = (int) ($art['costo_dolar_cnt'] ?? 0);
                    if ($incluirEnSuma) {
                        $stockCat += $stockArt;
                        $costoSumaCat += $sumaCostoArt;
                        $costoCntCat += $cntCostoArt;
                        $costoSumaGrupo += $sumaCostoArt;
                        $costoCntGrupo += $cntCostoArt;
                        $totalArticulosGrupo++;
                    }

                    $artsFmt[] = [
                        'codigo' => (string) $art['art_codigo'],
                        'nombre' => (string) $art['art_nombre'],
                        'unidad_medida' => $umeArt,
                        'estado_articulo' => $estadoArt,
                        'fecha_deteccion' => $art['fecha_deteccion'] ?? null,
                        'fecha_revision' => $art['fecha_revision'] ?? null,
                        'stock_por_almacen' => $stockPorAlmFmt,
                        'stock_actual' => $stockArt,
                        'stock_formateado' => formatearStockCantidad($stockArt, $umeArt),
                        'costo_dolar' => $costoArt,
                        'costo_dolar_formateado' => formatearCostoDolar($costoArt, '-'),
                        'costo_dolar_suma' => $sumaCostoArt,
                        'costo_dolar_cnt' => $cntCostoArt,
                    ];
                }

                $baseUmeCat = !empty($unidadesCat) ? $unidadesCat : $unidadesCatTodos;
                $umeCat = match (count($baseUmeCat)) {
                    0 => '',
                    1 => (string) array_key_first($baseUmeCat),
                    default => 'MIX',
                };
                $stockTotalGrupo += $stockCat;
                $totalListadosGrupo += count($artsFmt);
                $totalActivosOCat = $controlActivo ? $activosCat : count($artsFmt);
                $costoCat = $costoCntCat > 0 ? ($costoSumaCat / $costoCntCat) : null;

                $categoriasResp[] = [
                    'lin_codigo' => $cCod,
                    'lin_nombre' => $cNom,
                    'unidad_medida' => $umeCat,
                    'stock_total' => $stockCat,
                    'stock_total_formateado' => formatearStockCantidad($stockCat, $umeCat),
                    'costo_dolar' => $costoCat,
                    'costo_dolar_formateado' => formatearCostoDolar($costoCat, '-'),
                    'total_articulos' => $totalActivosOCat,
                    'total_listados' => count($artsFmt),
                    'activos_count' => $activosCat,
                    'pendientes_count' => $pendientesCat,
                    'excluidos_count' => $excluidosCat,
                    'articulos' => $artsFmt,
                ];
            }

            $umeGrupo = match (count($unidadesGrupo)) {
                0 => '',
                1 => (string) array_key_first($unidadesGrupo),
                default => 'MIX',
            };
            $costoGrupo = $costoCntGrupo > 0 ? ($costoSumaGrupo / $costoCntGrupo) : null;

            echo json_encode([
                'exito' => true,
                'es_grupo' => true,
                'id_grupo' => $idGrupo,
                'grupo_nombre' => $grupoObj['nombre'],
                'almacenes' => $almacenesConsulta,
                'almacenes_nombres' => getNombresAlmacenesConsulta($alm),
                'control_articulos_activo' => $controlActivo,
                'unidad_medida' => $umeGrupo,
                'stock_total' => $stockTotalGrupo,
                'stock_total_formateado' => formatearStockCantidad($stockTotalGrupo, $umeGrupo),
                'costo_dolar' => $costoGrupo,
                'costo_dolar_formateado' => formatearCostoDolar($costoGrupo, '-'),
                'total_articulos' => $totalArticulosGrupo,
                'total_articulos_listados' => $totalListadosGrupo,
                'pendientes_count' => $pendientesGrupo,
                'excluidos_count' => $excluidosGrupo,
                'categorias' => $categoriasResp,
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode([
                'exito' => false,
                'error' => 'Error al consultar el desglose del grupo: ' . $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE);
        } finally {
            if ($conexion !== null && $conexion !== false) {
                sqlsrv_close($conexion);
            }
        }
        exit;
    }

    $codigoCat = trim((string) ($_GET['codigo'] ?? ''));
    if ($codigoCat === '' || strlen($codigoCat) > 3) {
        http_response_code(400);
        echo json_encode([
            'exito' => false,
            'error' => 'Código de categoría no válido.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $conexion = null;
    try {
        $conexion = getSqlServerConn();
        $repositorio = new StockRepository($conexion);

        $linNombre = $repositorio->obtenerNombreCategoria($codigoCat);
        $articulos = $repositorio->listarArticulosPorCategoria($emp, $alm, $codigoCat);

        if ($linNombre === '' && empty($articulos)) {
            http_response_code(404);
            echo json_encode([
                'exito' => false,
                'error' => 'La categoría solicitada no existe en el catálogo maestro (mae_linea).',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $almacenesConsulta = getAlmacenesConsulta($alm);
        $estaConfigurada = $repositorio->obtenerDisponibleConfiguracion($emp, $alm, $codigoCat) !== null;
        $controlActivo = $estaConfigurada && $repositorio->tieneTablaCategoriaArticulo();

        $stockTotal = 0.0;
        $costoSumaCat = 0.0;
        $costoCntCat = 0;
        $unidadesDistintas = [];
        $unidadesTodos = [];
        $activosCount = 0;
        $pendientesCount = 0;
        $excluidosCount = 0;

        foreach ($articulos as $art) {
            $estadoArt = strtoupper(trim((string) ($art['estado_articulo'] ?? '')));
            $incluirEnSuma = !$controlActivo || $estadoArt === 'ACTIVO';

            if ($estadoArt === 'PENDIENTE') {
                $pendientesCount++;
            } elseif ($estadoArt === 'EXCLUIDO') {
                $excluidosCount++;
            } elseif ($estadoArt === 'ACTIVO') {
                $activosCount++;
            }

            $u = trim((string) ($art['unidad_medida'] ?? ''));
            if ($u !== '') {
                $unidadesTodos[$u] = true;
                if ($incluirEnSuma) {
                    $unidadesDistintas[$u] = true;
                }
            }

            if ($incluirEnSuma) {
                $stockTotal += (float) ($art['stock_actual'] ?? 0.0);
                $costoSumaCat += (float) ($art['costo_dolar_suma'] ?? 0.0);
                $costoCntCat += (int) ($art['costo_dolar_cnt'] ?? 0);
            }
        }
        $costoCat = $costoCntCat > 0 ? ($costoSumaCat / $costoCntCat) : null;
        $baseUnidades = !empty($unidadesDistintas) ? $unidadesDistintas : $unidadesTodos;
        $unidadCat = match (count($baseUnidades)) {
            0 => '',
            1 => (string) array_key_first($baseUnidades),
            default => 'MIX',
        };

        $articulosFormateados = [];
        foreach ($articulos as $art) {
            $umeArt = trim((string) ($art['unidad_medida'] ?? ''));
            $stockPorAlmFmt = [];
            foreach ($almacenesConsulta as $codAlm) {
                $valorAlm = (float) ($art['stock_por_almacen'][$codAlm] ?? 0.0);
                $costoAlmRaw = $art['costo_dolar_por_almacen'][$codAlm] ?? null;
                $costoAlmVal = ($costoAlmRaw !== null) ? (float) $costoAlmRaw : null;
                $stockPorAlmFmt[$codAlm] = [
                    'valor' => $valorAlm,
                    'formateado' => formatearStockCantidad($valorAlm, $umeArt),
                    'costo_dolar' => $costoAlmVal,
                    'costo_dolar_formateado' => formatearCostoDolar($costoAlmVal, '-'),
                    'costo_dolar_suma' => (float) ($art['costo_dolar_suma_por_almacen'][$codAlm] ?? 0.0),
                    'costo_dolar_cnt' => (int) ($art['costo_dolar_cnt_por_almacen'][$codAlm] ?? 0),
                ];
            }

            $stockArt = (float) ($art['stock_actual'] ?? 0.0);
            $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                ? (float) $art['costo_dolar']
                : null;
            $articulosFormateados[] = [
                'codigo' => (string) $art['art_codigo'],
                'nombre' => (string) $art['art_nombre'],
                'unidad_medida' => $umeArt,
                'fam_nombre' => (string) ($art['fam_nombre'] ?? ''),
                'tfa_nombre' => (string) ($art['tfa_nombre'] ?? ''),
                'estado_articulo' => strtoupper(trim((string) ($art['estado_articulo'] ?? ''))),
                'fecha_deteccion' => $art['fecha_deteccion'] ?? null,
                'fecha_revision' => $art['fecha_revision'] ?? null,
                'stock_por_almacen' => $stockPorAlmFmt,
                'stock_actual' => $stockArt,
                'stock_formateado' => formatearStockCantidad($stockArt, $umeArt),
                'costo_dolar' => $costoArt,
                'costo_dolar_formateado' => formatearCostoDolar($costoArt, '-'),
                'costo_dolar_suma' => (float) ($art['costo_dolar_suma'] ?? 0.0),
                'costo_dolar_cnt' => (int) ($art['costo_dolar_cnt'] ?? 0),
            ];
        }

        echo json_encode([
            'exito' => true,
            'lin_codigo' => $codigoCat,
            'lin_nombre' => $linNombre,
            'almacenes' => $almacenesConsulta,
            'almacenes_nombres' => getNombresAlmacenesConsulta($alm),
            'tabla_articulos_disponible' => $repositorio->tieneTablaCategoriaArticulo(),
            'control_articulos_activo' => $controlActivo,
            'unidad_medida' => $unidadCat,
            'stock_total' => $stockTotal,
            'stock_total_formateado' => formatearStockCantidad($stockTotal, $unidadCat),
            'costo_dolar' => $costoCat,
            'costo_dolar_formateado' => formatearCostoDolar($costoCat, '-'),
            'total_articulos' => $controlActivo ? $activosCount : count($articulosFormateados),
            'total_articulos_listados' => count($articulosFormateados),
            'pendientes_count' => $pendientesCount,
            'excluidos_count' => $excluidosCount,
            'articulos' => $articulosFormateados,
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'exito' => false,
            'error' => 'Error al consultar el desglose de artículos: ' . $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE);
    } finally {
        if ($conexion !== null && $conexion !== false) {
            sqlsrv_close($conexion);
        }
    }
    exit;
}

// Si se solicita el catálogo de artículos o categorías para la ventana modal
if (isset($_GET['catalogo']) || isset($_GET['listar'])) {
    $conexion = null;
    $artActual = trim((string) ($_GET['art_actual'] ?? ''));
    $busqueda = substr(trim((string) ($_GET['q'] ?? '')), 0, 50);
    $soloStock = ((string) ($_GET['solo_stock'] ?? '') === '1');
    $orden = in_array((string) ($_GET['orden'] ?? ''), ['defecto', 'desc', 'asc'], true)
        ? (string) $_GET['orden']
        : 'defecto';
    $pagina = max(1, (int) ($_GET['pagina'] ?? 1));
    $porPaginaRaw = (int) ($_GET['por_pagina'] ?? 10);
    $porPagina = in_array($porPaginaRaw, [10, 15, 25, 50], true) ? $porPaginaRaw : 10;

    try {
        $conexion = getSqlServerConn();
        $repositorio = new StockRepository($conexion);

        try {
            $resultado = $repositorio->listarCatalogoPaginado(
                $emp,
                $alm,
                [
                    'busqueda' => $busqueda,
                    'solo_stock' => $soloStock,
                    'art_actual' => $artActual,
                ],
                $orden,
                $pagina,
                $porPagina
            );
        } catch (Throwable $e) {
            throw new RuntimeException(
                $esPorCategoria
                    ? 'Error al consultar el catálogo de categorías.'
                    : 'Error al consultar el catálogo de artículos.'
            );
        }

        $articulos = [];
        foreach ($resultado['items'] as $fila) {
            $codigo = (string) $fila['art_codigo'];
            $disponible = $fila['disponible'] !== null ? (int) $fila['disponible'] : null;
            $esArticuloActual = ($artActual !== '' && $codigo === $artActual);

            $stock = $fila['stock_actual'] !== null ? (float) $fila['stock_actual'] : null;
            $ume = trim((string) ($fila['unidad_medida'] ?? ''));

            $articulos[] = [
                'codigo' => $codigo,
                'nombre' => (string) $fila['art_nombre'],
                'unidad_medida' => $ume,
                'categoria' => trim((string) ($fila['categoria'] ?? '')),
                'fam_nombre' => trim((string) ($fila['fam_nombre'] ?? '')),
                'tfa_nombre' => trim((string) ($fila['tfa_nombre'] ?? '')),
                'cant_articulos' => (int) ($fila['cant_articulos'] ?? 0),
                'stock_actual' => $stock,
                'stock_formateado' => formatearStockCantidad($stock, $ume),
                'disponible' => $disponible,
                'en_uso' => $esArticuloActual
            ];
        }

        echo json_encode([
            'exito' => true,
            'modo_monitoreo' => $esPorCategoria ? 'categoria' : 'articulo',
            'total' => $resultado['total'],
            'pagina' => $resultado['pagina'],
            'por_pagina' => $resultado['por_pagina'],
            'total_paginas' => $resultado['total_paginas'],
            'solo_stock' => $soloStock,
            'articulos' => $articulos
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'exito' => false,
            'error' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    } finally {
        if ($conexion !== null && $conexion !== false) {
            sqlsrv_close($conexion);
        }
    }
    exit;
}

$codigo = trim((string) ($_GET['codigo'] ?? $_POST['codigo'] ?? ''));
$maxLongitudCodigo = $esPorCategoria ? 3 : 30;

if ($codigo === '' || strlen($codigo) > $maxLongitudCodigo) {
    echo json_encode([
        'encontrado' => false,
        'modo_monitoreo' => $esPorCategoria ? 'categoria' : 'articulo',
        'art_codigo' => $codigo,
        'art_nombre' => null,
        'unidad_medida' => null,
        'categoria' => null,
        'fam_nombre' => null,
        'tfa_nombre' => null,
        'cant_articulos' => 0,
        'stock_actual' => null,
        'stock_actual_formateado' => null,
        'registrado' => false,
        'disponible' => null
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$conexion = null;

try {
    $conexion = getSqlServerConn();
    $repositorio = new StockRepository($conexion);

    // 1. Consultar maestro (mae_linea o mae_articulo) y calcular su stock físico consolidado
    $filaMae = $esPorCategoria
        ? $repositorio->obtenerCategoriaConStock($emp, $alm, $codigo)
        : $repositorio->obtenerArticuloConStock($emp, $alm, $codigo);

    $artNombre = null;
    $unidadMedida = null;
    $categoria = null;
    $famNombre = null;
    $tfaNombre = null;
    $cantArticulos = 0;
    $stockActual = null;
    $stockFormateado = null;
    $encontrado = false;

    if ($filaMae !== null) {
        $artNombre = trim((string) $filaMae['art_nombre']);
        $unidadMedida = trim((string) ($filaMae['unidad_medida'] ?? ''));
        $categoria = trim((string) ($filaMae['categoria'] ?? ''));
        $famNombre = trim((string) ($filaMae['fam_nombre'] ?? ''));
        $tfaNombre = trim((string) ($filaMae['tfa_nombre'] ?? ''));
        $cantArticulos = (int) ($filaMae['cant_articulos'] ?? 0);
        $stockActual = $filaMae['stock_actual'] !== null ? (float) $filaMae['stock_actual'] : null;
        $stockFormateado = formatearStockCantidad($stockActual, $unidadMedida);
        $encontrado = true;
    }

    // 2. Consultar si ya tiene configuración registrada en la tabla correspondiente
    $registrado = false;
    $disponible = null;

    try {
        $disponibleCfg = $repositorio->obtenerDisponibleConfiguracion($emp, $alm, $codigo);
        if ($disponibleCfg !== null) {
            $registrado = true;
            $disponible = $disponibleCfg;
        }
    } catch (Throwable $e) {
        // Si la verificación falla, se responde como no registrado.
    }

    echo json_encode([
        'encontrado' => $encontrado,
        'modo_monitoreo' => $esPorCategoria ? 'categoria' : 'articulo',
        'art_codigo' => $codigo,
        'art_nombre' => $artNombre,
        'unidad_medida' => $unidadMedida,
        'categoria' => $categoria,
        'fam_nombre' => $famNombre,
        'tfa_nombre' => $tfaNombre,
        'cant_articulos' => $cantArticulos,
        'stock_actual' => $stockActual,
        'stock_actual_formateado' => $stockFormateado,
        'registrado' => $registrado,
        'disponible' => $disponible
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error' => ($esPorCategoria ? 'Error al consultar categoría: ' : 'Error al consultar artículo: ') . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if ($conexion !== null && $conexion !== false) {
        sqlsrv_close($conexion);
    }
}
