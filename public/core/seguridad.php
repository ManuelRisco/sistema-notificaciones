<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Evitar caché del navegador al retroceder con el botón Atrás
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

/**
 * Retorna la ruta física absoluta del directorio public/.
 */
function rutaFisicaPublic(): string
{
    static $ruta = null;
    if ($ruta === null) {
        $real = realpath(dirname(__DIR__));
        $ruta = $real !== false ? $real : dirname(__DIR__);
    }

    return $ruta;
}

/**
 * Calcula la ruta base web de public/ (ej. '/sistema-notificaciones/public/' o '/')
 * para que las URLs limpias (/login, /almacenes, /) y los recursos estáticos
 * resuelvan exactamente igual desde cualquier profundidad o subcarpeta.
 * En modo CLI (sin SCRIPT_NAME web), devuelve el prefijo relativo ('', '../', etc.).
 */
function prefijoPublic(): string
{
    $script = $_SERVER['SCRIPT_FILENAME'] ?? '';
    if (!is_string($script) || $script === '') {
        return '';
    }

    $scriptReal = realpath($script);
    $scriptPath = str_replace('\\', '/', $scriptReal !== false ? $scriptReal : $script);
    $publicDir = rtrim(str_replace('\\', '/', rutaFisicaPublic()), '/');

    $compararPath = DIRECTORY_SEPARATOR === '\\' ? strtolower($scriptPath) : $scriptPath;
    $compararPublic = DIRECTORY_SEPARATOR === '\\' ? strtolower($publicDir) : $publicDir;

    if (str_starts_with($compararPath, $compararPublic . '/')) {
        $relScript = substr($scriptPath, strlen($publicDir) + 1);

        // En entorno web (Apache), resolver la ruta base exacta desde SCRIPT_NAME
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        if (PHP_SAPI !== 'cli' && is_string($scriptName) && $scriptName !== '') {
            $scriptNameNorm = str_replace('\\', '/', $scriptName);
            $sufijo = '/' . $relScript;
            $cmpName = DIRECTORY_SEPARATOR === '\\' ? strtolower($scriptNameNorm) : $scriptNameNorm;
            $cmpSufijo = DIRECTORY_SEPARATOR === '\\' ? strtolower($sufijo) : $sufijo;
            if (str_ends_with($cmpName, $cmpSufijo)) {
                $baseWeb = substr($scriptNameNorm, 0, strlen($scriptNameNorm) - strlen($relScript));
                return $baseWeb === '' ? '/' : $baseWeb;
            }
        }

        // Respaldo relativo (CLI / pruebas)
        $niveles = substr_count($relScript, '/');
        return $niveles > 0 ? str_repeat('../', $niveles) : '';
    }

    return '';
}

/**
 * Construye una URL hacia un recurso o ruta dentro de public/.
 */
function urlPublic(string $rutaRelativa = ''): string
{
    return prefijoPublic() . ltrim($rutaRelativa, '/');
}

/**
 * Genera una URL versionada (?v=filemtime) para invalidación automática de caché.
 */
function assetUrl(string $rutaRelativa): string
{
    $rutaLimpia = ltrim($rutaRelativa, '/');
    $rutaFisica = rutaFisicaPublic() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rutaLimpia);
    $version = is_file($rutaFisica) ? (string) filemtime($rutaFisica) : (string) time();

    return urlPublic($rutaLimpia) . '?v=' . $version;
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

/**
 * Formatea el mapa stock_por_almacen (y Prom. Costo por almacén) de un artículo para respuestas JSON.
 *
 * @param string[] $almacenesConsulta
 * @return array<string, array<string, mixed>>
 */
function formatearStockPorAlmacenJson(
    array $art,
    array $almacenesConsulta,
    string $ume,
    bool $incluirAcumuladores = true
): array {
    $out = [];
    foreach ($almacenesConsulta as $codAlm) {
        $valorAlm = (float) ($art['stock_por_almacen'][$codAlm] ?? 0.0);
        $costoAlmRaw = $art['costo_dolar_por_almacen'][$codAlm] ?? null;
        $costoAlmVal = ($costoAlmRaw !== null) ? (float) $costoAlmRaw : null;
        $entrada = [
            'valor' => $valorAlm,
            'formateado' => formatearStockCantidad($valorAlm, $ume),
            'costo_dolar' => $costoAlmVal,
            'costo_dolar_formateado' => formatearCostoDolar($costoAlmVal, '-'),
        ];
        if ($incluirAcumuladores) {
            $entrada['costo_dolar_suma'] = (float) ($art['costo_dolar_suma_por_almacen'][$codAlm] ?? 0.0);
            $entrada['costo_dolar_cnt'] = (int) ($art['costo_dolar_cnt_por_almacen'][$codAlm] ?? 0);
        }
        $out[$codAlm] = $entrada;
    }
    return $out;
}

/**
 * Decodifica el JSON emitido por bin/procesar_alertas.php --json (tolerando avisos previos en stdout).
 */
function decodificarSalidaProcesoAlertas(string $salida): ?array
{
    $recortada = trim($salida);
    if ($recortada === '') {
        return null;
    }

    $decodificado = json_decode($recortada, true);
    if (is_array($decodificado) && array_key_exists('exito', $decodificado)) {
        return $decodificado;
    }

    foreach (array_reverse(explode("\n", $recortada)) as $linea) {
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
 * Resuelve y valida el almacén objetivo para operaciones POST (ejecución manual, exportación Excel).
 */
function resolverAlmacenOperacionPost(
    ?string $almacenParam,
    string $almActivo,
    bool $esAdminGlobal,
    string $mensajeNoAutorizado
): string {
    $paramLimpio = ($almacenParam !== null && trim($almacenParam) !== '')
        ? trim($almacenParam)
        : null;

    if (!$esAdminGlobal) {
        if ($paramLimpio !== null && $paramLimpio !== $almActivo) {
            throw new RuntimeException($mensajeNoAutorizado);
        }
        return $almActivo;
    }

    if ($paramLimpio !== null) {
        if (!esAlmacenSoportado($paramLimpio)) {
            throw new RuntimeException('Almacén especificado no válido.');
        }
        return $paramLimpio;
    }

    return $almActivo;
}

/**
 * Lee y normaliza los filtros y el criterio de ordenación del tablero principal (GET o POST).
 *
 * @return array{filtros: array<string, string>, orden: string}
 */
function leerFiltrosYOrdenListado(array $origen, bool $esPorCategoria, bool $filtrarPorModo = true): array
{
    $filtroDisponible = isset($origen['disponible']) && in_array((string) $origen['disponible'], ['0', '1'], true)
        ? (string) $origen['disponible']
        : '';
    $filtroStock = isset($origen['stock']) && in_array((string) $origen['stock'], ['0', '1'], true)
        ? (string) $origen['stock']
        : '';
    $filtroCorreo = isset($origen['correo']) && in_array((string) $origen['correo'], ['0', '1'], true)
        ? (string) $origen['correo']
        : '';
    $filtroCatalogo = isset($origen['catalogo']) && $origen['catalogo'] === 'no_encontrado'
        ? 'no_encontrado'
        : '';

    $permitirCat = !$filtrarPorModo || $esPorCategoria;
    $permitirArt = !$filtrarPorModo || !$esPorCategoria;

    $filtroGrupoRaw = ($permitirCat && isset($origen['grupo'])) ? trim((string) $origen['grupo']) : '';
    $filtroGrupo = (
        in_array($filtroGrupoRaw, ['sin_grupo', 'solo_grupos'], true)
        || ($filtroGrupoRaw !== '' && ctype_digit($filtroGrupoRaw) && (int) $filtroGrupoRaw > 0)
    ) ? $filtroGrupoRaw : '';

    $filtroPendientes = ($permitirCat && isset($origen['pendientes']) && (string) $origen['pendientes'] === '1')
        ? '1'
        : '';
    $filtroCategoria = ($permitirArt && isset($origen['categoria'])) ? trim((string) $origen['categoria']) : '';
    $filtroFamilia = ($permitirArt && isset($origen['familia'])) ? trim((string) $origen['familia']) : '';
    $filtroTfa = ($permitirArt && isset($origen['tfa'])) ? trim((string) $origen['tfa']) : '';

    $ordenesValidos = $permitirCat
        ? ['stock_desc', 'stock_asc', 'minimo_desc', 'minimo_asc', 'costo_desc', 'costo_asc']
        : ['stock_desc', 'stock_asc', 'minimo_desc', 'minimo_asc'];
    $orden = isset($origen['orden']) && in_array((string) $origen['orden'], $ordenesValidos, true)
        ? (string) $origen['orden']
        : '';

    $busqueda = substr(trim((string) ($origen['q'] ?? '')), 0, 50);

    return [
        'filtros' => [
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
        ],
        'orden' => $orden,
    ];
}

/**
 * Decodifica y normaliza la selección de artículos enviada por POST en crear.php / editar.php.
 *
 * @return array<int, array{lin_codigo: string, art_codigo: string, estado: string}>
 */
function parsearSeleccionArticulosPost(string $jsonRaw, string $linCodigo): array
{
    $selDec = json_decode($jsonRaw, true);
    if (!is_array($selDec) || empty($selDec)) {
        return [];
    }

    $items = [];
    foreach ($selDec as $itSel) {
        if (!is_array($itSel)) {
            continue;
        }
        $codArt = trim((string) ($itSel['art_codigo'] ?? ''));
        $estArt = strtoupper(trim((string) ($itSel['estado'] ?? '')));
        if ($codArt !== '' && in_array($estArt, ['ACTIVO', 'EXCLUIDO'], true)) {
            $items[] = [
                'lin_codigo' => $linCodigo,
                'art_codigo' => $codArt,
                'estado' => $estArt,
            ];
        }
    }
    return $items;
}

/**
 * Valida código de artículo/categoría y stock mínimo entero para formularios crear.php / editar.php.
 */
function validarCamposConfiguracionPost(
    string $artCodigo,
    string $stockMinimo,
    bool $esPorCategoria,
    bool $permitirStockVacio = false
): void {
    if ($artCodigo === '' || (!$permitirStockVacio && $stockMinimo === '')) {
        throw new RuntimeException(
            $esPorCategoria
                ? 'El código de categoría y el stock mínimo son obligatorios.'
                : 'El código de artículo y el stock mínimo son obligatorios.'
        );
    }

    $maxLen = $esPorCategoria ? 3 : 30;
    if (strlen($artCodigo) > $maxLen) {
        throw new RuntimeException(
            $esPorCategoria
                ? 'El código de categoría admite máximo 3 caracteres.'
                : 'El código del artículo admite máximo 30 caracteres.'
        );
    }

    if (!$permitirStockVacio && !preg_match('/^\d{1,9}$/D', $stockMinimo)) {
        throw new RuntimeException('El stock mínimo debe ser un número entero positivo o cero.');
    }
}

require_once __DIR__ . '/autenticacion.php';

// Si no es una página pública (como login.php o logout.php), exigir sesión
if (!defined('PAGINA_PUBLICA') || PAGINA_PUBLICA !== true) {
    requerirAutenticacion();
}
