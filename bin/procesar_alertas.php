<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\Modules\Almacenes\Service\EmailService;
use Manue\SistemaNotificaciones\Modules\Almacenes\Service\StockAlertService;
use Manue\SistemaNotificaciones\Modules\Almacenes\Service\StockNotificationService;
use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\StockRepository;

$raizProyecto = dirname(__DIR__);
require_once $raizProyecto . '/config/bootstrap.php';

// Argumentos de consola:
// --simular : no actualiza BD ni envía correos
// --detalle : fuerza mostrar el desglose de todos los artículos aunque no haya alertas
// --almacen=XXX : procesa únicamente el almacén indicado (ej: 003 o 001)
// --json : imprime un resumen JSON estructurado por stdout
$modoSimulacion = in_array('--simular', $argv ?? [], true);
$mostrarDetalleCompleto = in_array('--detalle', $argv ?? [], true);
$formatoJson = in_array('--json', $argv ?? [], true);

$almacenFiltro = null;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--almacen=')) {
        $candAlm = trim(substr($arg, 10));
        if (function_exists('esAlmacenSoportado') && !esAlmacenSoportado($candAlm)) {
            if (defined('PROCESAR_ALERTAS_EMBEBIDO')) {
                throw new RuntimeException("El almacén '{$candAlm}' no está soportado en la configuración.");
            }
            $fechaHora = date('d/m/Y H:i:s');
            fwrite(STDERR, "[{$fechaHora}] ERROR: El almacén '{$candAlm}' no está soportado en la configuración." . PHP_EOL);
            exit(1);
        }
        $almacenFiltro = $candAlm;
    }
}

// -----------------------------------------------------------------------------
// Control de Concurrencia (Mutex): Asegura que solo un proceso corra a la vez
// -----------------------------------------------------------------------------
$lockDir = $raizProyecto . DIRECTORY_SEPARATOR . 'logs';
if (!is_dir($lockDir)) {
    @mkdir($lockDir, 0777, true);
}
$lockFilePath = $lockDir . DIRECTORY_SEPARATOR . 'alerta_proceso.lock';
$lockHandle = fopen($lockFilePath, 'c+');

if (!$lockHandle || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    $fechaHora = date('d/m/Y H:i:s');
    if ($formatoJson) {
        echo json_encode([
            'exito' => true,
            'en_curso' => true,
        ], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    } else {
        echo "[{$fechaHora}] AVISO: Ya existe otro proceso de alertas en ejecución. Se omite esta ejecución para evitar duplicados." . PHP_EOL;
    }
    if ($lockHandle) {
        fclose($lockHandle);
    }
    if (defined('PROCESAR_ALERTAS_EMBEBIDO')) {
        return;
    }
    exit(0);
}

// Registrar PID y momento de inicio en el archivo de bloqueo
@ftruncate($lockHandle, 0);
@fwrite($lockHandle, "PID: " . getmypid() . " | Inicio: " . date('Y-m-d H:i:s') . PHP_EOL);
@fflush($lockHandle);

if (!function_exists('registrarLogAlmacen')) {
    /**
     * Registra una entrada en el log según la estructura jerárquica:
     * logs/<base_de_datos>/<almacen>/<YYYY-MM>/procesamiento_<YYYY-MM-DD>.log
     */
    function registrarLogAlmacen(
        string $raizProyecto,
        string $dbNombre,
        string $almCodigo,
        string $contenido
    ): void {
        $contenido = trim($contenido);
        if ($contenido === '') {
            return;
        }

        $dbSegura = preg_replace('/[^A-Za-z0-9_]/', '', trim($dbNombre)) ?: 'DEFAULT';
        $almSeguro = preg_replace('/[^A-Za-z0-9_]/', '', trim($almCodigo)) ?: 'SIN_ALMACEN';

        $fecha = date('Y-m-d');
        $anioMes = date('Y-m');
        $dirLog = $raizProyecto
            . DIRECTORY_SEPARATOR . 'logs'
            . DIRECTORY_SEPARATOR . $dbSegura
            . DIRECTORY_SEPARATOR . $almSeguro
            . DIRECTORY_SEPARATOR . $anioMes;

        if (!is_dir($dirLog)) {
            @mkdir($dirLog, 0777, true);
        }

        $archivoLog = $dirLog . DIRECTORY_SEPARATOR . "procesamiento_{$fecha}.log";
        @file_put_contents(
            $archivoLog,
            $contenido . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
    }
}

if (!function_exists('formatearSalidaAlmacen')) {
    /**
     * Formatea la salida de un almacén para el log y consola.
     */
    function formatearSalidaAlmacen(
    string $almCodigo,
    array $articulos,
    bool $modoSimulacion,
    bool $mostrarDetalleCompleto,
    string $fechaHora,
    string $dbNombre = '',
    array $desglosePorCategoria = [],
    array $almacenesConsulta = [],
    array $articulosNuevos = [],
    array $estadoNuevos = []
): string {
    $total = count($articulos);
    $articulosEnAlerta = array_filter(
        $articulos,
        fn(array $a): bool => ($a['estado'] ?? '') === 'ALERTA'
    );
    $cantidadAlertasActivas = count($articulosEnAlerta);

    $articulosPendientes = count(array_filter($articulos, fn($a) => !empty($a['correo_pendiente'])));
    $correosEnviados = count(array_filter($articulos, fn($a) => !empty($a['correo_enviado'])));
    $fallidos = count(array_filter($articulos, fn($a) => !empty($a['error_correo'])));
    $erroresBanderas = count(array_filter($articulos, fn($a) => !empty($a['error_actualizacion_bandera'])));
    $cantNuevosPendientes = count($articulosNuevos);

    $prefijoModo = $modoSimulacion ? '[SIMULACION] ' : '';
    $nombreAlmacen = function_exists('getNombreAlmacen')
        ? getNombreAlmacen($almCodigo)
        : "Almacén {$almCodigo}";
    $etiquetaAlmacenes = function_exists('getEtiquetaAlmacenes')
        ? getEtiquetaAlmacenes($almCodigo)
        : $almCodigo;
    $esPorCategoria = function_exists('esMonitoreoPorCategoria') && esMonitoreoPorCategoria($almCodigo);
    $itemPlural = $esPorCategoria ? 'categorias' : 'articulos';
    $itemPluralCap = $esPorCategoria ? 'Categorias' : 'Articulos';
    $itemSingularCap = $esPorCategoria ? 'Categoria' : 'Articulo';
    $msgCero = $esPorCategoria ? 'OK: 0 categorias configuradas. Sin alertas.' : 'OK: 0 articulos configurados. Sin alertas.';

    $requiereDetalle =
        $articulosPendientes > 0
        || $correosEnviados > 0
        || $fallidos > 0
        || $erroresBanderas > 0
        || $cantNuevosPendientes > 0;

    if (!$requiereDetalle && !$mostrarDetalleCompleto) {
        if ($total === 0) {
            return "[{$fechaHora}] {$prefijoModo}[{$etiquetaAlmacenes} - {$nombreAlmacen}] {$msgCero}";
        }
        if ($cantidadAlertasActivas > 0) {
            return "[{$fechaHora}] {$prefijoModo}[{$etiquetaAlmacenes} - {$nombreAlmacen}] "
                . "{$total} {$itemPlural} revisados. Alertas activas: {$cantidadAlertasActivas}. "
                . "Sin nuevos correos pendientes.";
        }
        return "[{$fechaHora}] {$prefijoModo}[{$etiquetaAlmacenes} - {$nombreAlmacen}] "
            . "OK: {$total} {$itemPlural} revisados. Stock suficiente. Sin alertas.";
    }

    $lineas = [];
    $lineas[] = "";
    $lineas[] = "========================================";
    $lineas[] = " SISTEMA DE ALERTAS - " . strtoupper($nombreAlmacen) . " ({$etiquetaAlmacenes})";
    $lineas[] = "========================================";
    if ($dbNombre !== '') {
        $lineas[] = "Base de datos: {$dbNombre}";
    }
    $lineas[] = "Fecha: {$fechaHora}";
    $lineas[] = "Modo: " . ($modoSimulacion ? "SIMULACION" : "PRODUCCION");
    $lineas[] = "{$itemPluralCap} procesados: {$total}";
    $lineas[] = "Alertas activas: {$cantidadAlertasActivas}";
    if ($esPorCategoria || $cantNuevosPendientes > 0) {
        $lineas[] = "Articulos nuevos detectados (pendientes): {$cantNuevosPendientes}";
    }
    $lineas[] = "{$itemPluralCap} que requerian notificacion: {$articulosPendientes}";
    $lineas[] = "Correos enviados: {$correosEnviados}";
    $lineas[] = "Correos fallidos: {$fallidos}";
    $lineas[] = "Errores al actualizar banderas: {$erroresBanderas}";
    $lineas[] = "----------------------------------------";

    foreach ($articulos as $articulo) {
        $errorCorreo = $articulo['error_correo'] ?? null;
        $errorBandera = $articulo['error_actualizacion_bandera'] ?? null;

        $esCritico =
            ($articulo['estado'] === 'ALERTA')
            || !empty($articulo['correo_enviado'])
            || ($errorCorreo !== null)
            || ($errorBandera !== null)
            || !empty($articulo['correo_pendiente']);

        if ($esCritico || $mostrarDetalleCompleto) {
            $esGrupoItem = (($articulo['modo_monitoreo'] ?? '') === 'grupo') || !empty($articulo['id_grupo']);
            $umeItem = trim((string) ($articulo['unidad_medida'] ?? ''));

            if ($esGrupoItem) {
                $nombreGrp = trim((string) ($articulo['grupo_nombre'] ?? $articulo['descripcion'] ?? ''));
                $catsGrupo = is_array($articulo['categorias'] ?? null) ? $articulo['categorias'] : [];
                $lineas[] = "Grupo: " . $nombreGrp;
                $lineas[] = "Categorias asignadas: " . count($catsGrupo);
                $lineas[] = "Articulos incluidos en grupo: " . (int) ($articulo['cant_articulos'] ?? 0);
            } else {
                $lineas[] = "{$itemSingularCap}: " . $articulo['art_codigo'] . " - " . $articulo['descripcion'];
                if ($esPorCategoria) {
                    $lineas[] = "Articulos incluidos: " . (int) ($articulo['cant_articulos'] ?? 0);
                }
            }

            $lineas[] = "Almacen: " . $articulo['alm_codigo'] . " - " . $nombreAlmacen;
            $lineas[] = ($esGrupoItem ? "Stock actual del grupo: " : "Stock actual: ") . number_format((float) $articulo['stock_actual'], 0, '.', ',') . ($umeItem !== '' ? " {$umeItem}" : '');
            $lineas[] = "Stock minimo: " . number_format((float) $articulo['stock_minimo'], 0, '.', ',') . ($umeItem !== '' ? " {$umeItem}" : '');
            $lineas[] = "Estado: " . $articulo['estado'];

            if ($errorCorreo !== null) {
                $lineas[] = "Correo: ERROR: " . $errorCorreo;
            } elseif ($errorBandera !== null) {
                $lineas[] = "Correo: ENVIADO, PERO NO SE ACTUALIZO SQL SERVER: " . $errorBandera;
            } elseif (!empty($articulo['correo_enviado'])) {
                $lineas[] = "Correo: INCLUIDO EN EL CORREO AGRUPADO";
            } elseif (!empty($articulo['correo_pendiente'])) {
                $lineas[] = "Correo: PENDIENTE";
            } else {
                $lineas[] = "Correo: SIN NUEVA NOTIFICACION";
            }

            // Si es un grupo, detallar sus categorias asignadas y los articulos por categoria
            if ($esGrupoItem && !empty($articulo['categorias'])) {
                $lineas[] = "Detalle de categorias y articulos del grupo:";
                foreach ($articulo['categorias'] as $catG) {
                    $cCod = trim((string) ($catG['lin_codigo'] ?? ''));
                    $cNom = trim((string) ($catG['nombre'] ?? ''));
                    $cUme = trim((string) ($catG['unidad_medida'] ?? ''));
                    $cStock = (float) ($catG['stock_actual'] ?? 0.0);
                    $cCant = (int) ($catG['cant_articulos'] ?? 0);
                    $lineas[] = sprintf(
                        "  * Categoria [%s] %s | Stock: %s%s | Articulos: %d",
                        $cCod,
                        $cNom,
                        number_format($cStock, 0, '.', ','),
                        $cUme !== '' ? " {$cUme}" : '',
                        $cCant
                    );

                    $artsCat = $desglosePorCategoria[$cCod] ?? [];
                    if (empty($artsCat)) {
                        $lineas[] = "      (Sin articulos con movimientos registrados)";
                    } else {
                        foreach ($artsCat as $artCat) {
                            $aCod = trim((string) ($artCat['art_codigo'] ?? ''));
                            $aNom = trim((string) ($artCat['art_nombre'] ?? ''));
                            $aUme = trim((string) ($artCat['unidad_medida'] ?? ''));
                            $aTotal = (float) ($artCat['stock_actual'] ?? 0.0);
                            $stockAlmPartes = [];
                            if (!empty($almacenesConsulta) && is_array($artCat['stock_por_almacen'] ?? null)) {
                                foreach ($almacenesConsulta as $codAlmDet) {
                                    $vAlm = (float) ($artCat['stock_por_almacen'][$codAlmDet] ?? 0.0);
                                    $stockAlmPartes[] = "{$codAlmDet}: " . number_format($vAlm, 0, '.', ',');
                                }
                            }
                            $sufijoAlms = !empty($stockAlmPartes) ? ' | ' . implode(', ', $stockAlmPartes) : '';
                            $lineas[] = sprintf(
                                "      - [%s] %s%s | Total: %s%s",
                                $aCod,
                                $aNom,
                                $sufijoAlms,
                                number_format($aTotal, 0, '.', ','),
                                $aUme !== '' ? " {$aUme}" : ''
                            );
                        }
                    }
                }
            }

            $lineas[] = "----------------------------------------";
        }
    }

    if ($cantNuevosPendientes > 0) {
        $lineas[] = "";
        $lineas[] = "========================================";
        $lineas[] = " ARTICULOS NUEVOS DETECTADOS (PENDIENTES DE REVISION): {$cantNuevosPendientes}";
        if ($modoSimulacion) {
            $lineas[] = " Estado notificacion nuevos: SIMULACION (NO PERSISTIDO NI ENVIADO)";
        } elseif (!empty($estadoNuevos['error'])) {
            $lineas[] = " Estado notificacion nuevos: ERROR - " . $estadoNuevos['error'];
        } elseif (!empty($estadoNuevos['enviado'])) {
            $lineas[] = " Estado notificacion nuevos: NOTIFICADO (" . (int) ($estadoNuevos['notificados'] ?? $cantNuevosPendientes) . ")";
        } else {
            $lineas[] = " Estado notificacion nuevos: PENDIENTE DE REVISION";
        }
        $lineas[] = " Nota: No suman al stock de la categoria/grupo hasta su aprobacion en web.";
        $lineas[] = "----------------------------------------";

        foreach ($articulosNuevos as $artNuevo) {
            $gNom = trim((string) ($artNuevo['grupo_nombre'] ?? ''));
            $lCod = trim((string) ($artNuevo['lin_codigo'] ?? ''));
            $lNom = trim((string) ($artNuevo['lin_nombre'] ?? ''));
            $aCod = trim((string) ($artNuevo['art_codigo'] ?? ''));
            $aNom = trim((string) ($artNuevo['art_nombre'] ?? ''));
            $aUme = trim((string) ($artNuevo['unidad_medida'] ?? ''));
            $aTot = (float) ($artNuevo['stock_actual'] ?? 0.0);
            $fDet = trim((string) ($artNuevo['fecha_deteccion'] ?? ''));

            $stockAlmPartes = [];
            if (!empty($almacenesConsulta) && is_array($artNuevo['stock_por_almacen'] ?? null)) {
                foreach ($almacenesConsulta as $codAlmDet) {
                    $vAlm = (float) ($artNuevo['stock_por_almacen'][$codAlmDet] ?? 0.0);
                    $stockAlmPartes[] = "{$codAlmDet}: " . number_format($vAlm, 0, '.', ',');
                }
            }
            $sufijoAlms = !empty($stockAlmPartes) ? ' | ' . implode(', ', $stockAlmPartes) : '';

            $lineas[] = sprintf(
                "  * [%s] %s | Grupo: %s | Cat: %s (%s)%s | Total: %s%s%s",
                $aCod,
                $aNom,
                $gNom !== '' ? $gNom : '-',
                $lNom,
                $lCod,
                $sufijoAlms,
                number_format($aTot, 0, '.', ','),
                $aUme !== '' ? " {$aUme}" : '',
                $fDet !== '' ? " | Detectado: {$fDet}" : ''
            );
        }
        $lineas[] = "========================================";
    }

    return implode(PHP_EOL, $lineas);
    }
}

$conexion = null;

try {

    // 1. Conexión con SQL Server.
    $conexion = getSqlServerConn();

    // 2. Crear el repositorio.
    $repository = new StockRepository($conexion);

    // 3. Crear los servicios.
    $stockAlertService = new StockAlertService($repository);
    $emailService = new EmailService();

    // 4. Crear el servicio coordinador.
    $notificationService = new StockNotificationService(
        $stockAlertService,
        $emailService,
        $repository
    );

    // 5. Ejecutar el procesamiento.
    $resultado = $notificationService->ejecutar($modoSimulacion, $almacenFiltro);

    $fechaHora = date('d/m/Y H:i:s');

    // Agrupar los resultados por almacén, inicializando todos los soportados para que
    // cada almacén configurado tenga su seguimiento y carpeta de logs propia aunque no tenga artículos aún.
    $porAlmacen = [];
    if ($almacenFiltro !== null) {
        $porAlmacen[$almacenFiltro] = [];
    } elseif (function_exists('getAlmacenesSoportados')) {
        foreach (array_keys(getAlmacenesSoportados()) as $codAlm) {
            $porAlmacen[$codAlm] = [];
        }
    }

    foreach ($resultado['resultados'] as $art) {
        $alm = trim((string) ($art['alm_codigo'] ?? ''));
        if ($alm !== '') {
            $porAlmacen[$alm][] = $art;
        }
    }

    $nuevosPorAlmacen = is_array($resultado['articulos_nuevos_por_almacen'] ?? null)
        ? $resultado['articulos_nuevos_por_almacen']
        : [];
    $estadoNuevosPorAlmacen = is_array($resultado['estado_nuevos_por_almacen'] ?? null)
        ? $resultado['estado_nuevos_por_almacen']
        : [];
    foreach (array_keys($nuevosPorAlmacen) as $almNuevoKey) {
        if (!isset($porAlmacen[$almNuevoKey])) {
            $porAlmacen[$almNuevoKey] = [];
        }
    }

    $dbActual = function_exists('getDatabaseName') ? getDatabaseName() : 'DEFAULT';
    $salidasFormateadas = [];

    foreach ($porAlmacen as $almCodigo => $articulosAlm) {
        $desgloseLog = [];
        $almacenesConsultaLog = function_exists('getAlmacenesConsulta')
            ? getAlmacenesConsulta($almCodigo)
            : [$almCodigo];

        $esCatAlm = function_exists('esMonitoreoPorCategoria') && esMonitoreoPorCategoria($almCodigo);
        if ($esCatAlm && !empty($articulosAlm)) {
            $codigosCatsLog = [];
            $empParaLog = '';
            foreach ($articulosAlm as $itemAlm) {
                $esGrupoItemLog = (($itemAlm['modo_monitoreo'] ?? '') === 'grupo') || !empty($itemAlm['id_grupo']);
                if (!$esGrupoItemLog || empty($itemAlm['categorias_codigos'])) {
                    continue;
                }
                $empParaLog = trim((string) ($itemAlm['emp_codigo'] ?? $empParaLog));
                foreach ($itemAlm['categorias_codigos'] as $cCodLog) {
                    $cCodLimpio = trim((string) $cCodLog);
                    if ($cCodLimpio !== '') {
                        $codigosCatsLog[$cCodLimpio] = $cCodLimpio;
                    }
                }
            }

            if (!empty($codigosCatsLog)) {
                $empConsulta = $empParaLog !== '' ? $empParaLog : (function_exists('getEmpresaDefecto') ? getEmpresaDefecto() : '001');
                try {
                    $desgloseLog = $repository->listarArticulosPorCategorias(
                        $empConsulta,
                        $almCodigo,
                        array_values($codigosCatsLog),
                        true
                    );
                } catch (Throwable) {
                    $desgloseLog = [];
                }
            }
        }

        $articulosNuevosAlm = is_array($nuevosPorAlmacen[$almCodigo] ?? null)
            ? $nuevosPorAlmacen[$almCodigo]
            : [];
        $estadoNuevosAlm = is_array($estadoNuevosPorAlmacen[$almCodigo] ?? null)
            ? $estadoNuevosPorAlmacen[$almCodigo]
            : [];

        $textoAlmacen = formatearSalidaAlmacen(
            $almCodigo,
            $articulosAlm,
            $modoSimulacion,
            $mostrarDetalleCompleto,
            $fechaHora,
            $dbActual,
            $desgloseLog,
            $almacenesConsultaLog,
            $articulosNuevosAlm,
            $estadoNuevosAlm
        );

        // Guardar en el log correspondiente a esta base de datos y almacén:
        // logs/<base_de_datos>/<almacen>/<YYYY-MM>/procesamiento_<YYYY-MM-DD>.log
        if (!$modoSimulacion) {
            registrarLogAlmacen($raizProyecto, $dbActual, $almCodigo, $textoAlmacen);
        }

        $salidasFormateadas[] = $textoAlmacen;
    }

    // Salida por consola / stdout (capturada por cron o ejecución manual)
    if ($formatoJson) {
        echo json_encode([
            'exito' => true,
            'en_curso' => false,
            'correos_enviados' => (int) ($resultado['correos_enviados'] ?? 0),
            'correos_fallidos' => (int) ($resultado['correos_fallidos'] ?? 0),
            'errores_actualizacion_banderas' => (int) ($resultado['errores_actualizacion_banderas'] ?? 0),
            'articulos_nuevos_pendientes' => (int) ($resultado['articulos_nuevos_pendientes'] ?? 0),
            'articulos_nuevos_notificados' => (int) ($resultado['articulos_nuevos_notificados'] ?? 0),
        ], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    } else {
        echo implode(PHP_EOL, $salidasFormateadas) . PHP_EOL;
    }

} catch (Throwable $e) {
    if (defined('PROCESAR_ALERTAS_EMBEBIDO')) {
        throw $e;
    }

    $fechaHora = date('d/m/Y H:i:s');
    fwrite(
        STDERR,
        "[{$fechaHora}] ERROR CRITICO: " . $e->getMessage() . PHP_EOL
    );

    exit(1);

} finally {

    if ($conexion !== null && $conexion !== false) {
        sqlsrv_close($conexion);
    }

    // Liberar candado de ejecución única
    if (isset($lockHandle) && is_resource($lockHandle)) {
        @flock($lockHandle, LOCK_UN);
        @fclose($lockHandle);
    }
}
