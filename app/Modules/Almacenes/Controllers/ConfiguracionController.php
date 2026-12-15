<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Controllers;

use App\Modules\Almacenes\Services\ConfiguracionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controlador REST de configuraciones de stock mínimo (GET, POST, PUT, PATCH).
 */
class ConfiguracionController
{
    public function __construct(private ConfiguracionService $service)
    {
    }

    /** GET /api/almacenes/configuraciones */
    public function listar(Request $request): JsonResponse
    {
        $almActivo = (string) $request->attributes->get('almacen');
        return response()->json(
            $this->service->listarPaginado($almActivo, $request->query())
        );
    }

    /** GET /api/almacenes/configuraciones/modal */
    public function datosModal(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');
        $artParam = trim((string) $request->query('art', ''));
        $empParam = trim((string) $request->query('emp', $empCodigo));

        return response()->json(
            $this->service->obtenerDatosModal($empCodigo, $almActivo, $artParam, $empParam)
        );
    }

    /** POST /api/almacenes/configuraciones */
    public function crear(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->crear($empCodigo, $almActivo, $request->all())
        );
    }

    /** PUT /api/almacenes/configuraciones/{codigo} */
    public function actualizar(Request $request, string $codigo): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->actualizar($empCodigo, $almActivo, $codigo, $request->all())
        );
    }

    /** PATCH /api/almacenes/configuraciones/estado */
    public function cambiarEstado(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->cambiarEstado($empCodigo, $almActivo, $request->all())
        );
    }
}
