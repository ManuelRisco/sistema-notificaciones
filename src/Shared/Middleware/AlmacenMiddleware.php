<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Shared\Middleware;

use Manue\SistemaNotificaciones\Shared\Http\HttpException;
use Manue\SistemaNotificaciones\Shared\Http\Request;

/**
 * Valida que el usuario autenticado tenga permiso real (log_almusr) sobre el almacén objetivo.
 * Opcionalmente restringe la ruta a almacenes en modo categoría (ej. Materia Prima 001).
 */
class AlmacenMiddleware
{
    public function __construct(
        private bool $soloPorCategoria = false,
        private ?string $mensajeSoloCategoria = null
    ) {
    }

    public function __invoke(Request $request, callable $next): mixed
    {
        $usuario = $request->getAttribute('usuario');
        if (!is_array($usuario)) {
            $usuario = function_exists('obtenerUsuarioAutenticado') ? obtenerUsuarioAutenticado() : null;
        }
        if ($usuario === null) {
            throw new HttpException('No autorizado. Por favor inicie sesión.', 401, ['redirigir' => 'login']);
        }

        $almSolicitado = trim((string) (
            $request->body('almacen')
            ?? $request->body('alm_codigo')
            ?? $request->body('alm_original')
            ?? $request->query('alm')
            ?? $request->query('almacen')
            ?? ''
        ));

        $almActivo = $almSolicitado !== ''
            ? $almSolicitado
            : (function_exists('obtenerAlmacenActivo') ? (obtenerAlmacenActivo() ?? '') : '');

        if ($almActivo === '') {
            throw new HttpException(
                'Debe seleccionar un almacén autorizado antes de continuar.',
                403,
                ['redirigir' => 'modulos']
            );
        }

        $empCodigo = trim((string) ($usuario['emp_codigo'] ?? (function_exists('getEmpresaDefecto') ? getEmpresaDefecto() : '001')));
        $usrCodigo = trim((string) ($usuario['usr_codigo'] ?? ''));

        $soportado = function_exists('esAlmacenSoportado') && esAlmacenSoportado($almActivo);
        $autorizado = function_exists('usuarioTienePermisoAlmacen') && usuarioTienePermisoAlmacen($usrCodigo, $almActivo, $empCodigo);

        if (!$soportado || !$autorizado) {
            throw new HttpException(
                'No tiene autorización para ingresar a este almacén. Solo el personal encargado de este almacén puede acceder.',
                403,
                ['redirigir' => 'modulos']
            );
        }

        if ($this->soloPorCategoria && (!function_exists('esMonitoreoPorCategoria') || !esMonitoreoPorCategoria($almActivo))) {
            throw new HttpException(
                $this->mensajeSoloCategoria ?? 'Esta operación solo está habilitada para almacenes monitoreados por categoría (Materia Prima).',
                403
            );
        }

        $request->setAttribute('almacen', $almActivo);
        $request->setAttribute('empresa', $empCodigo);

        return $next($request);
    }
}
