<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Controllers;

use App\Modules\Almacenes\Services\GrupoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Controlador REST para grupos de categorías en Materia Prima (GET, POST, PUT, PATCH).
 */
class GrupoController
{
    public function __construct(private GrupoService $service)
    {
    }

    /** GET /api/almacenes/grupos/modal */
    public function datosModal(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');
        $idRaw = trim((string) $request->query('id_grupo', ''));
        $idGrupo = ($idRaw !== '' && ctype_digit($idRaw) && (int) $idRaw > 0) ? (int) $idRaw : null;

        return response()->json(
            $this->service->obtenerDatosModal($empCodigo, $almActivo, $idGrupo)
        );
    }

    /** POST /api/almacenes/grupos */
    public function crear(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->crear($empCodigo, $almActivo, $request->all())
        );
    }

    /** PUT /api/almacenes/grupos/{id} */
    public function actualizar(Request $request, string $id): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');
        $idRaw = trim($id);

        if ($idRaw === '' || !ctype_digit($idRaw) || (int) $idRaw <= 0) {
            throw new HttpException(400, 'Identificador de grupo no válido.');
        }

        return response()->json(
            $this->service->actualizar($empCodigo, $almActivo, (int) $idRaw, $request->all())
        );
    }

    /** PATCH /api/almacenes/grupos/asignacion */
    public function asignarCategoria(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');
        $linCodigo = trim((string) $request->input('lin_codigo', ''));
        $idRaw = trim((string) $request->input('id_grupo', ''));
        $idGrupo = ($idRaw !== '' && ctype_digit($idRaw) && (int) $idRaw > 0) ? (int) $idRaw : null;

        return response()->json(
            $this->service->asignarCategoria($empCodigo, $almActivo, $linCodigo, $idGrupo)
        );
    }
}
