<?php

declare(strict_types=1);

const PAGINA_PUBLICA = true;

require_once dirname(__DIR__) . '/core/seguridad.php';

http_response_code(404);

if (esSolicitudAjax()) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'exito' => false,
        'error' => 'La ruta o recurso solicitado no existe.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$autenticado = false;
try {
    $autenticado = estaAutenticado();
} catch (Throwable) {
    $autenticado = false;
}

$darkMode = aplicarModoOscuro();
$urlPrincipal = $autenticado ? urlPublic('modulos') : urlPublic('login');
$textoPrincipal = $autenticado ? 'Ir a Listado de Módulos' : 'Ir a Iniciar Sesión';
?>
<!DOCTYPE html>
<html lang="es" class="<?= $darkMode ? 'dark-mode' : '' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - Página no encontrada - Tecnofilm</title>
    <script>window.APP_BASE_URL = <?= json_encode(prefijoPublic(), JSON_UNESCAPED_UNICODE) ?>;</script>
    <script src="<?= h(assetUrl('js/core/comun.js')) ?>"></script>
    <link rel="stylesheet" href="<?= h(assetUrl('css/core/estilos.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/dark/dark-base.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/responsive/responsive-base.css')) ?>">
</head>
<body class="error-autorizacion-body">
    <div class="error-autorizacion-card">
        <div class="error-404-icono" aria-hidden="true">
            <svg width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                <line x1="8" y1="11" x2="14" y2="11"></line>
            </svg>
        </div>
        <div class="error-404-codigo">404</div>
        <h1 class="error-404-titulo">Página no encontrada</h1>
        <p class="error-autorizacion-desc">
            La dirección que intentaste abrir no existe o fue movida. Verifica la URL o regresa al inicio del sistema.
        </p>
        <div class="error-autorizacion-acciones">
            <a href="<?= h($urlPrincipal) ?>" class="btn btn-primario">
                <?= h($textoPrincipal) ?>
            </a>
            <button type="button" class="btn btn-secundario" onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = <?= h(json_encode($urlPrincipal, JSON_UNESCAPED_UNICODE)) ?>; }">
                Volver atrás
            </button>
        </div>
    </div>
</body>
</html>
