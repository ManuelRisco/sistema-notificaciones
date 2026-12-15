<?php

declare(strict_types=1);

/**
 * Cabecera HTML compartida para todas las vistas autenticadas.
 * Centraliza modo oscuro, meta tags, scripts base y hojas de estilo.
 *
 * Variables esperadas:
 * - string $tituloPagina
 * Variables opcionales:
 * - string[] $cssAdicionales (rutas relativas a public/, ej.: ['css/index/index.css', 'css/dark/dark-index.css'])
 * - string[] $jsHeadAdicionales (rutas relativas a public/, ej.: ['js/index/index-config-modal.js'])
 */
$tituloPagina = $tituloPagina ?? 'Sistema de Alertas de Stock';
$cssAdicionales = $cssAdicionales ?? [];
$jsHeadAdicionales = $jsHeadAdicionales ?? [];
$darkMode = function_exists('aplicarModoOscuro') ? aplicarModoOscuro() : false;
?>
<!DOCTYPE html>
<html lang="es" class="<?= $darkMode ? 'dark-mode' : '' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($tituloPagina) ?></title>
    <script>window.APP_BASE_URL = <?= json_encode(prefijoPublic(), JSON_UNESCAPED_UNICODE) ?>;</script>
    <script src="<?= h(assetUrl('js/core/comun.js')) ?>"></script>
    <script src="<?= h(assetUrl('js/core/desglose.js')) ?>"></script>
    <script src="<?= h(assetUrl('js/core/tarjetas.js')) ?>"></script>
    <link rel="stylesheet" href="<?= h(assetUrl('css/core/estilos.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/core/modales.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/core/tarjetas.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/dark/dark-base.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/dark/dark-modales.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/dark/dark-tarjetas.css')) ?>">
    <link rel="stylesheet" href="<?= h(assetUrl('css/responsive/responsive-base.css')) ?>">
    <?php foreach ($cssAdicionales as $cssRel): ?>
        <link rel="stylesheet" href="<?= h(assetUrl($cssRel)) ?>">
    <?php endforeach; ?>
    <script src="<?= h(assetUrl('js/vendor/sweetalert2.all.min.js')) ?>"></script>
    <?php foreach ($jsHeadAdicionales as $jsRel): ?>
        <script src="<?= h(assetUrl($jsRel)) ?>"></script>
    <?php endforeach; ?>
</head>
<body>
