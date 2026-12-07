<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\StockRepository;

require_once __DIR__ . '/seguridad.php';

header('Content-Type: application/json; charset=utf-8');

$almParam = trim((string) ($_POST['almacen'] ?? $_GET['alm'] ?? ''));
$almActivo = requerirAlmacenAutorizado($almParam !== '' ? $almParam : null);

if (!esMonitoreoPorCategoria($almActivo)) {
    http_response_code(403);
    echo json_encode([
        'exito' => false,
        'error' => 'La gestión de artículos por categoría solo está habilitada para el almacén de Materia Prima.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$accion = trim((string) ($_POST['accion'] ?? $_GET['accion'] ?? ''));
$empCodigo = getEmpresaDefecto();
$conexion = null;

try {
    $conexion = getSqlServerConn();
    $repositorio = new StockRepository($conexion);

    // GET: listar artículos nuevos pendientes de revisión para el almacén
    if ($accion === 'listar_pendientes') {
        $almacenesConsulta = getAlmacenesConsulta($almActivo);
        $almacenesNombres = getNombresAlmacenesConsulta($almActivo);

        if (!$repositorio->tieneTablaCategoriaArticulo()) {
            echo json_encode([
                'exito' => true,
                'tabla_disponible' => false,
                'total' => 0,
                'almacenes' => $almacenesConsulta,
                'almacenes_nombres' => $almacenesNombres,
                'articulos' => [],
                'conteos' => ['total' => 0, 'por_categoria' => [], 'por_grupo' => []],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $detectar = !isset($_GET['detectar']) || (string) $_GET['detectar'] !== '0';
        if ($detectar) {
            $repositorio->detectarArticulosNuevosCategoria($almActivo, true);
        }

        $pendientes = $repositorio->listarArticulosPendientesPorAlmacen($almActivo, false);
        $articulosFormateados = [];

        foreach ($pendientes as $art) {
            $umeArt = trim((string) ($art['unidad_medida'] ?? ''));
            $stockPorAlmFmt = [];
            foreach ($almacenesConsulta as $codAlm) {
                $valAlm = (float) ($art['stock_por_almacen'][$codAlm] ?? 0.0);
                $costoAlmRaw = $art['costo_dolar_por_almacen'][$codAlm] ?? null;
                $costoAlmVal = ($costoAlmRaw !== null) ? (float) $costoAlmRaw : null;
                $stockPorAlmFmt[$codAlm] = [
                    'valor' => $valAlm,
                    'formateado' => formatearStockCantidad($valAlm, $umeArt),
                    'costo_dolar' => $costoAlmVal,
                    'costo_dolar_formateado' => formatearCostoDolar($costoAlmVal, '-'),
                ];
            }

            $stockTotalArt = (float) ($art['stock_actual'] ?? 0.0);
            $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                ? (float) $art['costo_dolar']
                : null;
            $articulosFormateados[] = [
                'emp_codigo' => (string) ($art['emp_codigo'] ?? $empCodigo),
                'alm_codigo' => (string) ($art['alm_codigo'] ?? $almActivo),
                'lin_codigo' => (string) ($art['lin_codigo'] ?? ''),
                'lin_nombre' => (string) ($art['lin_nombre'] ?? ''),
                'id_grupo' => $art['id_grupo'] !== null ? (int) $art['id_grupo'] : null,
                'grupo_nombre' => $art['grupo_nombre'] ?? null,
                'art_codigo' => (string) ($art['art_codigo'] ?? ''),
                'art_nombre' => (string) ($art['art_nombre'] ?? ''),
                'unidad_medida' => $umeArt,
                'estado' => (string) ($art['estado'] ?? 'PENDIENTE'),
                'notificado' => (int) ($art['notificado'] ?? 0),
                'fecha_deteccion' => (string) ($art['fecha_deteccion'] ?? ''),
                'stock_por_almacen' => $stockPorAlmFmt,
                'stock_actual' => $stockTotalArt,
                'stock_formateado' => formatearStockCantidad($stockTotalArt, $umeArt),
                'costo_dolar' => $costoArt,
                'costo_dolar_formateado' => formatearCostoDolar($costoArt, '-'),
            ];
        }

        $conteos = $repositorio->contarPendientesPorEntidad($almActivo);

        echo json_encode([
            'exito' => true,
            'tabla_disponible' => true,
            'total' => count($articulosFormateados),
            'almacenes' => $almacenesConsulta,
            'almacenes_nombres' => $almacenesNombres,
            'articulos' => $articulosFormateados,
            'conteos' => $conteos,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'exito' => false,
            'error' => 'Método no permitido.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    validarTokenCsrf();

    if (!$repositorio->tieneTablaCategoriaArticulo()) {
        throw new RuntimeException(
            'La tabla dbo.cfg_categoria_articulo aún no existe en la base de datos.'
        );
    }

    if ($accion === 'cambiar_estado') {
        $linCodigo = trim((string) ($_POST['lin_codigo'] ?? ''));
        $artCodigo = trim((string) ($_POST['art_codigo'] ?? ''));
        $nuevoEstado = strtoupper(trim((string) ($_POST['estado'] ?? '')));

        if ($linCodigo === '' || $artCodigo === '' || $nuevoEstado === '') {
            throw new RuntimeException('Faltan datos obligatorios para actualizar el estado del artículo.');
        }

        $resultado = $repositorio->actualizarEstadoArticuloCategoria(
            $empCodigo,
            $almActivo,
            $linCodigo,
            $artCodigo,
            $nuevoEstado
        );
        $conteos = $repositorio->contarPendientesPorEntidad($almActivo);

        $etiquetaAccion = match ($nuevoEstado) {
            'ACTIVO' => 'aprobado e incluido en el cálculo de stock',
            'EXCLUIDO' => 'excluido del cálculo de stock',
            default => 'actualizado',
        };

        echo json_encode([
            'exito' => true,
            'estado' => $nuevoEstado,
            'resultado' => $resultado,
            'conteos' => $conteos,
            'mensaje' => "Artículo {$artCodigo} {$etiquetaAccion} correctamente.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($accion === 'cambiar_estado_lote') {
        $nuevoEstado = strtoupper(trim((string) ($_POST['estado'] ?? '')));
        if ($nuevoEstado === '') {
            throw new RuntimeException('Debe indicar el nuevo estado a aplicar.');
        }

        $articulosRaw = $_POST['articulos'] ?? [];
        if (is_string($articulosRaw)) {
            $decodificados = json_decode($articulosRaw, true);
            $articulosRaw = is_array($decodificados) ? $decodificados : [];
        }

        if (!is_array($articulosRaw) || empty($articulosRaw)) {
            throw new RuntimeException('No se especificaron artículos para actualizar.');
        }

        $pares = [];
        foreach ($articulosRaw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $lin = trim((string) ($item['lin_codigo'] ?? ''));
            $art = trim((string) ($item['art_codigo'] ?? ''));
            if ($lin !== '' && $art !== '') {
                $pares[] = [
                    'lin_codigo' => $lin,
                    'art_codigo' => $art,
                ];
            }
        }

        if (empty($pares)) {
            throw new RuntimeException('Ninguno de los artículos enviados es válido.');
        }

        $actualizados = $repositorio->actualizarEstadoArticulosEnLote(
            $empCodigo,
            $almActivo,
            $pares,
            $nuevoEstado
        );
        $conteos = $repositorio->contarPendientesPorEntidad($almActivo);

        $etiquetaLote = match ($nuevoEstado) {
            'ACTIVO' => 'aprobado(s) e incluido(s) en el cálculo de stock',
            'EXCLUIDO' => 'excluido(s) del cálculo de stock',
            default => 'actualizado(s)',
        };

        echo json_encode([
            'exito' => true,
            'estado' => $nuevoEstado,
            'actualizados' => $actualizados,
            'conteos' => $conteos,
            'mensaje' => "{$actualizados} artículo(s) {$etiquetaLote} correctamente.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($accion === 'guardar_seleccion') {
        $seleccionRaw = $_POST['seleccion'] ?? [];
        if (is_string($seleccionRaw)) {
            $decodificados = json_decode($seleccionRaw, true);
            $seleccionRaw = is_array($decodificados) ? $decodificados : [];
        }

        if (!is_array($seleccionRaw) || empty($seleccionRaw)) {
            throw new RuntimeException('No se recibieron artículos para guardar la selección.');
        }

        $res = $repositorio->guardarSeleccionArticulosCategoria(
            $empCodigo,
            $almActivo,
            $seleccionRaw
        );
        $conteos = $repositorio->contarPendientesPorEntidad($almActivo);

        $txtActivos = $res['activos'] === 1 ? '1 activo' : "{$res['activos']} activos";
        $txtExcluidos = $res['excluidos'] === 1 ? '1 excluido' : "{$res['excluidos']} excluidos";

        echo json_encode([
            'exito' => true,
            'actualizados' => $res['actualizados'],
            'activos' => $res['activos'],
            'excluidos' => $res['excluidos'],
            'conteos' => $conteos,
            'mensaje' => "Selección guardada: {$txtActivos}, {$txtExcluidos}.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    throw new RuntimeException('Acción no reconocida.');
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'exito' => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
} finally {
    if ($conexion !== null && $conexion !== false) {
        sqlsrv_close($conexion);
    }
}
