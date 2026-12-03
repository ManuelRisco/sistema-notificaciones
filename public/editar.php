<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\StockRepository;

require_once __DIR__ . '/seguridad.php';

$raizProyecto = dirname(__DIR__);

// Clave original del registro.
$empOriginal = trim($_GET['emp'] ?? $_POST['emp_original'] ?? '');
$artOriginal = trim($_GET['art'] ?? $_POST['art_original'] ?? '');
$almOriginal = trim($_GET['alm'] ?? $_POST['alm_original'] ?? '');

// Valores editables.
$artCodigo = $artOriginal;
$artNombre = '';
$stockMinimo = '';
$disponible = 1;
$unidadMedida = '';
$categoria = '';
$famNombre = '';
$tfaNombre = '';
$stockActual = null;
$cantArticulos = 0;
$esPorCategoria = false;
$idGrupo = null;
$grupoNombre = '';
$listaGrupos = [];

$error = null;
$registroEncontrado = false;
$actualizado = false;
$sinCambios = false;

$conexion = null;
$esPost = $_SERVER['REQUEST_METHOD'] === 'POST';

try {

    // Validar autorización del usuario para el almacén
    requerirAlmacenAutorizado($almOriginal);
    $almNombre = getNombreAlmacen($almOriginal);
    $esPorCategoria = esMonitoreoPorCategoria($almOriginal);
    $maxLenCodigo = $esPorCategoria ? 3 : 30;

    // 1. Validar identificación original.
    if (
        $empOriginal !== getEmpresaDefecto()
        || !esAlmacenSoportado($almOriginal)
        || $artOriginal === ''
        || strlen($artOriginal) > $maxLenCodigo
    ) {
        throw new RuntimeException(
            'La identificación del registro no es válida.'
        );
    }

    // 2. Conectar con SQL Server.
    $conexion = getSqlServerConn();
    $repositorio = new StockRepository($conexion);
    if ($esPorCategoria) {
        $listaGrupos = $repositorio->listarGrupos($empOriginal, $almOriginal);
    }

    if ($esPost) {

        // 3. Validar protección CSRF.
        validarTokenCsrf();

        // 4. Recuperar los nuevos valores.
        $artCodigo = trim($_POST['art_codigo'] ?? '');
        $stockMinimo = trim($_POST['stock_minimo'] ?? '');
        if (str_starts_with($stockMinimo, '.')) {
            $stockMinimo = '0' . $stockMinimo;
        }
        $disponible = isset($_POST['disponible']) ? (int) $_POST['disponible'] : 1;
        $idGrupoRaw = ($esPorCategoria && isset($_POST['id_grupo'])) ? trim((string) $_POST['id_grupo']) : '';
        $idGrupo = ($idGrupoRaw !== '' && ctype_digit($idGrupoRaw) && (int) $idGrupoRaw > 0) ? (int) $idGrupoRaw : null;
        $categoria = trim($_POST['categoria'] ?? '');
        $famNombre = trim($_POST['fam_nombre'] ?? '');
        $tfaNombre = trim($_POST['tfa_nombre'] ?? '');

        $stockDeshabilitadoPorGrupo = ($esPorCategoria && $idGrupo !== null && $stockMinimo === '');

        // 5. Validar campos obligatorios.
        if ($artCodigo === '' || (!$stockDeshabilitadoPorGrupo && $stockMinimo === '')) {
            throw new RuntimeException(
                $esPorCategoria
                    ? 'El código de categoría y el stock mínimo son obligatorios.'
                    : 'El código de artículo y el stock mínimo son obligatorios.'
            );
        }

        // 6. Validar disponible (solo 0 o 1).
        if (!in_array($disponible, [0, 1], true)) {
            throw new RuntimeException(
                'El valor del campo disponible no es válido.'
            );
        }

        // 7. Validar longitud del código.
        if (strlen($artCodigo) > $maxLenCodigo) {
            throw new RuntimeException(
                $esPorCategoria
                    ? 'El código de categoría admite máximo 3 caracteres.'
                    : 'El código de artículo admite máximo 30 caracteres.'
            );
        }

        // 8. Validar NUMERIC(14,5).
        if (!$stockDeshabilitadoPorGrupo && !preg_match('/^\d{1,9}(?:\.\d{1,5})?$/D', $stockMinimo)) {
            throw new RuntimeException(
                'El stock mínimo debe ser positivo o cero, con máximo 5 decimales.'
            );
        }

        // 9. Recuperar los valores actuales desde SQL Server.
        $registroActual = $repositorio->obtenerConfiguracion(
            $empOriginal,
            $artOriginal,
            $almOriginal
        );

        if ($registroActual === null) {
            throw new RuntimeException(
                'El registro que intentas modificar ya no existe.'
            );
        }

        $artNombre = trim((string) ($registroActual['art_nombre'] ?? ''));
        $unidadMedida = trim((string) ($registroActual['unidad_medida'] ?? ''));
        $stockActual = $registroActual['stock_actual'] !== null ? (float) $registroActual['stock_actual'] : null;
        $cantArticulos = (int) ($registroActual['cant_articulos'] ?? 0);

        // 10. Comparar cambios en código, stock mínimo y disponible.
        $articuloCambio =
            $artCodigo !== trim((string) $registroActual['art_codigo']);

        // Si se modificó el código, consultar el nombre del nuevo elemento
        if ($articuloCambio && $artCodigo !== '') {
            $artNombre = $esPorCategoria
                ? $repositorio->obtenerNombreCategoria($artCodigo)
                : $repositorio->obtenerNombreArticulo($empOriginal, $artCodigo);
        }

        // Validar que exista en el catálogo maestro (mae_linea o mae_articulo)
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
            normalizarStock($stockMinimo)
            !== normalizarStock($registroActual['stock_minimo'])
        );

        $disponibleActual = (int) ($registroActual['disponible'] ?? 1);
        $disponibleCambio = ($disponible !== $disponibleActual);
        $idGrupoActual = isset($registroActual['id_grupo']) && $registroActual['id_grupo'] !== null
            ? (int) $registroActual['id_grupo']
            : null;
        $grupoNombre = trim((string) ($registroActual['grupo_nombre'] ?? ''));
        $grupoCambio = $esPorCategoria && ($idGrupo !== $idGrupoActual);

        // 11. Comprobar si realmente existen modificaciones.
        if (!$articuloCambio && !$stockCambio && !$disponibleCambio && !$grupoCambio) {

            // No ejecutar UPDATE innecesario.
            $sinCambios = true;

        } else {

            // 12. Actualizar si existen cambios.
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
                $repositorio->asignarCategoriaAGrupo(
                    $empOriginal,
                    $artCodigo,
                    $almOriginal,
                    $idGrupo
                );
            }

            $actualizado = true;
        }

    } else {

        // 13. GET: consultar el registro original y su stock físico real en el almacén
        $registro = $repositorio->obtenerConfiguracion(
            $empOriginal,
            $artOriginal,
            $almOriginal
        );

        if ($registro === null) {
            throw new RuntimeException(
                'El registro solicitado no existe.'
            );
        }

        $artCodigo = trim((string) $registro['art_codigo']);
        $artNombre = trim((string) ($registro['art_nombre'] ?? ''));
        $unidadMedida = trim((string) ($registro['unidad_medida'] ?? ''));
        $categoria = trim((string) ($registro['categoria'] ?? ''));
        $famNombre = trim((string) ($registro['fam_nombre'] ?? ''));
        $tfaNombre = trim((string) ($registro['tfa_nombre'] ?? ''));
        $stockActual = $registro['stock_actual'] !== null ? (float) $registro['stock_actual'] : null;
        $cantArticulos = (int) ($registro['cant_articulos'] ?? 0);
        $stockMinimo = normalizarStock($registro['stock_minimo']);
        $disponible = (int) ($registro['disponible'] ?? 1);
        $idGrupo = isset($registro['id_grupo']) && $registro['id_grupo'] !== null ? (int) $registro['id_grupo'] : null;
        $grupoNombre = trim((string) ($registro['grupo_nombre'] ?? ''));
        $registroEncontrado = true;
    }

} catch (Throwable $e) {

    $error = $e->getMessage();

} finally {

    if ($conexion !== null && $conexion !== false) {
        sqlsrv_close($conexion);
    }
}

// Redireccionar si la actualización fue exitosa
if ($actualizado) {
    $urlDestino = 'index.php?ok=editado&art=' . urlencode($artCodigo) . ($artNombre !== '' ? '&nom=' . urlencode($artNombre) : '');
    header('Location: ' . $urlDestino);
    exit;
}

$mostrarFormulario = $registroEncontrado || $esPost;

// Escapar los valores antes de mostrarlos en HTML.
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
    <title>Editar Stock Mínimo</title>
    <script src="<?= h(assetUrl('js/comun.js')) ?>"></script>
    <link rel="stylesheet" href="<?= h(assetUrl('css/estilos.css')) ?>">
    <script src="<?= h(assetUrl('js/sweetalert2.all.min.js')) ?>"></script>
    <script src="<?= h(assetUrl('js/formulario-articulo.js')) ?>"></script>
</head>
<body>
<main class="contenedor contenedor-formulario">
    <?php
    $tituloEncabezado = 'Editar Stock Mínimo - ' . $almNombre;
    $accionesEncabezadoHtml = '<a href="index.php" class="btn btn-secundario">← Volver</a>';
    require __DIR__ . '/includes/encabezado_usuario.php';
    ?>

    <?php if ($mostrarFormulario): ?>
        <form method="POST" class="formulario">
            <!-- Token de seguridad. -->
            <input
                type="hidden"
                name="csrf_token"
                value="<?= h(generarTokenCsrf()) ?>"
            >

            <!-- Identificación original del registro. -->
            <input
                type="hidden"
                name="emp_original"
                value="<?= h($empOriginal) ?>"
            >
            <input
                type="hidden"
                name="art_original"
                value="<?= h($artOriginal) ?>"
            >
            <input
                type="hidden"
                name="alm_original"
                value="<?= h($almOriginal) ?>"
            >

            <!-- Artículo o Categoría editable. -->
            <div class="campo">
                <label for="art_codigo">
                    <?= $esPorCategoria ? 'Código Categoría' : 'Código Artículo' ?>
                </label>
                <input
                    type="text"
                    id="art_codigo"
                    name="art_codigo"
                    maxlength="<?= $esPorCategoria ? 3 : 30 ?>"
                    required
                    value="<?= h($artCodigo) ?>"
                    autocomplete="off"
                    readonly
                >
                <div id="info_articulo" class="info-articulo">
                    <?php if ($artNombre !== ''): ?>
                        <div class="info-articulo-fila">
                            <span class="articulo-nombre-destacado"><?= h($artNombre) ?></span>
                            <span class="articulo-stock-tag">
                                Stock real: <strong><?= h(formatearStockCantidad($stockActual !== null ? (float) $stockActual : null, $unidadMedida)) ?></strong>
                            </span>
                            <?php if ($esPorCategoria): ?>
                                <span class="badge badge-inactivo badge-sm">
                                    <?= (int) $cantArticulos ?> <?= (int) $cantArticulos === 1 ? 'artículo' : 'artículos' ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <span class="badge badge-alerta badge-sm">No encontrado</span>
                        <span class="alerta-articulo-error">
                            <?= $esPorCategoria ? 'Esta categoría no existe en el catálogo maestro (mae_linea).' : 'Este artículo no existe en el catálogo maestro.' ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($esPorCategoria): ?>
            <div class="campo">
                <label for="id_grupo">Grupo (opcional)</label>
                <select id="id_grupo" name="id_grupo">
                    <option value="">Sin grupo (evaluación individual)</option>
                    <?php foreach ($listaGrupos as $grpOpt): ?>
                        <option
                            value="<?= (int) $grpOpt['id_grupo'] ?>"
                            data-stock-minimo="<?= h(normalizarStock($grpOpt['stock_minimo'] ?? 0)) ?>"
                            <?= $idGrupo === (int) $grpOpt['id_grupo'] ? 'selected' : '' ?>
                        >
                            <?= h($grpOpt['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small id="aviso-stock-grupo" style="display:none;margin-top:6px;color:var(--color-texto-muted);">
                    El stock mínimo se controla directamente desde el grupo seleccionado.
                </small>
            </div>
            <?php endif; ?>

            <?php
            $placeholderStockMinimo = '';
            $textoBotonGuardar = 'Guardar cambios';
            $ocultarClasificacion = $esPorCategoria;
            require __DIR__ . '/includes/campos_articulo_form.php';
            ?>
        </form>
    <?php endif; ?>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {

    <?php if ($error !== null): ?>
    swalEntendido('error', 'Atención', <?= json_encode($error, JSON_UNESCAPED_UNICODE) ?>);
    <?php endif; ?>

    <?php if ($sinCambios): ?>
    Swal.fire({
        icon: 'info',
        title: 'Sin cambios',
        text: 'No se realizaron modificaciones en el registro.',
        timer: 3000,
        timerProgressBar: true,
        confirmButtonColor: '#2563eb',
        confirmButtonText: 'Aceptar'
    });
    <?php endif; ?>

    iniciarFormularioArticulo({
        modo: 'editar',
        almCodigo: <?= json_encode($almOriginal, JSON_UNESCAPED_UNICODE) ?>,
        almEtiqueta: <?= json_encode(getEtiquetaAlmacenes($almOriginal), JSON_UNESCAPED_UNICODE) ?>,
        almNombre: <?= json_encode($almNombre, JSON_UNESCAPED_UNICODE) ?>,
        artOriginal: <?= json_encode($artOriginal, JSON_UNESCAPED_UNICODE) ?>,
        artNombre: <?= json_encode($artNombre, JSON_UNESCAPED_UNICODE) ?>,
        esPorCategoria: <?= json_encode($esPorCategoria) ?>
    });

    const selectGrupo = document.getElementById('id_grupo');
    const inputStockMin = document.getElementById('stock_minimo');
    const avisoGrupo = document.getElementById('aviso-stock-grupo');
    if (selectGrupo && inputStockMin) {
        let stockIndividualPrevio = inputStockMin.value;

        function sincronizarEstadoStockPorGrupo() {
            const tieneGrupo = selectGrupo.value !== '';
            if (tieneGrupo) {
                if (!inputStockMin.disabled) {
                    stockIndividualPrevio = inputStockMin.value;
                }
                const opt = selectGrupo.options[selectGrupo.selectedIndex];
                inputStockMin.value = (opt && opt.dataset.stockMinimo) ? opt.dataset.stockMinimo : stockIndividualPrevio;
                inputStockMin.disabled = true;
                inputStockMin.required = false;
                if (avisoGrupo) avisoGrupo.style.display = 'block';
            } else {
                inputStockMin.disabled = false;
                inputStockMin.required = true;
                inputStockMin.value = stockIndividualPrevio;
                if (avisoGrupo) avisoGrupo.style.display = 'none';
            }
        }

        selectGrupo.addEventListener('change', sincronizarEstadoStockPorGrupo);
        sincronizarEstadoStockPorGrupo();
    }
});
</script>
</body>
</html>