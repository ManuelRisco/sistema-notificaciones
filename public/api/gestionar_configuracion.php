<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\Stock\Repository\StockRepository;

require_once dirname(__DIR__) . '/core/seguridad.php';

header('Content-Type: application/json; charset=utf-8');

$almParam = trim((string) ($_POST['almacen'] ?? $_POST['alm_original'] ?? $_GET['alm'] ?? ''));
$almActivo = requerirAlmacenAutorizado($almParam !== '' ? $almParam : null);
$empCodigo = getEmpresaDefecto();
$almNombre = getNombreAlmacen($almActivo);
$esPorCategoria = esMonitoreoPorCategoria($almActivo);
$maxLenCodigo = $esPorCategoria ? 3 : 30;

$accion = trim((string) ($_POST['accion'] ?? $_GET['accion'] ?? ''));
$conexion = null;

try {
    $conexion = getSqlServerConn();
    $repositorio = new StockRepository($conexion);

    // GET: datos iniciales para abrir el modal de Crear o Editar registro
    if ($accion === 'datos_modal') {
        $artParam = trim((string) ($_GET['art'] ?? ''));
        $empParam = trim((string) ($_GET['emp'] ?? $empCodigo));
        $listaGrupos = $esPorCategoria
            ? $repositorio->listarGrupos($empCodigo, $almActivo)
            : [];

        $registroResp = null;
        if ($artParam !== '') {
            if ($empParam !== $empCodigo || strlen($artParam) > $maxLenCodigo) {
                throw new RuntimeException('La identificación del registro no es válida.');
            }

            $registro = $repositorio->obtenerConfiguracion($empParam, $artParam, $almActivo);
            if ($registro === null) {
                throw new RuntimeException('El registro solicitado no existe.');
            }

            $stockActual = $registro['stock_actual'] !== null ? (float) $registro['stock_actual'] : null;
            $unidadMedida = trim((string) ($registro['unidad_medida'] ?? ''));

            $registroResp = [
                'emp_codigo' => $empParam,
                'art_codigo' => trim((string) $registro['art_codigo']),
                'alm_codigo' => $almActivo,
                'art_nombre' => trim((string) ($registro['art_nombre'] ?? '')),
                'unidad_medida' => $unidadMedida,
                'categoria' => trim((string) ($registro['categoria'] ?? '')),
                'fam_nombre' => trim((string) ($registro['fam_nombre'] ?? '')),
                'tfa_nombre' => trim((string) ($registro['tfa_nombre'] ?? '')),
                'stock_actual' => $stockActual,
                'stock_actual_formateado' => formatearStockCantidad($stockActual, $unidadMedida),
                'cant_articulos' => (int) ($registro['cant_articulos'] ?? 0),
                'stock_minimo' => normalizarStock($registro['stock_minimo']),
                'disponible' => (int) ($registro['disponible'] ?? 1),
                'id_grupo' => (isset($registro['id_grupo']) && $registro['id_grupo'] !== null)
                    ? (int) $registro['id_grupo']
                    : null,
                'grupo_nombre' => trim((string) ($registro['grupo_nombre'] ?? '')),
            ];
        }

        $gruposFmt = array_map(
            static fn(array $g): array => [
                'id_grupo' => (int) $g['id_grupo'],
                'nombre' => (string) $g['nombre'],
                'stock_minimo' => normalizarStock($g['stock_minimo'] ?? 0),
            ],
            $listaGrupos
        );

        echo json_encode([
            'exito' => true,
            'modo' => $registroResp !== null ? 'editar' : 'crear',
            'es_por_categoria' => $esPorCategoria,
            'alm_codigo' => $almActivo,
            'alm_nombre' => $almNombre,
            'alm_etiqueta' => getEtiquetaAlmacenes($almActivo),
            'max_len_codigo' => $maxLenCodigo,
            'grupos' => $gruposFmt,
            'registro' => $registroResp,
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

    // POST: crear nueva configuración (o reactivar/actualizar una inactiva)
    if ($accion === 'crear') {
        $artCodigo = trim((string) ($_POST['art_codigo'] ?? ''));
        $stockMinimo = str_replace(',', '', trim((string) ($_POST['stock_minimo'] ?? '')));
        $disponible = isset($_POST['disponible']) && (string) $_POST['disponible'] === '0' ? 0 : 1;
        $idGrupoRaw = ($esPorCategoria && isset($_POST['id_grupo'])) ? trim((string) $_POST['id_grupo']) : '';
        $idGrupo = ($idGrupoRaw !== '' && ctype_digit($idGrupoRaw) && (int) $idGrupoRaw > 0) ? (int) $idGrupoRaw : null;

        if ($esPorCategoria && $idGrupo !== null && $stockMinimo === '') {
            $stockMinimo = '0';
        }

        validarCamposConfiguracionPost($artCodigo, $stockMinimo, $esPorCategoria);

        $artNombre = $esPorCategoria
            ? $repositorio->obtenerNombreCategoria($artCodigo)
            : $repositorio->obtenerNombreArticulo($empCodigo, $artCodigo);

        if ($artNombre === '') {
            throw new RuntimeException(
                $esPorCategoria
                    ? "La categoría con código '{$artCodigo}' no existe en el catálogo maestro (mae_linea). Seleccione una categoría válida con el botón 'Buscar en catálogo'."
                    : "El artículo con código '{$artCodigo}' no existe en el catálogo maestro (mae_articulo). Seleccione un artículo válido con el botón 'Buscar en catálogo'."
            );
        }

        $disponibleExistente = $repositorio->obtenerDisponibleConfiguracion(
            $empCodigo,
            $almActivo,
            $artCodigo
        );

        if ($disponibleExistente !== null) {
            if ($disponibleExistente === 1) {
                throw new RuntimeException(
                    $esPorCategoria
                        ? "La categoría {$artCodigo} ({$artNombre}) ya tiene una configuración activa para la empresa {$empCodigo} y el almacén {$almActivo} ({$almNombre})."
                        : "El artículo {$artCodigo} ({$artNombre}) ya tiene una configuración activa para la empresa {$empCodigo} y el almacén {$almActivo} ({$almNombre})."
                );
            }

            $repositorio->actualizarStockYDisponible(
                $empCodigo,
                $artCodigo,
                $almActivo,
                $stockMinimo,
                $disponible
            );
        } else {
            $repositorio->insertarConfiguracion(
                $empCodigo,
                $artCodigo,
                $almActivo,
                $stockMinimo,
                $disponible
            );
        }

        if ($esPorCategoria && $idGrupo !== null) {
            $repositorio->asignarCategoriaAGrupo($empCodigo, $artCodigo, $almActivo, $idGrupo);
        }

        if (
            $esPorCategoria
            && $repositorio->tieneTablaCategoriaArticulo()
            && (string) ($_POST['articulos_seleccion_enviada'] ?? '0') === '1'
        ) {
            $itemsSel = parsearSeleccionArticulosPost((string) ($_POST['articulos_seleccion_json'] ?? '[]'), $artCodigo);
            if (!empty($itemsSel)) {
                $repositorio->guardarSeleccionArticulosCategoria($empCodigo, $almActivo, $itemsSel);
            }
        }

        $etiqueta = $esPorCategoria ? 'para la categoría' : 'para el artículo';
        echo json_encode([
            'exito' => true,
            'art_codigo' => $artCodigo,
            'art_nombre' => $artNombre,
            'mensaje' => "Configuración de stock {$etiqueta} {$artCodigo} ({$artNombre}) registrada exitosamente.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // POST: editar configuración existente
    if ($accion === 'editar') {
        $empOriginal = trim((string) ($_POST['emp_original'] ?? $empCodigo));
        $artOriginal = trim((string) ($_POST['art_original'] ?? ''));
        $almOriginal = trim((string) ($_POST['alm_original'] ?? $almActivo));

        if (
            $empOriginal !== $empCodigo
            || $almOriginal !== $almActivo
            || $artOriginal === ''
            || strlen($artOriginal) > $maxLenCodigo
        ) {
            throw new RuntimeException('La identificación del registro no es válida.');
        }

        $artCodigo = trim((string) ($_POST['art_codigo'] ?? $artOriginal));
        $stockMinimo = str_replace(',', '', trim((string) ($_POST['stock_minimo'] ?? '')));
        $disponible = isset($_POST['disponible']) ? (int) $_POST['disponible'] : 1;
        $idGrupoRaw = ($esPorCategoria && isset($_POST['id_grupo'])) ? trim((string) $_POST['id_grupo']) : '';
        $idGrupo = ($idGrupoRaw !== '' && ctype_digit($idGrupoRaw) && (int) $idGrupoRaw > 0) ? (int) $idGrupoRaw : null;

        $stockDeshabilitadoPorGrupo = ($esPorCategoria && $idGrupo !== null && $stockMinimo === '');

        if (!in_array($disponible, [0, 1], true)) {
            throw new RuntimeException('El valor del campo disponible no es válido.');
        }
        validarCamposConfiguracionPost($artCodigo, $stockMinimo, $esPorCategoria, $stockDeshabilitadoPorGrupo);

        $registroActual = $repositorio->obtenerConfiguracion($empOriginal, $artOriginal, $almOriginal);
        if ($registroActual === null) {
            throw new RuntimeException('El registro que intentas modificar ya no existe.');
        }

        $artNombre = trim((string) ($registroActual['art_nombre'] ?? ''));
        $articuloCambio = ($artCodigo !== trim((string) $registroActual['art_codigo']));
        if ($articuloCambio && $artCodigo !== '') {
            $artNombre = $esPorCategoria
                ? $repositorio->obtenerNombreCategoria($artCodigo)
                : $repositorio->obtenerNombreArticulo($empOriginal, $artCodigo);
        }

        if ($artNombre === '') {
            throw new RuntimeException(
                $esPorCategoria
                    ? "La categoría con código '{$artCodigo}' no existe en el catálogo maestro (mae_linea)."
                    : "El artículo con código '{$artCodigo}' no existe en el catálogo maestro (mae_articulo)."
            );
        }

        if ($stockDeshabilitadoPorGrupo) {
            $stockMinimo = normalizarStock($registroActual['stock_minimo']);
        }

        $stockCambio = !$stockDeshabilitadoPorGrupo && (
            normalizarStock($stockMinimo) !== normalizarStock($registroActual['stock_minimo'])
        );

        $disponibleActual = (int) ($registroActual['disponible'] ?? 1);
        $disponibleCambio = ($disponible !== $disponibleActual);
        $idGrupoActual = (isset($registroActual['id_grupo']) && $registroActual['id_grupo'] !== null)
            ? (int) $registroActual['id_grupo']
            : null;
        $grupoCambio = $esPorCategoria && ($idGrupo !== $idGrupoActual);

        $itemsSeleccionArticulos = [];
        $articulosCambiaron = false;
        if (
            $esPorCategoria
            && $repositorio->tieneTablaCategoriaArticulo()
            && (string) ($_POST['articulos_seleccion_enviada'] ?? '0') === '1'
        ) {
            $itemsSeleccionArticulos = parsearSeleccionArticulosPost((string) ($_POST['articulos_seleccion_json'] ?? '[]'), $artCodigo);
            if (!empty($itemsSeleccionArticulos)) {
                $actualesArts = $repositorio->listarArticulosPorCategoria($empOriginal, $almOriginal, $artCodigo);
                $mapaActualArts = [];
                foreach ($actualesArts as $artDb) {
                    $cDb = trim((string) ($artDb['art_codigo'] ?? ''));
                    if ($cDb !== '') {
                        $mapaActualArts[$cDb] = strtoupper(trim((string) ($artDb['estado_articulo'] ?? '')));
                    }
                }
                foreach ($itemsSeleccionArticulos as $itNuevo) {
                    $estPrevio = $mapaActualArts[$itNuevo['art_codigo']] ?? '';
                    if ($estPrevio !== $itNuevo['estado']) {
                        $articulosCambiaron = true;
                        break;
                    }
                }
            }
        }

        if (!$articuloCambio && !$stockCambio && !$disponibleCambio && !$grupoCambio && !$articulosCambiaron) {
            echo json_encode([
                'exito' => true,
                'sin_cambios' => true,
                'mensaje' => 'No se realizaron modificaciones en el registro.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($articuloCambio || $stockCambio || $disponibleCambio) {
            $repositorio->actualizarConfiguracion(
                $empOriginal,
                $artOriginal,
                $almOriginal,
                $artCodigo,
                $stockMinimo,
                $disponible,
                $articuloCambio,
                $almNombre
            );
        }

        if ($grupoCambio) {
            $repositorio->asignarCategoriaAGrupo($empOriginal, $artCodigo, $almOriginal, $idGrupo);
        }

        if ($articulosCambiaron && !empty($itemsSeleccionArticulos)) {
            $repositorio->guardarSeleccionArticulosCategoria($empOriginal, $almOriginal, $itemsSeleccionArticulos);
        }

        $etiqueta = $esPorCategoria ? 'para la categoría' : 'para el artículo';
        echo json_encode([
            'exito' => true,
            'sin_cambios' => false,
            'art_codigo' => $artCodigo,
            'art_nombre' => $artNombre,
            'mensaje' => "Configuración de stock {$etiqueta} {$artCodigo} ({$artNombre}) actualizada exitosamente.",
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
