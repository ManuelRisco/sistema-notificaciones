<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\Stock\Repository\StockRepository;

require_once dirname(__DIR__) . '/core/seguridad.php';

$conexion = null;
$actualizado = false;
$error = null;
$accion = 'eliminar';

try {

    // Evitar solicitudes GET.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new RuntimeException(
            'Método de solicitud no permitido.'
        );
    }

    // 1. Validar token CSRF.
    validarTokenCsrf();

    // 2. Recuperar la clave primaria y la acción.
    $empCodigo = trim($_POST['emp_codigo'] ?? '');
    $artCodigo = trim($_POST['art_codigo'] ?? '');
    $almCodigo = trim($_POST['alm_codigo'] ?? '');
    $artNombre = trim($_POST['art_nombre'] ?? '');
    $idGrupoRaw = trim((string) ($_POST['id_grupo'] ?? ''));
    $idGrupo = ($idGrupoRaw !== '' && ctype_digit($idGrupoRaw) && (int) $idGrupoRaw > 0) ? (int) $idGrupoRaw : 0;
    $esGrupo = ($idGrupo > 0);
    $accion = trim($_POST['accion'] ?? 'eliminar');

    // 3. Validar los valores y autorización.
    if (
        $empCodigo === ''
        || $artCodigo === ''
        || $almCodigo === ''
        || strlen($empCodigo) > 3
        || strlen($almCodigo) > 3
        || !esAlmacenSoportado($almCodigo)
    ) {
        throw new RuntimeException(
            'La identificación del registro no es válida.'
        );
    }

    $esPorCategoria = esMonitoreoPorCategoria($almCodigo);
    if (!$esGrupo) {
        $maxLenCodigo = $esPorCategoria ? 3 : 30;
        if (strlen($artCodigo) > $maxLenCodigo) {
            throw new RuntimeException(
                'La identificación del registro no es válida.'
            );
        }
    } elseif (!$esPorCategoria) {
        throw new RuntimeException('Los grupos solo están disponibles para Materia Prima.');
    }

    requerirAlmacenAutorizado($almCodigo);

    // 4. Conectar con SQL Server.
    $conexion = getSqlServerConn();
    $repositorio = new StockRepository($conexion);

    $nuevoEstado = ($accion === 'reactivar') ? 1 : 0;

    if ($esGrupo) {
        $filasAfectadas = $repositorio->actualizarDisponibleGrupo(
            $empCodigo,
            $almCodigo,
            $idGrupo,
            $nuevoEstado
        );
        if ($filasAfectadas !== 1) {
            throw new RuntimeException('No se encontró el grupo que intentas modificar.');
        }
    } else {
        // 4.1 Si la acción es reactivar, verificar que el artículo o categoría exista en el catálogo maestro
        if ($accion === 'reactivar') {
            if ($esPorCategoria && !$repositorio->existeCategoria($artCodigo)) {
                throw new RuntimeException(
                    "No se puede reactivar la alerta porque la categoría '{$artCodigo}' no existe en el catálogo maestro (mae_linea). Puede editarla para asignarle una categoría válida."
                );
            }
            if (!$esPorCategoria && !$repositorio->existeArticulo($empCodigo, $artCodigo)) {
                throw new RuntimeException(
                    "No se puede reactivar la alerta porque el artículo '{$artCodigo}' no existe en el catálogo maestro. Puede editarlo para asignarle un código válido."
                );
            }
        }

        $filasAfectadas = $repositorio->actualizarDisponible(
            $empCodigo,
            $artCodigo,
            $almCodigo,
            $nuevoEstado
        );

        if ($filasAfectadas !== 1) {
            throw new RuntimeException(
                'No se encontró el registro que intentas modificar.'
            );
        }

        if ($artNombre === '' && $artCodigo !== '') {
            $artNombre = $esPorCategoria
                ? $repositorio->obtenerNombreCategoria($artCodigo)
                : $repositorio->obtenerNombreArticulo($empCodigo, $artCodigo);
        }
    }

    $actualizado = true;

} catch (Throwable $e) {

    $error = $e->getMessage();

} finally {

    if ($conexion !== null && $conexion !== false) {
        sqlsrv_close($conexion);
    }
}

$esAjax = esSolicitudAjax();

if ($actualizado) {
    $detalleArticulo = $artNombre !== '' ? " ({$artNombre})" : '';
    $etiquetaObjeto = !empty($esGrupo)
        ? 'del grupo'
        : ((!empty($esPorCategoria)) ? 'de la categoría' : 'del artículo');

    if ($esAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'exito' => true,
            'accion' => $accion,
            'art_codigo' => $artCodigo,
            'art_nombre' => $artNombre,
            'mensaje' => ($accion === 'reactivar')
                ? "Configuración {$etiquetaObjeto} {$artCodigo}{$detalleArticulo} reactivada exitosamente."
                : "Configuración {$etiquetaObjeto} {$artCodigo}{$detalleArticulo} desactivada exitosamente."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $paramOk = ($accion === 'reactivar') ? 'reactivado' : 'eliminado';
    $urlRedir = urlPublic("index.php?ok={$paramOk}&art=" . urlencode($artCodigo) . ($artNombre !== '' ? '&nom=' . urlencode($artNombre) : ''));
    header("Location: {$urlRedir}");
    exit;
}

if ($esAjax && $error !== null) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(400);
    echo json_encode([
        'exito' => false,
        'error' => $error
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Si hubo error, mostrarlo
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Error</title>
    <link rel="stylesheet" href="<?= h(assetUrl('css/core/estilos.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/dark/dark-base.css')) ?>">
</head>
<body>
<main class="contenedor">
    <div class="alerta alerta-error">
        <?= htmlspecialchars((string) $error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
    </div>
    <a href="<?= h(urlPublic('index.php')) ?>" class="btn btn-primario">Volver al inicio</a>
</main>
</body>
</html>
