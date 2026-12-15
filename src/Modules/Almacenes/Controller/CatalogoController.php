<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Controller;

use Manue\SistemaNotificaciones\Modules\Almacenes\Service\CatalogoService;
use Manue\SistemaNotificaciones\Shared\Http\HttpException;
use Manue\SistemaNotificaciones\Shared\Http\Request;

/**
 * Controlador REST del catálogo maestro y desgloses por categoría o grupo (GET).
 */
class CatalogoController
{
    public function __construct(private CatalogoService $service)
    {
    }

    /** GET /api/almacenes/catalogo */
    public function listar(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');

        return $this->service->listarCatalogoPaginado($empCodigo, $almActivo, $request->allQuery());
    }

    /** GET /api/almacenes/catalogo/desglose/categoria/{codigo} */
    public function desgloseCategoria(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');
        $codigo = $request->param('codigo');

        return $this->service->obtenerDesgloseCategoria($empCodigo, $almActivo, $codigo);
    }

    /** GET /api/almacenes/catalogo/desglose/grupo/{id} */
    public function desgloseGrupo(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');
        $idRaw = trim($request->param('id'));
        if ($idRaw === '' || !ctype_digit($idRaw) || (int) $idRaw <= 0) {
            throw new HttpException('Identificador de grupo no válido.', 400);
        }

        return $this->service->obtenerDesgloseGrupo($empCodigo, $almActivo, (int) $idRaw);
    }

    /** GET /api/almacenes/catalogo/item/{codigo} */
    public function consultarItem(Request $request): array
    {
        $empCodigo = (string) $request->getAttribute('empresa');
        $almActivo = (string) $request->getAttribute('almacen');
        $codigo = $request->param('codigo');

        return $this->service->consultarItem($empCodigo, $almActivo, $codigo);
    }
}
