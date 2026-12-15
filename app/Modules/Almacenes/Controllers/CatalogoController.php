<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Controllers;

use App\Modules\Almacenes\Services\CatalogoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Controlador REST del catálogo maestro y desgloses por categoría o grupo (GET).
 */
class CatalogoController
{
    public function __construct(private CatalogoService $service)
    {
    }

    /** GET /api/almacenes/catalogo */
    public function listar(Request $request): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->listarCatalogoPaginado($empCodigo, $almActivo, $request->query())
        );
    }

    /** GET /api/almacenes/catalogo/desglose/categoria/{codigo} */
    public function desgloseCategoria(Request $request, string $codigo): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->obtenerDesgloseCategoria($empCodigo, $almActivo, $codigo)
        );
    }

    /** GET /api/almacenes/catalogo/desglose/grupo/{id} */
    public function desgloseGrupo(Request $request, string $id): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');
        $idRaw = trim($id);

        if ($idRaw === '' || !ctype_digit($idRaw) || (int) $idRaw <= 0) {
            throw new HttpException(400, 'Identificador de grupo no válido.');
        }

        return response()->json(
            $this->service->obtenerDesgloseGrupo($empCodigo, $almActivo, (int) $idRaw)
        );
    }

    /** GET /api/almacenes/catalogo/item/{codigo} */
    public function consultarItem(Request $request, string $codigo): JsonResponse
    {
        $empCodigo = (string) $request->attributes->get('empresa');
        $almActivo = (string) $request->attributes->get('almacen');

        return response()->json(
            $this->service->consultarItem($empCodigo, $almActivo, $codigo)
        );
    }
}
