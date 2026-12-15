<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Controllers;

use App\Modules\Almacenes\Services\CategoriaArticuloService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controlador REST para artículos nuevos pendientes y selección por categoría (GET, PATCH, PUT).
 */
class CategoriaArticuloController
{
    public function __construct(private CategoriaArticuloService $service)
    {
    }

    /** GET /api/almacenes/pendientes */
    public function listarPendientes(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');
        $detectar = ((string) $request->query('detectar', '1')) !== '0';

        return response()->json(
            $this->service->listarPendientes($empCodigo, $almActivo, $detectar)
        );
    }

    /** PATCH /api/almacenes/pendientes/estado */
    public function cambiarEstadoUno(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->cambiarEstadoUno(
                $empCodigo,
                $almActivo,
                (string) $request->input('lin_codigo', ''),
                (string) $request->input('art_codigo', ''),
                (string) $request->input('estado', '')
            )
        );
    }

    /** PATCH /api/almacenes/pendientes/estado-lote */
    public function cambiarEstadoLote(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->cambiarEstadoLote(
                $empCodigo,
                $almActivo,
                $request->input('articulos', []),
                (string) $request->input('estado', '')
            )
        );
    }

    /** PUT /api/almacenes/pendientes/seleccion */
    public function guardarSeleccion(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->guardarSeleccion(
                $empCodigo,
                $almActivo,
                $request->input('seleccion', [])
            )
        );
    }
}
