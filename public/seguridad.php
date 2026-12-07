<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/**
 * Genera una URL versionada (?v=filemtime) para invalidación automática de caché.
 */
function assetUrl(string $rutaRelativa): string
{
    $rutaLimpia = ltrim($rutaRelativa, '/');
    $rutaFisica = __DIR__ . '/' . $rutaLimpia;
    $version = is_file($rutaFisica) ? (string) filemtime($rutaFisica) : (string) time();

    return $rutaRelativa . '?v=' . $version;
}

/**
 * Formatea una cantidad de stock como entero exacto con separador de miles y unidad (ej.: "1,250 KG").
 */
function formatearStockCantidad(?float $stock, string $unidadMedida, int $decimales = 0): string
{
    $unidad = trim($unidadMedida);
    $numero = $stock !== null
        ? number_format($stock, $decimales, '.', ',')
        : number_format(0.0, $decimales, '.', ',');

    return trim($numero . ($unidad !== '' ? ' ' . $unidad : ''));
}

/**
 * Formatea un costo unitario en dólares con 3 decimales (ej.: "$1.475"), o devuelve el marcador vacío.
 */
function formatearCostoDolar(?float $costo, string $vacio = '—'): string
{
    if ($costo === null || $costo <= 0.0) {
        return $vacio;
    }

    return '$' . number_format($costo, 3, '.', ',');
}

/**
 * Normaliza un valor de stock a formato entero exacto sin decimales (ej.: '36.00000' -> '36').
 */
function normalizarStock(mixed $valor): string
{
    $valor = trim((string) $valor);
    if ($valor === '') {
        return '0';
    }

    if (is_numeric($valor)) {
        return (string) max(0, (int) round((float) $valor));
    }

    $partes = explode('.', $valor, 2);
    $entero = ltrim($partes[0], '0');
    return $entero === '' ? '0' : $entero;
}

/**
 * Genera un token de seguridad para los formularios.
 */
function generarTokenCsrf(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Comprueba que el formulario tenga un token válido.
 */
function validarTokenCsrf(): void
{
    $tokenRecibido = $_POST['csrf_token'] ?? '';
    $tokenGuardado = $_SESSION['csrf_token'] ?? '';

    if (
        !is_string($tokenRecibido)
        || !is_string($tokenGuardado)
        || $tokenGuardado === ''
        || !hash_equals($tokenGuardado, $tokenRecibido)
    ) {
        throw new RuntimeException(
            'Solicitud no válida. Recarga la página e inténtalo nuevamente.'
        );
    }
}

/**
 * Escapa texto para mostrarlo de forma segura en HTML.
 */
if (!function_exists('h')) {
    function h(mixed $valor): string
    {
        return htmlspecialchars(
            (string) $valor,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

/**
 * Indica si la solicitud actual espera una respuesta JSON (AJAX / fetch).
 */
function esSolicitudAjax(): bool
{
    return (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
        || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_POST['formato']) && $_POST['formato'] === 'json');
}

/**
 * Lee la cookie de modo oscuro y procesa el alternado (?toggle_dark_mode=1).
 * Al alternar guarda la cookie global y redirige a la misma URL sin ese parámetro.
 *
 * @return bool true si el modo oscuro está activo.
 */
function aplicarModoOscuro(): bool
{
    $darkMode = isset($_COOKIE['dark_mode']) && $_COOKIE['dark_mode'] === 'true';

    if (!isset($_GET['toggle_dark_mode'])) {
        return $darkMode;
    }

    $darkMode = !$darkMode;

    // Guardar ÚNICAMENTE en la raíz "/" para compartir con todas las páginas
    setcookie('dark_mode', $darkMode ? 'true' : 'false', time() + (86400 * 30), '/');
    // Limpiar posibles cookies antiguas en subrutas
    setcookie('dark_mode', '', time() - 3600, dirname($_SERVER['SCRIPT_NAME']));
    setcookie('dark_mode', '', time() - 3600);

    $params = $_GET;
    unset($params['toggle_dark_mode']);
    $urlLimpia = strtok($_SERVER['REQUEST_URI'], '?');
    if (!empty($params)) {
        $urlLimpia .= '?' . http_build_query($params);
    }
    header('Location: ' . $urlLimpia);
    exit;
}

/**
 * Renderiza el botón compartido para alternar entre modo claro y oscuro con iconos SVG (Feather).
 */
function renderBotonModoOscuro(string $href = '?toggle_dark_mode=1'): void
{
    ?>
    <a href="<?= h($href) ?>"
       id="btn-toggle-dark"
       class="btn-toggle-dark"
       onclick="toggleDarkMode(event)"
       title="Alternar modo claro / oscuro"
       aria-label="Alternar modo claro / oscuro">
        <svg class="icono-tema-sol" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="5"></circle>
            <line x1="12" y1="1" x2="12" y2="3"></line>
            <line x1="12" y1="21" x2="12" y2="23"></line>
            <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
            <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
            <line x1="1" y1="12" x2="3" y2="12"></line>
            <line x1="21" y1="12" x2="23" y2="12"></line>
            <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
            <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
        </svg>
        <svg class="icono-tema-luna" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
        </svg>
    </a>
    <?php
}

require_once __DIR__ . '/autenticacion.php';

// Si no es una página pública (como login.php o logout.php), exigir sesión
if (!defined('PAGINA_PUBLICA') || PAGINA_PUBLICA !== true) {
    requerirAutenticacion();
}
