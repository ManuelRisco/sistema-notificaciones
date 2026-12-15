<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Auth\Controller;

use Manue\SistemaNotificaciones\Modules\Auth\Service\AuthService;
use Manue\SistemaNotificaciones\Shared\Http\HttpException;
use Manue\SistemaNotificaciones\Shared\Http\Request;

/**
 * Controlador REST para sesión, usuario actual y módulos autorizados.
 */
class AuthController
{
    public function __construct(private AuthService $service)
    {
    }

    /** GET /api/auth/me */
    public function me(Request $request): array
    {
        $usuario = $request->getAttribute('usuario');
        if (!is_array($usuario)) {
            throw new HttpException('No autorizado.', 401, ['redirigir' => 'login']);
        }

        $usrCodigo = trim((string) ($usuario['usr_codigo'] ?? ''));
        $empCodigo = trim((string) ($usuario['emp_codigo'] ?? (function_exists('getEmpresaDefecto') ? getEmpresaDefecto() : '001')));
        $almacenes = $this->service->obtenerAlmacenesAutorizados($usrCodigo, $empCodigo);

        return [
            'exito' => true,
            'usuario' => [
                'emp_codigo' => $empCodigo,
                'usr_codigo' => $usrCodigo,
                'usr_nombre' => trim((string) ($usuario['usr_nombre'] ?? '')),
                'pus_codigo' => trim((string) ($usuario['pus_codigo'] ?? '')),
                'es_admin_global' => function_exists('usuarioEsAdministradorGlobal') && usuarioEsAdministradorGlobal($usuario),
                'almacen_activo' => function_exists('obtenerAlmacenActivo') ? obtenerAlmacenActivo() : null,
                'almacenes' => $almacenes,
            ],
            'csrf_token' => function_exists('generarTokenCsrf') ? generarTokenCsrf() : '',
            'base_datos' => function_exists('getDatabaseName') ? getDatabaseName() : '',
        ];
    }

    /** GET /api/auth/modulos */
    public function modulos(Request $request): array
    {
        $usuario = $request->getAttribute('usuario');
        if (!is_array($usuario)) {
            throw new HttpException('No autorizado.', 401, ['redirigir' => 'login']);
        }

        $usrCodigo = trim((string) ($usuario['usr_codigo'] ?? ''));
        $empCodigo = trim((string) ($usuario['emp_codigo'] ?? (function_exists('getEmpresaDefecto') ? getEmpresaDefecto() : '001')));

        return [
            'exito' => true,
            'modulos' => $this->service->obtenerModulosDisponibles($usrCodigo, $empCodigo),
        ];
    }
}
