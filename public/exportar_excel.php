<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\ExcelExportService;
use Manue\SistemaNotificaciones\StockRepository;

require_once __DIR__ . '/seguridad.php';

$raizProyecto = dirname(__DIR__);

// Requiere sesión activa y almacén autorizado
$almActivo = requerirAlmacenAutorizado();
$usuario = obtenerUsuarioAutenticado();
$esAdminGlobal = usuarioEsAdministradorGlobal($usuario);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

/**
 * Decodifica el JSON emitido por bin/procesar_alertas.php --json.
 */
function decodificarSalidaRevisionExcel(string $salida): ?array
{
    $recortada = trim($salida);
    if ($recortada === '') {
        return null;
    }

    $decodificado = json_decode($recortada, true);
    if (is_array($decodificado) && array_key_exists('exito', $decodificado)) {
        return $decodificado;
    }

    $lineas = array_reverse(explode("\n", $recortada));
    foreach ($lineas as $linea) {
        $linea = trim($linea);
        if ($linea !== '' && str_starts_with($linea, '{')) {
            $cand = json_decode($linea, true);
            if (is_array($cand) && array_key_exists('exito', $cand)) {
                return $cand;
            }
        }
    }

    return null;
}

/**
 * Ejecuta la revisión de stock del almacén correspondiente antes de exportar,
 * reutilizando exactamente la misma lógica, candado de concurrencia y logs
 * de bin/procesar_alertas.php.
 *
 * @return array{en_curso: bool, estado_correo: string, correo_estado_mensaje: string, texto_metadato: string}
 */
function revisarStockAntesDeExportar(string $raizProyecto, string $almCodigo): array
{
    $scriptProcesar = $raizProyecto . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'procesar_alertas.php';
    if (!is_file($scriptProcesar)) {
        throw new RuntimeException('No se encontró el script de procesamiento de alertas.');
    }

    if (!defined('PROCESAR_ALERTAS_EMBEBIDO')) {
        define('PROCESAR_ALERTAS_EMBEBIDO', true);
    }

    $datosProceso = null;
    $enCurso = false;
    $maxIntentos = 3;

    for ($intento = 1; $intento <= $maxIntentos; $intento++) {
        $argv = ['procesar_alertas.php', '--json', "--almacen={$almCodigo}"];

        ob_start();
        try {
            require $scriptProcesar;
        } finally {
            $salida = (string) ob_get_clean();
        }

        $datosProceso = decodificarSalidaRevisionExcel($salida);
        $enCurso = ($datosProceso !== null && !empty($datosProceso['en_curso']))
            || strpos($salida, 'AVISO: Ya existe otro proceso de alertas en ejecución') !== false;

        if (!$enCurso) {
            break;
        }

        if ($intento < $maxIntentos) {
            usleep(1000000);
        }
    }

    $horaRevision = date('d/m/Y H:i:s');

    if ($enCurso) {
        return [
            'en_curso' => true,
            'estado_correo' => 'en_curso',
            'correo_estado_mensaje' => 'Había una revisión de stock en curso; se exportó con los datos más recientes disponibles.',
            'texto_metadato' => "Otra revisión estaba en ejecución al exportar ({$horaRevision})",
        ];
    }

    $correosEnviados = (int) ($datosProceso['correos_enviados'] ?? 0);
    $correosFallidos = (int) ($datosProceso['correos_fallidos'] ?? 0);
    $erroresBanderas = (int) ($datosProceso['errores_actualizacion_banderas'] ?? 0);

    if ($correosFallidos > 0) {
        return [
            'en_curso' => false,
            'estado_correo' => 'error',
            'correo_estado_mensaje' => 'El stock se revisó, pero hubo un error al enviar el correo de notificación.',
            'texto_metadato' => "Stock revisado antes de exportar ({$horaRevision}) - Error al enviar correo de alerta",
        ];
    }

    if ($correosEnviados > 0 && $erroresBanderas > 0) {
        return [
            'en_curso' => false,
            'estado_correo' => 'error',
            'correo_estado_mensaje' => 'El stock se revisó, pero hubo un error al actualizar el estado de la notificación.',
            'texto_metadato' => "Stock revisado antes de exportar ({$horaRevision}) - Error al actualizar bandera de correo",
        ];
    }

    if ($correosEnviados > 0) {
        return [
            'en_curso' => false,
            'estado_correo' => 'enviado',
            'correo_estado_mensaje' => 'Se envió el correo de notificación de alertas pendientes.',
            'texto_metadato' => "Stock revisado antes de exportar ({$horaRevision}) - Correo de alerta enviado",
        ];
    }

    return [
        'en_curso' => false,
        'estado_correo' => 'ninguno',
        'correo_estado_mensaje' => '',
        'texto_metadato' => "Stock revisado antes de exportar ({$horaRevision})",
    ];
}

$conexion = null;

try {
    // 1. Validar token CSRF
    validarTokenCsrf();

    // 2. Validar almacén solicitado
    $almacenParam = isset($_POST['almacen']) && trim((string) $_POST['almacen']) !== ''
        ? trim((string) $_POST['almacen'])
        : null;

    if (!$esAdminGlobal) {
        if ($almacenParam !== null && $almacenParam !== $almActivo) {
            throw new RuntimeException('No tiene autorización para exportar los datos de otro almacén.');
        }
        $almacenAExportar = $almActivo;
    } else {
        if ($almacenParam !== null) {
            if (!esAlmacenSoportado($almacenParam)) {
                throw new RuntimeException('Almacén especificado no válido.');
            }
            $almacenAExportar = $almacenParam;
        } else {
            $almacenAExportar = $almActivo;
        }
    }

    // 3. Capturar todos los filtros y ordenamiento activos de index.php
    $filtroDisponible = isset($_POST['disponible']) && in_array((string) $_POST['disponible'], ['0', '1'], true)
        ? (string) $_POST['disponible']
        : '';

    $filtroStock = isset($_POST['stock']) && in_array((string) $_POST['stock'], ['0', '1'], true)
        ? (string) $_POST['stock']
        : '';

    $filtroCorreo = isset($_POST['correo']) && in_array((string) $_POST['correo'], ['0', '1'], true)
        ? (string) $_POST['correo']
        : '';

    $filtroCatalogo = isset($_POST['catalogo']) && $_POST['catalogo'] === 'no_encontrado'
        ? 'no_encontrado'
        : '';

    $filtroGrupoRaw = isset($_POST['grupo']) ? trim((string) $_POST['grupo']) : '';
    $filtroGrupo = (in_array($filtroGrupoRaw, ['sin_grupo', 'solo_grupos'], true) || ($filtroGrupoRaw !== '' && ctype_digit($filtroGrupoRaw) && (int) $filtroGrupoRaw > 0))
        ? $filtroGrupoRaw
        : '';
    $filtroPendientes = (isset($_POST['pendientes']) && (string) $_POST['pendientes'] === '1')
        ? '1'
        : '';
    $filtroCategoria = isset($_POST['categoria']) ? trim((string) $_POST['categoria']) : '';
    $filtroFamilia = isset($_POST['familia']) ? trim((string) $_POST['familia']) : '';
    $filtroTfa = isset($_POST['tfa']) ? trim((string) $_POST['tfa']) : '';

    $ordenesValidos = ['stock_desc', 'stock_asc', 'minimo_desc', 'minimo_asc', 'costo_desc', 'costo_asc'];
    $orden = isset($_POST['orden']) && in_array((string) $_POST['orden'], $ordenesValidos, true)
        ? (string) $_POST['orden']
        : '';

    $busqueda = substr(trim((string) ($_POST['q'] ?? '')), 0, 50);

    $filtros = [
        'disponible' => $filtroDisponible,
        'catalogo' => $filtroCatalogo,
        'stock' => $filtroStock,
        'correo' => $filtroCorreo,
        'grupo' => $filtroGrupo,
        'pendientes' => $filtroPendientes,
        'categoria' => $filtroCategoria,
        'familia' => $filtroFamilia,
        'tfa' => $filtroTfa,
        'busqueda' => $busqueda,
    ];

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
    header('Location: index.php');
    exit;
} finally {
    if ($conexion !== null && $conexion !== false) {
        sqlsrv_close($conexion);
    }
}
