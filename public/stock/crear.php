<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\Stock\Repository\StockRepository;

require_once dirname(__DIR__) . '/core/seguridad.php';

// Validar autorización y obtener el almacén activo
$almCodigo = requerirAlmacenAutorizado($_GET['alm'] ?? null);
$almNombre = getNombreAlmacen($almCodigo);
$empCodigo = getEmpresaDefecto();
$esPorCategoria = esMonitoreoPorCategoria($almCodigo);
$maxLenCodigo = $esPorCategoria ? 3 : 30;

$artCodigo = '';
$artNombre = '';
$stockMinimo = '';
$categoria = '';
$famNombre = '';
$tfaNombre = '';
$disponible = 1;
$idGrupo = null;
$listaGrupos = [];

$error = null;
$guardado = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $conexion = null;

    try {

        // 1. Validar seguridad.
        validarTokenCsrf();

        // 2. Recibir los datos editables.
        $artCodigo = trim($_POST['art_codigo'] ?? '');
        $stockMinimo = str_replace(',', '', trim($_POST['stock_minimo'] ?? ''));
        $categoria = trim($_POST['categoria'] ?? '');
        $famNombre = trim($_POST['fam_nombre'] ?? '');
        $tfaNombre = trim($_POST['tfa_nombre'] ?? '');
        $disponible = isset($_POST['disponible']) && (string)$_POST['disponible'] === '0' ? 0 : 1;
        $idGrupoRaw = ($esPorCategoria && isset($_POST['id_grupo'])) ? trim((string) $_POST['id_grupo']) : '';
        $idGrupo = ($idGrupoRaw !== '' && ctype_digit($idGrupoRaw) && (int) $idGrupoRaw > 0) ? (int) $idGrupoRaw : null;

        if ($esPorCategoria && $idGrupo !== null && $stockMinimo === '') {
            $stockMinimo = '0';
        }

        // 3. Validar campos.
        validarCamposConfiguracionPost($artCodigo, $stockMinimo, $esPorCategoria);

        // 4. Conectar con SQL Server.
        $conexion = getSqlServerConn();
        $repositorio = new StockRepository($conexion);

        // 4.1 Consultar nombre del artículo o categoría en el catálogo maestro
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

        // 5. Comprobar si ya existe en la base de datos (incluso si fue borrado lógicamente)
        $disponibleExistente = $repositorio->obtenerDisponibleConfiguracion(
            $empCodigo,
            $almCodigo,
            $artCodigo
        );

        if ($disponibleExistente !== null) {
            if ($disponibleExistente === 1) {
                throw new RuntimeException(
                    $esPorCategoria
                        ? "La categoría {$artCodigo} ({$artNombre}) ya tiene una configuración activa para la empresa 001 y el almacén {$almCodigo} ({$almNombre})."
                        : "El artículo {$artCodigo} ({$artNombre}) ya tiene una configuración activa para la empresa 001 y el almacén {$almCodigo} ({$almNombre})."
                );
            }

            // Si existía con borrado lógico (disponible = 0), se actualiza/reactiva con el estado seleccionado
            $repositorio->actualizarStockYDisponible(
                $empCodigo,
                $artCodigo,
                $almCodigo,
                $stockMinimo,
                $disponible
            );

        } else {

            // 6. Nuevo registro con disponibilidad seleccionada
            $repositorio->insertarConfiguracion(
                $empCodigo,
                $artCodigo,
                $almCodigo,
                $stockMinimo,
                $disponible
            );
        }

        if ($esPorCategoria && $idGrupo !== null) {
            $repositorio->asignarCategoriaAGrupo($empCodigo, $artCodigo, $almCodigo, $idGrupo);
        }

        if (
            $esPorCategoria
            && $repositorio->tieneTablaCategoriaArticulo()
            && (string) ($_POST['articulos_seleccion_enviada'] ?? '0') === '1'
        ) {
            $itemsSel = parsearSeleccionArticulosPost((string) ($_POST['articulos_seleccion_json'] ?? '[]'), $artCodigo);
            if (!empty($itemsSel)) {
                $repositorio->guardarSeleccionArticulosCategoria($empCodigo, $almCodigo, $itemsSel);
            }
        }

        $guardado = true;

    } catch (Throwable $e) {

        $error = $e->getMessage();

    } finally {

        if ($conexion !== null && $conexion !== false) {
            sqlsrv_close($conexion);
        }
    }

    if ($guardado) {
        $urlDestino = urlPublic('index.php?ok=creado&art=' . urlencode($artCodigo) . ($artNombre !== '' ? '&nom=' . urlencode($artNombre) : ''));
        header('Location: ' . $urlDestino);
        exit;
    }
}

if ($esPorCategoria) {
    $connGrupos = null;
    try {
        $connGrupos = getSqlServerConn();
        $listaGrupos = (new StockRepository($connGrupos))->listarGrupos($empCodigo, $almCodigo);
    } catch (Throwable) {
        $listaGrupos = [];
    } finally {
        if ($connGrupos !== null && $connGrupos !== false) {
            sqlsrv_close($connGrupos);
        }
    }
}

$nombreBD = getDatabaseName();
$tituloPagina = 'Nuevo registro de stock';
$jsHeadAdicionales = ['js/stock/catalogo-modal.js', 'js/stock/formulario-articulo.js'];
require dirname(__DIR__) . '/includes/layout_head.php';
?>
<main class="contenedor contenedor-formulario">
    <?php
    $tituloEncabezado = 'Nuevo registro - ' . $almNombre;
    $accionesEncabezadoHtml = '<a href="' . h(urlPublic('index.php')) . '" class="btn btn-secundario">← Volver</a>';
    require dirname(__DIR__) . '/includes/encabezado_usuario.php';
    ?>

    <form method="POST" class="formulario">
        <!-- Token CSRF -->
        <input
            type="hidden"
            name="csrf_token"
            value="<?= h(generarTokenCsrf()) ?>"
        >

        <!-- Artículo o Categoría -->
        <div class="campo">
            <label for="art_codigo">
                <?= $esPorCategoria ? 'Código Categoría' : 'Código Artículo' ?>
            </label>
            <div class="campo-con-boton">
                <input
                    type="text"
                    id="art_codigo"
                    name="art_codigo"
                    maxlength="<?= $maxLenCodigo ?>"
                    required
                    value="<?= h($artCodigo) ?>"
                    autocomplete="off"
                    readonly
                >
                <button
                    type="button"
                    class="btn btn-secundario btn-catalogo"
                    id="btn-catalogo"
                    onclick="abrirModalCatalogo()"
                    title="<?= $esPorCategoria ? 'Buscar categoría en el catálogo' : 'Buscar artículo en el catálogo' ?>"
                >
                    Buscar en catálogo
                </button>
            </div>
            <div id="info_articulo" class="info-articulo"></div>
        </div>

        <?php
        $unidadMedida = '';
        $placeholderStockMinimo = '20';
        $textoBotonGuardar = 'Guardar registro';
        $ocultarClasificacion = $esPorCategoria;
        $mostrarSelectorGrupo = $esPorCategoria;
        require dirname(__DIR__) . '/includes/campos_articulo_form.php';
        ?>
    </form>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    <?php if ($error !== null): ?>
    swalEntendido('error', 'Atención', <?= json_encode($error, JSON_UNESCAPED_UNICODE) ?>);
    <?php endif; ?>

    iniciarFormularioArticulo({
        modo: 'crear',
        almCodigo: <?= json_encode($almCodigo, JSON_UNESCAPED_UNICODE) ?>,
        almEtiqueta: <?= json_encode(getEtiquetaAlmacenes($almCodigo), JSON_UNESCAPED_UNICODE) ?>,
        almNombre: <?= json_encode($almNombre, JSON_UNESCAPED_UNICODE) ?>,
        esPorCategoria: <?= json_encode($esPorCategoria) ?>
    });
});
</script>
</body>
</html>