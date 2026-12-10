<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\Excel\Service\ExcelExportService;
use Manue\SistemaNotificaciones\Stock\Repository\StockRepository;

require_once dirname(__DIR__) . '/core/seguridad.php';

$raizProyecto = dirname(__DIR__, 2);

// Requiere sesión activa y almacén autorizado
$almActivo = requerirAlmacenAutorizado();
$usuario = obtenerUsuarioAutenticado();
$esAdminGlobal = usuarioEsAdministradorGlobal($usuario);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . urlPublic('index.php'));
    exit;
}

/**
 * Ejecuta la revisión de stock del almacén correspondiente antes de exportar,
 * reutilizando exactamente la misma lógica, candado de concurrencia y logs
 * de bin/procesar_alertas.php.
 */
function revisarStockAntesDeExportar(string $raizProyecto, string $almCodigo): void
{
    $scriptProcesar = $raizProyecto . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'procesar_alertas.php';
    if (!is_file($scriptProcesar)) {
        throw new RuntimeException('No se encontró el script de procesamiento de alertas.');
    }

    if (!defined('PROCESAR_ALERTAS_EMBEBIDO')) {
        define('PROCESAR_ALERTAS_EMBEBIDO', true);
    }

    $maxIntentos = 3;

    for ($intento = 1; $intento <= $maxIntentos; $intento++) {
        $argv = ['procesar_alertas.php', '--json', "--almacen={$almCodigo}"];

        ob_start();
        try {
            require $scriptProcesar;
        } finally {
            $salida = (string) ob_get_clean();
        }

        $datosProceso = decodificarSalidaProcesoAlertas($salida);
        $enCurso = ($datosProceso !== null && !empty($datosProceso['en_curso']))
            || strpos($salida, 'AVISO: Ya existe otro proceso de alertas en ejecución') !== false;

        if (!$enCurso) {
            break;
        }

        if ($intento < $maxIntentos) {
            usleep(1000000);
        }
    }
}

$conexion = null;

try {
    // 1. Validar token CSRF
    validarTokenCsrf();

    // 2. Validar almacén solicitado
    $almacenAExportar = resolverAlmacenOperacionPost(
        isset($_POST['almacen']) ? (string) $_POST['almacen'] : null,
        $almActivo,
        $esAdminGlobal,
        'No tiene autorización para exportar los datos de otro almacén.'
    );

    // 3. Capturar todos los filtros y ordenamiento activos de index.php
    $consultaExport = leerFiltrosYOrdenListado($_POST, esMonitoreoPorCategoria($almacenAExportar), false);
    $filtros = $consultaExport['filtros'];
    $orden = $consultaExport['orden'];

    $usuarioEtiqueta = '';
    if (is_array($usuario)) {
        $uNom = trim((string) ($usuario['usr_nombre'] ?? ''));
        $uCod = trim((string) ($usuario['usr_codigo'] ?? ''));
        if ($uNom !== '' && $uCod !== '' && strcasecmp($uNom, $uCod) !== 0) {
            $usuarioEtiqueta = "{$uNom} ({$uCod})";
        } else {
            $usuarioEtiqueta = $uNom !== '' ? $uNom : $uCod;
        }
    }

    // 4. Liberar bloqueo de sesión PHP antes de ejecutar la revisión de stock
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    // 5. Revisar el stock del almacén correspondiente ANTES de consultar y generar el Excel
    revisarStockAntesDeExportar($raizProyecto, $almacenAExportar);

    // 6. Consultar TODOS los datos actualizados aplicando los filtros y orden activos (sin paginación)
    $esPorCategoria = esMonitoreoPorCategoria($almacenAExportar);

    $conexion = getSqlServerConn();
    $repositorio = new StockRepository($conexion);

    $registros = $repositorio->listarConfiguracion($almacenAExportar, $filtros, $orden);

    if (empty($registros)) {
        throw new RuntimeException('La tabla está vacía. No hay registros para exportar a Excel.');
    }

    $desglosePorCategoria = [];
    if ($esPorCategoria && !empty($registros)) {
        $mapaCodigos = [];
        foreach ($registros as $reg) {
            if (!empty($reg['es_grupo']) && !empty($reg['categorias'])) {
                foreach ($reg['categorias'] as $cg) {
                    $cCod = trim((string) ($cg['lin_codigo'] ?? ''));
                    if ($cCod !== '') {
                        $mapaCodigos[$cCod] = $cCod;
                    }
                }
            } else {
                $cCod = trim((string) ($reg['lin_codigo'] ?? $reg['art_codigo'] ?? ''));
                if ($cCod !== '' && !str_starts_with(strtoupper($cCod), 'GRP')) {
                    $mapaCodigos[$cCod] = $cCod;
                }
            }
        }
        $codigosCategorias = array_values($mapaCodigos);
        if (!empty($codigosCategorias)) {
            $desglosePorCategoria = $repositorio->listarArticulosPorCategorias(
                getEmpresaDefecto(),
                $almacenAExportar,
                $codigosCategorias,
                true
            );
        }
    }

    $articulosPendientes = ($esPorCategoria && $repositorio->tieneTablaCategoriaArticulo())
        ? $repositorio->listarArticulosPendientesPorAlmacen($almacenAExportar, false)
        : [];

    // 7. Generar el archivo Excel (.xlsx) con fecha/hora de exportación
    $momentoExportacion = new DateTimeImmutable();
    $fechaExportacion = $momentoExportacion->format('d/m/Y H:i:s');
    $nombreAlmacen = getNombreAlmacen($almacenAExportar);
    $almacenesConsulta = getAlmacenesConsulta($almacenAExportar);
    $nombreBD = getDatabaseName();

    $excelService = new ExcelExportService();
    $contenidoXlsx = $excelService->generarReporteStock($registros, [
        'alm_codigo' => $almacenAExportar,
        'alm_nombre' => $nombreAlmacen,
        'almacenes_consulta' => $almacenesConsulta,
        'almacenes_nombres' => getNombresAlmacenesConsulta($almacenAExportar),
        'modo_monitoreo' => getModoMonitoreoAlmacen($almacenAExportar),
        'desglose_por_categoria' => $desglosePorCategoria,
        'articulos_pendientes' => $articulosPendientes,
        'base_datos' => $nombreBD,
        'usuario' => $usuarioEtiqueta,
        'fecha_exportacion' => $fechaExportacion,
    ]);

    $nombreArchivo = ExcelExportService::construirNombreArchivo(
        $almacenAExportar,
        $nombreAlmacen,
        $momentoExportacion
    );

    // 8. Limpiar cualquier buffer accidental y emitir la descarga binaria del Excel
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    header('Content-Length: ' . strlen($contenidoXlsx));
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    echo $contenidoXlsx;
    exit;
} catch (Throwable $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    if (esSolicitudAjax()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(400);
        echo json_encode([
            'exito' => false,
            'error' => $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }

    $_SESSION['flash_error'] = 'Error al exportar a Excel: ' . $e->getMessage();
    header('Location: ' . urlPublic('index.php'));
    exit;
} finally {
    if ($conexion !== null && $conexion !== false) {
        sqlsrv_close($conexion);
    }
}
