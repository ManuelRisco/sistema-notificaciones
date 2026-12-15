<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Controller;

use Manue\SistemaNotificaciones\Modules\Almacenes\Service\ConfiguracionService;
use Manue\SistemaNotificaciones\Shared\Http\Request;

/**
 * Controlador REST de configuraciones de stock mínimo (GET, POST, PUT, PATCH).
 */
class ConfiguracionController
{
    public function __construct(private ConfiguracionService $service)
    {
    }

    /** GET /api/almacenes/configuraciones */
    public function listar(Request $request): array
    {
        $almActivo = (string) $request->getAttribute('almacen');
        return $this->service->listarPaginado($almActivo, $request->allQuery());
    }

    /** GET /api/almacenes/configuraciones/modal */
    public function datosModal(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');
        $artParam = trim((string) ($request->query('art', '') ?? ''));
        $empParam = trim((string) ($request->query('emp', $empCodigo) ?? $empCodigo));

        return $this->service->obtenerDatosModal($empCodigo, $almActivo, $artParam, $empParam);
    }

    /** POST /api/almacenes/configuraciones */
    public function crear(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');

        return $this->service->crear($empCodigo, $almActivo, $request->allBody());
    }

    /** PUT /api/almacenes/configuraciones/{codigo} */
    public function actualizar(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');
        $artOriginal = $request->param('codigo');

        return $this->service->actualizar($empCodigo, $almActivo, $artOriginal, $request->allBody());
    }

    /** PATCH /api/almacenes/configuraciones/estado */
    public function cambiarEstado(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');

        return $this->service->cambiarEstado($empCodigo, $almActivo, $request->allBody());
    }
}
