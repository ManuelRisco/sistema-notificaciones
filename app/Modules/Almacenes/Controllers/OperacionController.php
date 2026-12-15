<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Controllers;

use App\Modules\Almacenes\Services\OperacionAlmacenService;
use App\Modules\Auth\Models\ErpUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Controlador REST de operaciones: ejecución manual de alertas y descarga de reportes Excel (POST).
 */
class OperacionController
{
    public function __construct(private OperacionAlmacenService $service)
    {
    }

    /** POST /api/almacenes/alertas/ejecutar */
    public function ejecutarAlertas(Request $request): JsonResponse
    {
        $almActivo = (string) $request->attributes->get('almacen');
        $user = $request->user();
        $esAdminGlobal = $user instanceof ErpUser && $user->esAdministradorGlobal();
        $almSolicitado = $request->input('almacen');

        return response()->json(
            $this->service->ejecutarRevisionManual(
                is_string($almSolicitado) ? $almSolicitado : null,
                $almActivo,
                $esAdminGlobal
            )
        );
    }

    /** POST /api/almacenes/reportes/excel */
    public function exportarExcel(Request $request): Response
    {
        $almActivo = (string) $request->attributes->get('almacen');
        $user = $request->user();
        $esAdminGlobal = $user instanceof ErpUser && $user->esAdministradorGlobal();
        $usuarioArr = $user instanceof ErpUser ? $user->toArray() : null;
        $almSolicitado = $request->input('almacen');

        $archivo = $this->service->generarReporteExcel(
            is_string($almSolicitado) ? $almSolicitado : null,
            $almActivo,
            $esAdminGlobal,
            $request->all(),
            $usuarioArr
        );

        return response($archivo['contenido'], 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $archivo['nombre_archivo'] . '"',
            'Content-Length' => (string) strlen($archivo['contenido']),
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
