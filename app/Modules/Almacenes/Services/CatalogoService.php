<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Services;

use App\Modules\Almacenes\Repositories\StockRepository;
use Symfony\Component\HttpKernel\Exception\HttpException;
use RuntimeException;
use Throwable;

/**
 * Servicio de negocio para catálogo maestro (artículos/categorías) y desgloses por categoría o grupo.
 */
class CatalogoService
{
    public function __construct(private StockRepository $repositorio)
    {
    }

    public function listarCatalogoPaginado(string $empCodigo, string $almActivo, array $query): array
    {
        $esPorCategoria = esMonitoreoPorCategoria($almActivo);
        $artActual = trim((string) ($query['art_actual'] ?? ''));
        $busqueda = substr(trim((string) ($query['q'] ?? '')), 0, 50);
        $soloStock = ((string) ($query['solo_stock'] ?? '') === '1');
        $orden = in_array((string) ($query['orden'] ?? ''), ['defecto', 'desc', 'asc'], true)
            ? (string) $query['orden']
            : 'defecto';
        $pagina = max(1, (int) ($query['pagina'] ?? 1));
        $porPaginaRaw = (int) ($query['por_pagina'] ?? 10);
        $porPagina = in_array($porPaginaRaw, [10, 15, 25, 50], true) ? $porPaginaRaw : 10;

        try {
            $resultado = $this->repositorio->listarCatalogoPaginado(
                $empCodigo,
                $almActivo,
                [
                    'busqueda' => $busqueda,
                    'solo_stock' => $soloStock,
                    'art_actual' => $artActual,
                ],
                $orden,
                $pagina,
                $porPagina
            );
        } catch (Throwable) {
            throw new HttpException(
                500,
                $esPorCategoria
                    ? 'Error al consultar el catálogo de categorías.'
                    : 'Error al consultar el catálogo de artículos.'
            );
        }

        $articulos = [];
        foreach ($resultado['items'] as $fila) {
            $codigo = (string) $fila['art_codigo'];
            $disponible = $fila['disponible'] !== null ? (int) $fila['disponible'] : null;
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
                'cant_articulos_con_stock' => (int) ($fila['cant_articulos_con_stock'] ?? $fila['cant_articulos'] ?? 0),
                'stock_actual' => $stock,
                'stock_formateado' => formatearStockCantidad($stock, $ume),
                'disponible' => $disponible,
                'en_uso' => ($artActual !== '' && $codigo === $artActual),
            ];
        }

        return [
            'exito' => true,
            'modo_monitoreo' => $esPorCategoria ? 'categoria' : 'articulo',
            'total' => $resultado['total'],
            'pagina' => $resultado['pagina'],
            'por_pagina' => $resultado['por_pagina'],
            'total_paginas' => $resultado['total_paginas'],
            'solo_stock' => $soloStock,
            'articulos' => $articulos,
        ];
    }

    public function obtenerDesgloseGrupo(string $empCodigo, string $almActivo, int $idGrupo): array
    {
        if (!esMonitoreoPorCategoria($almActivo)) {
            throw new HttpException(400, 'El desglose por categoría no aplica para este almacén.');
        }

        $grupoObj = $this->repositorio->obtenerGrupoCompleto($empCodigo, $almActivo, $idGrupo);
        if ($grupoObj === null) {
            throw new HttpException(404, 'El grupo solicitado no existe.');
        }

        $almacenesConsulta = getAlmacenesConsulta($almActivo);
        $controlActivo = $this->repositorio->tieneTablaCategoriaArticulo();
        $catsGrupo = $grupoObj['categorias'] ?? [];
        $codigosCats = array_values(array_filter(array_map(
            static fn(array $c): string => trim((string) ($c['lin_codigo'] ?? '')),
            $catsGrupo
        )));

        $mapaDesglose = !empty($codigosCats)
            ? $this->repositorio->listarArticulosPorCategorias($empCodigo, $almActivo, $codigosCats)
            : [];

        $categoriasResp = [];
        $stockTotalGrupo = 0.0;
        $costoSumaGrupo = 0.0;
        $costoCntGrupo = 0;
        $costoSumaGrupoTodos = 0.0;
        $costoCntGrupoTodos = 0;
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
            $costoSumaCatTodos = 0.0;
            $costoCntCatTodos = 0;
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

                $stockPorAlmFmt = formatearStockPorAlmacenJson($art, $almacenesConsulta, $umeArt, true);
                $stockArt = (float) ($art['stock_actual'] ?? 0.0);
                $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                    ? (float) $art['costo_dolar']
                    : null;
                $sumaCostoArt = (float) ($art['costo_dolar_suma'] ?? 0.0);
                $cntCostoArt = (int) ($art['costo_dolar_cnt'] ?? 0);

                if ($incluirEnSuma) {
                    $stockCat += $stockArt;
                    $costoSumaCatTodos += $sumaCostoArt;
                    $costoCntCatTodos += $cntCostoArt;
                    $costoSumaGrupoTodos += $sumaCostoArt;
                    $costoCntGrupoTodos += $cntCostoArt;
                    if ($stockArt > 0.0) {
                        $costoSumaCat += $sumaCostoArt;
                        $costoCntCat += $cntCostoArt;
                        $costoSumaGrupo += $sumaCostoArt;
                        $costoCntGrupo += $cntCostoArt;
                    }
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
            $costoCat = $costoCntCat > 0 ? ($costoSumaCat / $costoCntCat) : null;
            $costoCatTodos = $costoCntCatTodos > 0 ? ($costoSumaCatTodos / $costoCntCatTodos) : null;

            $categoriasResp[] = [
                'lin_codigo' => $cCod,
                'lin_nombre' => $cNom,
                'unidad_medida' => $umeCat,
                'stock_total' => $stockCat,
                'stock_total_formateado' => formatearStockCantidad($stockCat, $umeCat),
                'costo_dolar' => $costoCat,
                'costo_dolar_formateado' => formatearCostoDolar($costoCat, '-'),
                'costo_dolar_todos' => $costoCatTodos,
                'costo_dolar_todos_formateado' => formatearCostoDolar($costoCatTodos, '-'),
                'total_articulos' => $controlActivo ? $activosCat : count($artsFmt),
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
        $costoGrupoTodos = $costoCntGrupoTodos > 0 ? ($costoSumaGrupoTodos / $costoCntGrupoTodos) : null;

        return [
            'exito' => true,
            'es_grupo' => true,
            'id_grupo' => $idGrupo,
            'grupo_nombre' => $grupoObj['nombre'],
            'almacenes' => $almacenesConsulta,
            'almacenes_nombres' => getNombresAlmacenesConsulta($almActivo),
            'control_articulos_activo' => $controlActivo,
            'unidad_medida' => $umeGrupo,
            'stock_total' => $stockTotalGrupo,
            'stock_total_formateado' => formatearStockCantidad($stockTotalGrupo, $umeGrupo),
            'costo_dolar' => $costoGrupo,
            'costo_dolar_formateado' => formatearCostoDolar($costoGrupo, '-'),
            'costo_dolar_todos' => $costoGrupoTodos,
            'costo_dolar_todos_formateado' => formatearCostoDolar($costoGrupoTodos, '-'),
            'total_articulos' => $totalArticulosGrupo,
            'total_articulos_listados' => $totalListadosGrupo,
            'pendientes_count' => $pendientesGrupo,
            'excluidos_count' => $excluidosGrupo,
            'categorias' => $categoriasResp,
        ];
    }

    public function obtenerDesgloseCategoria(string $empCodigo, string $almActivo, string $codigoCat): array
    {
        if (!esMonitoreoPorCategoria($almActivo)) {
            throw new HttpException(400, 'El desglose por categoría no aplica para este almacén.');
        }

        $codigoLimpio = trim($codigoCat);
        if ($codigoLimpio === '' || strlen($codigoLimpio) > 3) {
            throw new HttpException(400, 'Código de categoría no válido.');
        }

        $linNombre = $this->repositorio->obtenerNombreCategoria($codigoLimpio);
        $articulos = $this->repositorio->listarArticulosPorCategoria($empCodigo, $almActivo, $codigoLimpio);

        if ($linNombre === '' && empty($articulos)) {
            throw new HttpException(404, 'La categoría solicitada no existe en el catálogo maestro (mae_linea).');
        }

        $almacenesConsulta = getAlmacenesConsulta($almActivo);
        $estaConfigurada = $this->repositorio->obtenerDisponibleConfiguracion($empCodigo, $almActivo, $codigoLimpio) !== null;
        $controlActivo = $estaConfigurada && $this->repositorio->tieneTablaCategoriaArticulo();

        $stockTotal = 0.0;
        $costoSumaCat = 0.0;
        $costoCntCat = 0;
        $costoSumaCatTodos = 0.0;
        $costoCntCatTodos = 0;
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
                $stockArt = (float) ($art['stock_actual'] ?? 0.0);
                $sumaCostoArt = (float) ($art['costo_dolar_suma'] ?? 0.0);
                $cntCostoArt = (int) ($art['costo_dolar_cnt'] ?? 0);
                $stockTotal += $stockArt;
                $costoSumaCatTodos += $sumaCostoArt;
                $costoCntCatTodos += $cntCostoArt;
                if ($stockArt > 0.0) {
                    $costoSumaCat += $sumaCostoArt;
                    $costoCntCat += $cntCostoArt;
                }
            }
        }

        $costoCat = $costoCntCat > 0 ? ($costoSumaCat / $costoCntCat) : null;
        $costoCatTodos = $costoCntCatTodos > 0 ? ($costoSumaCatTodos / $costoCntCatTodos) : null;
        $baseUnidades = !empty($unidadesDistintas) ? $unidadesDistintas : $unidadesTodos;
        $unidadCat = match (count($baseUnidades)) {
            0 => '',
            1 => (string) array_key_first($baseUnidades),
            default => 'MIX',
        };

        $articulosFormateados = [];
        foreach ($articulos as $art) {
            $umeArt = trim((string) ($art['unidad_medida'] ?? ''));
            $stockPorAlmFmt = formatearStockPorAlmacenJson($art, $almacenesConsulta, $umeArt, true);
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

        return [
            'exito' => true,
            'lin_codigo' => $codigoLimpio,
            'lin_nombre' => $linNombre,
            'almacenes' => $almacenesConsulta,
            'almacenes_nombres' => getNombresAlmacenesConsulta($almActivo),
            'tabla_articulos_disponible' => $this->repositorio->tieneTablaCategoriaArticulo(),
            'control_articulos_activo' => $controlActivo,
            'unidad_medida' => $unidadCat,
            'stock_total' => $stockTotal,
            'stock_total_formateado' => formatearStockCantidad($stockTotal, $unidadCat),
            'costo_dolar' => $costoCat,
            'costo_dolar_formateado' => formatearCostoDolar($costoCat, '-'),
            'costo_dolar_todos' => $costoCatTodos,
            'costo_dolar_todos_formateado' => formatearCostoDolar($costoCatTodos, '-'),
            'total_articulos' => $controlActivo ? $activosCount : count($articulosFormateados),
            'total_articulos_listados' => count($articulosFormateados),
            'pendientes_count' => $pendientesCount,
            'excluidos_count' => $excluidosCount,
            'articulos' => $articulosFormateados,
        ];
    }

    public function consultarItem(string $empCodigo, string $almActivo, string $codigo): array
    {
        $esPorCategoria = esMonitoreoPorCategoria($almActivo);
        $codigoLimpio = trim($codigo);
        $maxLen = $esPorCategoria ? 3 : 30;

        if ($codigoLimpio === '' || strlen($codigoLimpio) > $maxLen) {
            return [
                'encontrado' => false,
                'modo_monitoreo' => $esPorCategoria ? 'categoria' : 'articulo',
                'art_codigo' => $codigoLimpio,
                'art_nombre' => null,
                'unidad_medida' => null,
                'categoria' => null,
                'fam_nombre' => null,
                'tfa_nombre' => null,
                'cant_articulos' => 0,
                'stock_actual' => null,
                'stock_actual_formateado' => null,
                'registrado' => false,
                'disponible' => null,
            ];
        }

        $filaMae = $esPorCategoria
            ? $this->repositorio->obtenerCategoriaConStock($empCodigo, $almActivo, $codigoLimpio)
            : $this->repositorio->obtenerArticuloConStock($empCodigo, $almActivo, $codigoLimpio);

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

        $registrado = false;
        $disponible = null;
        try {
            $disponibleCfg = $this->repositorio->obtenerDisponibleConfiguracion($empCodigo, $almActivo, $codigoLimpio);
            if ($disponibleCfg !== null) {
                $registrado = true;
                $disponible = $disponibleCfg;
            }
        } catch (Throwable) {
            // Si la verificación falla, responder como no registrado.
        }

        return [
            'encontrado' => $encontrado,
            'modo_monitoreo' => $esPorCategoria ? 'categoria' : 'articulo',
            'art_codigo' => $codigoLimpio,
            'art_nombre' => $artNombre,
            'unidad_medida' => $unidadMedida,
            'categoria' => $categoria,
            'fam_nombre' => $famNombre,
            'tfa_nombre' => $tfaNombre,
            'cant_articulos' => $cantArticulos,
            'stock_actual' => $stockActual,
            'stock_actual_formateado' => $stockFormateado,
            'registrado' => $registrado,
            'disponible' => $disponible,
        ];
    }
}
