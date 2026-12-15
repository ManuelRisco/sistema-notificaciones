<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/seguridad.php';

// Comprobar que el usuario tenga sesión activa
requerirAutenticacion();

$usuario = obtenerUsuarioAutenticado();
$usrCodigo = (string) ($usuario['usr_codigo'] ?? '');
$empCodigo = (string) ($usuario['emp_codigo'] ?? getEmpresaDefecto());

// Obtener los almacenes autorizados para el usuario en su empresa
$almacenesAutorizados = obtenerAlmacenesAutorizadosUsuario($usrCodigo, $empCodigo);
if (empty($almacenesAutorizados)) {
    $mensajeSinPermiso = 'No tiene autorización para ingresar al módulo de almacenes. Solo el personal encargado puede acceder.';
    if (function_exists('esSolicitudAjax') && esSolicitudAjax()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode([
            'exito' => false,
            'error' => $mensajeSinPermiso,
            'redirigir' => 'modulos',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    renderizarErrorAutorizacion($mensajeSinPermiso);
    exit;
}

$todosSoportados = getAlmacenesSoportados();

// Modo oscuro (cookie compartida entre todas las páginas)
$darkMode = aplicarModoOscuro();

// Obtener la base de datos seleccionada
$nombreBD = getDatabaseName();

$error = null;

// Procesar selección de almacén vía POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        validarTokenCsrf();
        $almSeleccionado = trim((string) ($_POST['alm_codigo'] ?? ''));

        if ($almSeleccionado === '') {
            throw new RuntimeException('Debe seleccionar un almacén.');
        }

        establecerAlmacenActivo($almSeleccionado);

        header('Location: ' . urlPublic(''));
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// O permitir selección directa vía GET solo si está autorizado
if (isset($_GET['alm'])) {
    $almParam = trim((string) $_GET['alm']);
    try {
        establecerAlmacenActivo($almParam);
        header('Location: ' . urlPublic(''));
        exit;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es" class="<?= $darkMode ? 'dark-mode' : '' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lista de Almacenes - Sistema de Alertas de Stock</title>
    <script>window.APP_BASE_URL = <?= json_encode(prefijoPublic(), JSON_UNESCAPED_UNICODE) ?>;</script>
    <script src="<?= h(assetUrl('js/core/comun.js')) ?>"></script>
    <link rel="stylesheet" href="<?= h(assetUrl('css/core/estilos.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/core/modales.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/auth/almacenes.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/dark/dark-base.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/dark/dark-modales.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/dark/dark-auth.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/responsive/responsive-base.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/responsive/responsive-auth.css')) ?>">
    <script src="<?= h(assetUrl('js/vendor/sweetalert2.all.min.js')) ?>"></script>
</head>
<body>
<main class="contenedor">
    <?php
    $tituloEncabezado = 'LISTA DE ALMACENES';
    $usuarioEncabezado = $usuario;
    $accionesEncabezadoHtml = '<a href="' . h(urlPublic('modulos')) . '" class="btn btn-secundario">← Volver a módulos</a>';
    require dirname(__DIR__) . '/includes/encabezado_usuario.php';
    ?>

    <?php if (!empty($almacenesAutorizados)): ?>
        <div class="almacenes-grid">
            <?php foreach ($almacenesAutorizados as $almCodigo): ?>
                <?php
                $info = $todosSoportados[$almCodigo] ?? null;
                if (!$info) continue;
                ?>
                <form method="POST" action="<?= h(urlPublic('almacenes')) ?>" class="form-tarjeta-almacen">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generarTokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="alm_codigo" value="<?= htmlspecialchars($almCodigo, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="tarjeta-almacen">
                        <div>
                            <h2 class="tarjeta-almacen-titulo">
                                <?= htmlspecialchars($info['nombre'], ENT_QUOTES, 'UTF-8') ?>
                            </h2>
                            <div class="tarjeta-almacen-erp">
                                <?= htmlspecialchars($info['nombre_erp'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>

                        <div class="tarjeta-almacen-acciones">
                            <button type="submit" class="btn btn-primario">
                                Ingresar
                            </button>
                        </div>
                    </div>
                </form>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="formulario almacenes-vacio">
            <div class="almacenes-vacio-icono" aria-hidden="true">
                <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                    <line x1="12" y1="9" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
            </div>
            <h2 class="almacenes-vacio-titulo">Sin almacenes asignados</h2>
            <p class="almacenes-vacio-desc">
                No tiene autorización para ingresar a ningún almacén registrado en el sistema. Comuníquese con el administrador para solicitar asignación en el sistema.
            </p>
            <div class="almacenes-vacio-acciones">
                <a href="<?= h(urlPublic('modulos')) ?>" class="btn btn-primario">
                    Volver a módulos
                </a>
                <a href="<?= h(urlPublic('logout')) ?>" class="btn btn-secundario">
                    Cerrar Sesión
                </a>
            </div>
        </div>
    <?php endif; ?>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    <?php if ($error !== null): ?>
    swalEntendido('error', 'Atención', <?= json_encode($error, JSON_UNESCAPED_UNICODE) ?>);
    <?php endif; ?>
});

</script>
</body>
</html>
