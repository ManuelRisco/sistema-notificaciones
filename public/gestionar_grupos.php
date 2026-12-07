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
        'error' => 'La gestión de grupos solo está habilitada para el almacén de Materia Prima.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$accion = trim((string) ($_POST['accion'] ?? $_GET['accion'] ?? ''));
$empCodigo = getEmpresaDefecto();
$conexion = null;

try {
    $conexion = getSqlServerConn();
    $repositorio = new StockRepository($conexion);

    // GET: datos para abrir el modal de Crear o Editar Grupo
    if ($accion === 'datos_modal_grupo') {
        $idGrpParam = trim((string) ($_GET['id_grupo'] ?? ''));
        $idGrupo = ($idGrpParam !== '' && ctype_digit($idGrpParam) && (int) $idGrpParam > 0) ? (int) $idGrpParam : null;
        $grupo = null;

        if ($idGrupo !== null) {
            $grupo = $repositorio->obtenerGrupoCompleto($empCodigo, $almActivo, $idGrupo);
            if ($grupo === null) {
                throw new RuntimeException('El grupo solicitado no existe.');
            }
            $grupo['stock_minimo'] = normalizarStock($grupo['stock_minimo'] ?? 0);
        }

        $categorias = $repositorio->listarCategoriasDisponiblesParaGrupo($empCodigo, $almActivo, $idGrupo);
        foreach ($categorias as &$cat) {
            $cat['stock_formateado'] = formatearStockCantidad((float) $cat['stock_actual'], (string) $cat['unidad_medida']);
        }
        unset($cat);

        echo json_encode([
            'exito' => true,
            'grupo' => $grupo,
            'categorias' => $categorias,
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

    if ($accion === 'crear_grupo') {
        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        $stockMinimo = str_replace(',', '', trim((string) ($_POST['stock_minimo'] ?? '0')));
        if (str_starts_with($stockMinimo, '.')) {
            $stockMinimo = '0' . $stockMinimo;
        }
        $disponible = isset($_POST['disponible']) && (string) $_POST['disponible'] === '0' ? 0 : 1;
        $categoriasSel = is_array($_POST['categorias'] ?? null) ? $_POST['categorias'] : [];

        $creado = $repositorio->crearGrupoConCategorias(
            $empCodigo,
            $almActivo,
            $nombre,
            $stockMinimo,
            $disponible,
            $categoriasSel
        );

        if ($repositorio->tieneTablaCategoriaArticulo() && !empty($_POST['selecciones_articulos'])) {
            $selDec = json_decode((string) $_POST['selecciones_articulos'], true);
            if (is_array($selDec) && !empty($selDec)) {
                $repositorio->guardarSeleccionArticulosCategoria($empCodigo, $almActivo, $selDec);
            }
        }

        echo json_encode([
            'exito' => true,
            'grupo' => $creado,
            'mensaje' => "Grupo '{$creado['nombre']}' creado correctamente con {$creado['cant_categorias']} " . ($creado['cant_categorias'] === 1 ? 'categoría' : 'categorías') . '.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($accion === 'editar_grupo') {
        $idGrupo = (int) ($_POST['id_grupo'] ?? 0);
        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        $stockMinimo = str_replace(',', '', trim((string) ($_POST['stock_minimo'] ?? '0')));
        if (str_starts_with($stockMinimo, '.')) {
            $stockMinimo = '0' . $stockMinimo;
        }
        $disponible = isset($_POST['disponible']) && (string) $_POST['disponible'] === '0' ? 0 : 1;
        $categoriasSel = is_array($_POST['categorias'] ?? null) ? $_POST['categorias'] : [];

        $actualizado = $repositorio->actualizarGrupoConCategorias(
            $empCodigo,
            $almActivo,
            $idGrupo,
            $nombre,
            $stockMinimo,
            $disponible,
            $categoriasSel
        );

        if ($repositorio->tieneTablaCategoriaArticulo() && !empty($_POST['selecciones_articulos'])) {
            $selDec = json_decode((string) $_POST['selecciones_articulos'], true);
            if (is_array($selDec) && !empty($selDec)) {
                $repositorio->guardarSeleccionArticulosCategoria($empCodigo, $almActivo, $selDec);
            }
        }

        echo json_encode([
            'exito' => true,
            'grupo' => $actualizado,
            'mensaje' => "Grupo '{$actualizado['nombre']}' actualizado correctamente.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($accion === 'asignar_grupo') {
        $linCodigo = trim((string) ($_POST['lin_codigo'] ?? ''));
        $idGrupoRaw = trim((string) ($_POST['id_grupo'] ?? ''));
        $idGrupo = ($idGrupoRaw !== '' && ctype_digit($idGrupoRaw) && (int) $idGrupoRaw > 0) ? (int) $idGrupoRaw : null;

        $res = $repositorio->asignarCategoriaAGrupo($empCodigo, $linCodigo, $almActivo, $idGrupo);
        $msg = $res['id_grupo'] !== null
            ? "Categoría {$linCodigo} asignada al grupo '{$res['grupo_nombre']}'."
            : "Categoría {$linCodigo} quitada del grupo.";

        echo json_encode([
            'exito' => true,
            'resultado' => $res,
            'mensaje' => $msg,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode([
        'exito' => false,
        'error' => 'Acción no reconocida.',
    ], JSON_UNESCAPED_UNICODE);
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
