<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Controller;

use Manue\SistemaNotificaciones\Modules\Almacenes\Service\CategoriaArticuloService;
use Manue\SistemaNotificaciones\Shared\Http\Request;

/**
 * Controlador REST para artículos nuevos pendientes y selección por categoría (GET, PATCH, PUT).
 */
class CategoriaArticuloController
{
    public function __construct(private CategoriaArticuloService $service)
    {
    }

    /** GET /api/almacenes/pendientes */
    public function listarPendientes(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');
        $detectar = ((string) ($request->query('detectar', '1') ?? '1')) !== '0';

        return $this->service->listarPendientes($empCodigo, $almActivo, $detectar);
    }

    /** PATCH /api/almacenes/pendientes/estado */
    public function cambiarEstadoUno(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');

        return $this->service->cambiarEstadoUno(
            $empCodigo,
            $almActivo,
            (string) ($request->body('lin_codigo', '') ?? ''),
            (string) ($request->body('art_codigo', '') ?? ''),
            (string) ($request->body('estado', '') ?? '')
        );
    }

    /** PATCH /api/almacenes/pendientes/estado-lote */
    public function cambiarEstadoLote(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');

        return $this->service->cambiarEstadoLote(
            $empCodigo,
            $almActivo,
            $request->body('articulos', []),
            (string) ($request->body('estado', '') ?? '')
        );
    }

    /** PUT /api/almacenes/pendientes/seleccion */
    public function guardarSeleccion(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');

        return $this->service->guardarSeleccion(
            $empCodigo,
            $almActivo,
            $request->body('seleccion', [])
        );
    }
}
