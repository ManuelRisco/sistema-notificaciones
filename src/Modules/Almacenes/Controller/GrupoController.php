<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Controller;

use Manue\SistemaNotificaciones\Modules\Almacenes\Service\GrupoService;
use Manue\SistemaNotificaciones\Shared\Http\HttpException;
use Manue\SistemaNotificaciones\Shared\Http\Request;

/**
 * Controlador REST para grupos de categorías en Materia Prima (GET, POST, PUT, PATCH).
 */
class GrupoController
{
    public function __construct(private GrupoService $service)
    {
    }

    /** GET /api/almacenes/grupos/modal */
    public function datosModal(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');
        $idRaw = trim((string) ($request->query('id_grupo', '') ?? ''));
        $idGrupo = ($idRaw !== '' && ctype_digit($idRaw) && (int) $idRaw > 0) ? (int) $idRaw : null;

        return $this->service->obtenerDatosModal($empCodigo, $almActivo, $idGrupo);
    }

    /** POST /api/almacenes/grupos */
    public function crear(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');

        return $this->service->crear($empCodigo, $almActivo, $request->allBody());
    }

    /** PUT /api/almacenes/grupos/{id} */
    public function actualizar(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');
        $idRaw = trim($request->param('id'));
        if ($idRaw === '' || !ctype_digit($idRaw) || (int) $idRaw <= 0) {
            throw new HttpException('Identificador de grupo no válido.', 400);
        }

        return $this->service->actualizar($empCodigo, $almActivo, (int) $idRaw, $request->allBody());
    }

    /** PATCH /api/almacenes/grupos/asignacion */
    public function asignarCategoria(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');
        $linCodigo = trim((string) ($request->body('lin_codigo', '') ?? ''));
        $idRaw = trim((string) ($request->body('id_grupo', '') ?? ''));
        $idGrupo = ($idRaw !== '' && ctype_digit($idRaw) && (int) $idRaw > 0) ? (int) $idRaw : null;

        return $this->service->asignarCategoria($empCodigo, $almActivo, $linCodigo, $idGrupo);
    }
}
