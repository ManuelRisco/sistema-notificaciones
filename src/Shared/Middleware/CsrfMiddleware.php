<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Shared\Middleware;

use Manue\SistemaNotificaciones\Shared\Http\HttpException;
use Manue\SistemaNotificaciones\Shared\Http\Request;

/**
 * Valida el token CSRF en peticiones de escritura (POST, PUT, PATCH, DELETE),
 * aceptándolo tanto en el encabezado X-CSRF-Token como en el cuerpo (csrf_token).
 */
class CsrfMiddleware
{
    public function __invoke(Request $request, callable $next): mixed
    {
        if (in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $tokenRecibido = trim($request->header('x-csrf-token'));
            if ($tokenRecibido === '') {
                $tokenRecibido = trim((string) $request->body('csrf_token', ''));
            }
            $tokenSesion = (string) ($_SESSION['csrf_token'] ?? '');

            if ($tokenRecibido === '' || $tokenSesion === '' || !hash_equals($tokenSesion, $tokenRecibido)) {
                throw new HttpException(
                    'Token de seguridad inválido o expirado. Recargue la página e inténtelo nuevamente.',
                    403
                );
            }
        }

        return $next($request);
    }
}
