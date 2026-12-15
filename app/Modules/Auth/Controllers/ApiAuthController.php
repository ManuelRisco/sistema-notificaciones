<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers;

use App\Modules\Auth\Models\ErpUser;
use App\Modules\Auth\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controlador REST para sesión, usuario actual y módulos autorizados.
 */
class ApiAuthController
{
    public function __construct(private AuthService $service)
    {
    }

    /** GET /api/auth/me */
    public function me(Request $request): JsonResponse
    {
        /** @var ErpUser $user */
        $user = $request->user();
        $empCodigo = $user->emp_codigo !== '' ? $user->emp_codigo : getEmpresaDefecto();
        $almacenes = $this->service->obtenerAlmacenesAutorizados($user->usr_codigo, $empCodigo);

        return response()->json([
            'exito' => true,
            'usuario' => [
                'emp_codigo' => $empCodigo,
                'usr_codigo' => $user->usr_codigo,
                'usr_nombre' => $user->usr_nombre,
                'pus_codigo' => $user->pus_codigo,
                'es_admin_global' => $user->esAdministradorGlobal(),
                'almacen_activo' => $request->session()->get('almacen_activo'),
                'almacenes' => $almacenes,
            ],
            'csrf_token' => csrf_token(),
            'base_datos' => getDatabaseName(),
        ]);
    }

    /** GET /api/auth/modulos */
    public function modulos(Request $request): JsonResponse
    {
        /** @var ErpUser $user */
        $user = $request->user();
        $empCodigo = $user->emp_codigo !== '' ? $user->emp_codigo : getEmpresaDefecto();

        return response()->json([
            'exito' => true,
            'modulos' => $this->service->obtenerModulosDisponibles($user->usr_codigo, $empCodigo),
        ]);
    }
}
