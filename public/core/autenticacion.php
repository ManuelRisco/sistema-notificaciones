<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\Modules\Auth\Repository\AuthRepository;

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

/**
 * Instancia el repositorio de autenticación con la conexión activa.
 */
function obtenerAuthRepository(): AuthRepository
{
    return new AuthRepository(getSqlServerConn(), getDatabaseName());
}

/**
 * Verifica una contraseña contra el valor almacenado en el ERP.
 */
function verifyPassword(string $plainPassword, string $storedPassword): bool
{
    return AuthRepository::verifyPassword($plainPassword, $storedPassword);
}

/**
 * Retorna la clave secreta utilizada para la firma del token de autenticación.
 *
 * @throws RuntimeException Si falta configurar la variable AUTH_SECRET en .env o está vacía.
 */
function obtenerSecretoAuth(): string
{
    if (!function_exists('obtenerVariableEntorno')) {
        require_once dirname(__DIR__, 2) . '/config/bootstrap.php';
    }

    $secreto = obtenerVariableEntorno('AUTH_SECRET');
    if (strlen($secreto) < 32) {
        throw new RuntimeException(
            'La variable AUTH_SECRET configurada en .env debe tener al menos 32 caracteres.'
        );
    }

    return $secreto;
}

/**
 * Determina si el usuario tiene un perfil de administrador global.
 * Un administrador global puede ejecutar el procesamiento de todos los almacenes.
 */
function usuarioEsAdministradorGlobal(?array $usuario = null): bool
{
    if ($usuario === null) {
        $usuario = obtenerUsuarioAutenticado();
    }
    if ($usuario === null) {
        return false;
    }

    $usrCodigo = strtoupper(trim((string) ($usuario['usr_codigo'] ?? '')));
    $pusCodigo = strtoupper(trim((string) ($usuario['pus_codigo'] ?? '')));

    return $usrCodigo === 'ADMINISTRA' || in_array($pusCodigo, ['SISTEMAS', 'ADMINISTRACION'], true);
}

/**
 * Genera un token firmado con HMAC-SHA256 para el usuario autenticado.
 */
function generarTokenAuth(array $usuario): string
{
    $empresaDefecto = getEmpresaDefecto();
    $payloadData = [
        'emp_codigo' => trim((string) ($usuario['emp_codigo'] ?? $empresaDefecto)),
        'usr_codigo' => trim((string) ($usuario['usr_codigo'] ?? '')),
        'usr_nombre' => trim((string) ($usuario['usr_nombre'] ?? '')),
        'pus_codigo' => trim((string) ($usuario['pus_codigo'] ?? '')),
        'creado_en'  => time(),
    ];

    $json = (string) json_encode($payloadData, JSON_UNESCAPED_UNICODE);
    $payloadBase64 = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    $firma = hash_hmac('sha256', $payloadBase64, obtenerSecretoAuth());

    return $payloadBase64 . '.' . $firma;
}

/**
 * Valida la firma del token y recupera los datos del usuario.
 */
function validarTokenAuth(string $token): ?array
{
    $token = trim($token);
    if ($token === '') {
        return null;
    }

    $partes = explode('.', $token, 2);
    if (count($partes) !== 2) {
        return null;
    }

    [$payloadBase64, $firma] = $partes;
    if ($payloadBase64 === '' || $firma === '') {
        return null;
    }

    $firmaEsperada = hash_hmac('sha256', $payloadBase64, obtenerSecretoAuth());
    if (!hash_equals($firmaEsperada, $firma)) {
        return null;
    }

    $resto = strlen($payloadBase64) % 4;
    if ($resto > 0) {
        $payloadBase64 .= str_repeat('=', 4 - $resto);
    }

    $json = base64_decode(strtr($payloadBase64, '-_', '+/'), true);
    if ($json === false) {
        return null;
    }

    $datos = json_decode($json, true);
    if (!is_array($datos) || empty($datos['usr_codigo'])) {
        return null;
    }

    // Expiración configurable (por defecto 30 días)
    $creadoEn = (int) ($datos['creado_en'] ?? 0);
    $tiempoMaximo = 86400 * 30;
    if ($creadoEn <= 0 || (time() - $creadoEn) > $tiempoMaximo) {
        return null;
    }

    return [
        'emp_codigo' => trim((string) ($datos['emp_codigo'] ?? getEmpresaDefecto())),
        'usr_codigo' => trim((string) $datos['usr_codigo']),
        'usr_nombre' => trim((string) ($datos['usr_nombre'] ?? '')),
        'pus_codigo' => trim((string) ($datos['pus_codigo'] ?? '')),
    ];
}

/**
 * Consulta la base de datos (adm_usuario) para verificar
 * el usuario, su contraseña y recuperar sus permisos de almacén en log_almusr.
 * Permite iniciar sesión aunque no tenga almacenes asignados, salvo que se valide un $almCodigo específico.
 *
 * @throws RuntimeException Si el usuario está inactivo o no tiene permiso para el almacén solicitado.
 */
function autenticarUsuario(string $usuario, string $clave, ?string $almCodigo = null): ?array
{
    $usuario = strtoupper(trim($usuario));
    if ($usuario === '' || $clave === '') {
        return null;
    }

    $fila = obtenerAuthRepository()->buscarUsuarioPorCodigo($usuario, true);
    if (!$fila) {
        return null;
    }

    // 1. Comprobar estado activo del usuario
    if (isset($fila['usr_status']) && (int) $fila['usr_status'] !== 1) {
        throw new RuntimeException('El usuario se encuentra inactivo.');
    }

    // 2. Verificar contraseña con el algoritmo de ERPTECNOFILM
    if (!verifyPassword($clave, (string) ($fila['usr_clave'] ?? ''))) {
        return null;
    }

    $usrCodigo = trim((string) $fila['usr_codigo']);
    $empCodigo = trim((string) ($fila['emp_codigo'] ?? ''));
    if ($empCodigo === '') {
        $empCodigo = getEmpresaDefecto();
    }

    // 3. Obtener almacenes asignados filtrando por usuario y empresa (puede estar vacío)
    $almacenesAsignados = obtenerAlmacenesAutorizadosUsuario($usrCodigo, $empCodigo);

    // Si se especificó un almacén concreto para validar acceso directo:
    if ($almCodigo !== null && !in_array($almCodigo, $almacenesAsignados, true)) {
        throw new RuntimeException('No tiene autorización para ingresar a este almacén. Solo el personal encargado de este almacén puede acceder.');
    }

    return [
        'emp_codigo' => $empCodigo,
        'usr_codigo' => $usrCodigo,
        'pus_codigo' => trim((string) $fila['pus_codigo']),
        'usr_nombre' => trim((string) $fila['usr_nombre']),
        'almacenes'  => $almacenesAsignados,
    ];
}

/**
 * Consulta la base de datos (log_almusr) para obtener los códigos de almacenes
 * autorizados para el usuario, filtrando por la empresa (emp_codigo) y por los almacenes
 * soportados en el sistema (003, 001).
 *
 * NOTA DE SEGURIDAD Y ANÁLISIS DE ERP:
 * El campo `usr_admalm` en la tabla `log_almusr` de este ERP tiene valor 0 en todos los
 * registros existentes (incluso para el usuario ADMINISTRA). Por tanto, la autorización
 * se basa en la existencia del registro en log_almusr para (usr_codigo, emp_codigo),
 * sin imponer usr_admalm = 1 para no bloquear a los encargados reales de almacén.
 */
function obtenerAlmacenesAutorizadosUsuario(string $usrCodigo, string $empCodigo = ''): array
{
    $empLimpio = trim($empCodigo) !== '' ? trim($empCodigo) : getEmpresaDefecto();
    return obtenerAuthRepository()->obtenerAlmacenesAutorizadosUsuario($usrCodigo, $empLimpio);
}

/**
 * Verifica en tiempo real con SQL Server si un usuario tiene permiso asignado para un almacén específico.
 */
function usuarioTienePermisoAlmacen(string $usrCodigo, string $almCodigo, string $empCodigo = ''): bool
{
    $autorizados = obtenerAlmacenesAutorizadosUsuario($usrCodigo, $empCodigo);
    return in_array(trim($almCodigo), $autorizados, true);
}

/**
 * Obtiene el almacén seleccionado actualmente en la sesión del usuario.
 */
function obtenerAlmacenActivo(): ?string
{
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        session_start();
    }

    $alm = $_SESSION['almacen_activo'] ?? null;
    return is_string($alm) && trim($alm) !== '' ? trim($alm) : null;
}

/**
 * Establece el almacén activo en la sesión verificando previamente los permisos del usuario.
 *
 * @throws RuntimeException Si el usuario no tiene permisos para el almacén solicitado.
 */
function establecerAlmacenActivo(string $almCodigo): void
{
    $usuario = obtenerUsuarioAutenticado();
    if ($usuario === null) {
        throw new RuntimeException('Debe iniciar sesión para seleccionar un almacén.');
    }

    $almCodigo = trim($almCodigo);
    $empCodigo = (string) ($usuario['emp_codigo'] ?? getEmpresaDefecto());
    if (!esAlmacenSoportado($almCodigo) || !usuarioTienePermisoAlmacen($usuario['usr_codigo'], $almCodigo, $empCodigo)) {
        throw new RuntimeException('No tiene autorización para ingresar a este almacén. Solo el personal encargado de este almacén puede acceder.');
    }

    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        session_start();
    }

    $_SESSION['almacen_activo'] = $almCodigo;
}

/**
 * Valida la autenticación y que el usuario tenga autorización sobre el almacén indicado
 * (o el almacén activo en sesión). Si no está autorizado o no ha seleccionado almacén,
 * redirige o emite error 403 con mensaje claro.
 */
function requerirAlmacenAutorizado(?string $almCodigo = null): string
{
    requerirAutenticacion();
    $usuario = obtenerUsuarioAutenticado();

    $alm = $almCodigo !== null && trim($almCodigo) !== ''
        ? trim($almCodigo)
        : obtenerAlmacenActivo();

    $mensajeNoAutorizado = 'No tiene autorización para ingresar a este almacén. Solo el personal encargado de este almacén puede acceder.';

    // Si aún no ha seleccionado ningún almacén en sesión, bloquear AJAX con 403 o enviar al listado de módulos
    if ($alm === null || $alm === '') {
        if (function_exists('esSolicitudAjax') && esSolicitudAjax()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode([
                'exito' => false,
                'error' => 'Debe seleccionar un almacén autorizado antes de continuar.',
                'redirigir' => 'modulos',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ' . urlPublic('modulos'));
        exit;
    }

    // Verificar si el almacén es soportado y si el usuario está autorizado
    $empCodigo = (string) ($usuario['emp_codigo'] ?? getEmpresaDefecto());
    if (!esAlmacenSoportado($alm) || !usuarioTienePermisoAlmacen($usuario['usr_codigo'], $alm, $empCodigo)) {
        $esAjax = function_exists('esSolicitudAjax') && esSolicitudAjax();

        if ($esAjax) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode([
                'exito' => false,
                'error' => $mensajeNoAutorizado,
                'redirigir' => 'almacenes'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        renderizarErrorAutorizacion($mensajeNoAutorizado);
        exit;
    }

    // Almacenar en sesión el almacén válido consultado
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        session_start();
    }
    $_SESSION['almacen_activo'] = $alm;

    return $alm;
}

/**
 * Renderiza una vista de error amigable cuando el usuario intenta forzar el acceso a un almacén no autorizado.
 */
function renderizarErrorAutorizacion(string $mensaje): void
{
    $darkMode = isset($_COOKIE['dark_mode']) && $_COOKIE['dark_mode'] === 'true';
    http_response_code(403);
    require dirname(__DIR__) . '/includes/error_autorizacion.php';
}

/**
 * Registra la sesión y envía la cookie con el token hasheado al navegador.
 */
function iniciarSesionUsuario(array $usuario, bool $recordar = true): string
{
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        session_start();
    }

    $token = generarTokenAuth($usuario);

    $_SESSION['usuario'] = $usuario;
    $_SESSION['auth_token'] = $token;

    // Cookie persistente en el navegador
    $duracion = $recordar ? (time() + 86400 * 30) : 0;
    if (!headers_sent()) {
        setcookie('auth_token', $token, [
            'expires'  => $duracion,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }

    return $token;
}

/**
 * Obtiene los datos del usuario actual desde la sesión o a través del token del navegador.
 */
function obtenerUsuarioAutenticado(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        session_start();
    }

    // 1. Verificar sesión activa en servidor
    if (!empty($_SESSION['usuario']) && is_array($_SESSION['usuario'])) {
        return $_SESSION['usuario'];
    }

    // 2. Verificar token hasheado enviado por el navegador
    $tokenCookie = $_COOKIE['auth_token'] ?? '';
    if (is_string($tokenCookie) && $tokenCookie !== '') {
        $datosToken = validarTokenAuth($tokenCookie);
        if ($datosToken !== null) {
            $usrCodigo = strtoupper(trim((string) ($datosToken['usr_codigo'] ?? '')));
            if ($usrCodigo !== '') {
                try {
                    $fila = obtenerAuthRepository()->buscarUsuarioPorCodigo($usrCodigo);

                    if ($fila && (!isset($fila['usr_status']) || (int) $fila['usr_status'] === 1)) {
                        $empCodigo = trim((string) ($fila['emp_codigo'] ?? ''));
                        if ($empCodigo === '') {
                            $empCodigo = getEmpresaDefecto();
                        }

                        $almacenes = obtenerAlmacenesAutorizadosUsuario($usrCodigo, $empCodigo);

                        $usuario = [
                            'emp_codigo' => $empCodigo,
                            'usr_codigo' => trim((string) $fila['usr_codigo']),
                            'pus_codigo' => trim((string) $fila['pus_codigo']),
                            'usr_nombre' => trim((string) $fila['usr_nombre']),
                            'almacenes'  => $almacenes,
                        ];

                        $_SESSION['usuario'] = $usuario;
                        $_SESSION['auth_token'] = $tokenCookie;

                        // Si el almacén previamente seleccionado en sesión ya no está autorizado, se limpia
                        if (!empty($_SESSION['almacen_activo']) && !in_array($_SESSION['almacen_activo'], $almacenes, true)) {
                            unset($_SESSION['almacen_activo']);
                        }

                        return $usuario;
                    }
                } catch (Throwable) {
                    // En caso de error de BD, no restaurar sesión insegura
                }
            }

            // Si el token es inválido, el usuario no existe, está inactivo o sin permisos, cerrar sesión
            cerrarSesionUsuario();
        }
    }

    return null;
}

/**
 * Comprueba si el usuario se encuentra autenticado.
 */
function estaAutenticado(): bool
{
    return obtenerUsuarioAutenticado() !== null;
}

/**
 * Cierra la sesión activa y elimina las cookies del navegador.
 */
function cerrarSesionUsuario(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        session_start();
    }

    unset($_SESSION['usuario'], $_SESSION['auth_token'], $_SESSION['almacen_activo']);

    if (isset($_COOKIE['auth_token']) && !headers_sent()) {
        setcookie('auth_token', '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        unset($_COOKIE['auth_token']);
    }
}

/**
 * Protege la ruta actual: si no está autenticado, redirige al login o devuelve 401 en AJAX.
 */
function requerirAutenticacion(): void
{
    if (estaAutenticado()) {
        return;
    }

    $esAjax = function_exists('esSolicitudAjax') && esSolicitudAjax();

    if ($esAjax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode([
            'exito' => false,
            'error' => 'No autorizado. Por favor inicie sesión.',
            'redirigir' => 'login'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Location: ' . urlPublic('login'));
    exit;
}
