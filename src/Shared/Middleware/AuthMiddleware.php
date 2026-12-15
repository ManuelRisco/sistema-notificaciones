<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Shared\Middleware;

use Manue\SistemaNotificaciones\Shared\Http\HttpException;
use Manue\SistemaNotificaciones\Shared\Http\Request;

/**
 * Verifica que la petición cuente con una sesión de usuario válida.
 */
class AuthMiddleware
{
    public function __invoke(Request $request, callable $next): mixed
    {
        $usuario = function_exists('obtenerUsuarioAutenticado') ? obtenerUsuarioAutenticado() : null;
        if ($usuario === null) {
            throw new HttpException('No autorizado. Por favor inicie sesión.', 401, ['redirigir' => 'login']);
        }

        $request->setAttribute('usuario', $usuario);

        return $next($request);
    }
}
