<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Controller;

use Manue\SistemaNotificaciones\Modules\Almacenes\Service\OperacionAlmacenService;
use Manue\SistemaNotificaciones\Shared\Http\JsonResponse;
use Manue\SistemaNotificaciones\Shared\Http\Request;

/**
 * Controlador REST de operaciones: ejecución manual de alertas y descarga de reportes Excel (POST).
 */
class OperacionController
{
    public function __construct(private OperacionAlmacenService $service)
    {
    }

    /** POST /api/almacenes/alertas/ejecutar */
    public function ejecutarAlertas(Request $request): array
    {
        $almActivo = (string) $request->getAttribute('almacen');
        $usuario = $request->getAttribute('usuario');
        $esAdminGlobal = is_array($usuario) && function_exists('usuarioEsAdministradorGlobal') && usuarioEsAdministradorGlobal($usuario);
        $almSolicitado = $request->body('almacen');

        return $this->service->ejecutarRevisionManual(
            $almSolicitado !== null ? (string) $almSolicitado : null,
            $almActivo,
            $esAdminGlobal
        );
    }

    /** POST /api/almacenes/reportes/excel */
    public function exportarExcel(Request $request): void
    {
        $almActivo = (string) $request->getAttribute('almacen');
        $usuario = $request->getAttribute('usuario');
        $esAdminGlobal = is_array($usuario) && function_exists('usuarioEsAdministradorGlobal') && usuarioEsAdministradorGlobal($usuario);
        $almSolicitado = $request->body('almacen');

        $archivo = $this->service->generarReporteExcel(
            $almSolicitado !== null ? (string) $almSolicitado : null,
            $almActivo,
            $esAdminGlobal,
            $request->allBody(),
            is_array($usuario) ? $usuario : null
        );

        JsonResponse::download(
            $archivo['contenido'],
            $archivo['nombre_archivo'],
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
    }
}
