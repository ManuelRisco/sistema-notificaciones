<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Services;

use App\Modules\Almacenes\Repositories\StockRepository;
use DateTimeImmutable;
use RuntimeException;

/**
 * Servicio coordinador de operaciones operativas: revisión manual de alertas y exportación Excel.
 */
class OperacionAlmacenService
{
    public function __construct(
        private StockRepository $repositorio,
        private ExcelExportService $excelService,
        private AlertaRunnerService $alertaRunner
    ) {
    }

    /**
     * Ejecuta la revisión manual de stock reutilizando AlertaRunnerService (mismo mutex flock y logs).
     *
     * @return array<string, mixed>
     */
    public function ejecutarRevisionManual(?string $almacenSolicitado, string $almActivo, bool $esAdminGlobal): array
    {
        $almacenAProcesar = resolverAlmacenOperacionPost(
            $almacenSolicitado,
            $almActivo,
            $esAdminGlobal,
            'No tiene autorización para ejecutar el procesamiento de otro almacén.'
        );

        $datosProceso = $this->alertaRunner->ejecutar(false, $almacenAProcesar, false);
        $enCurso = !empty($datosProceso['en_curso']);

        $estadoCorreo = !$enCurso
            ? $this->construirEstadoCorreo($datosProceso)
            : [
                'estado_correo' => 'en_curso',
                'correo_estado_mensaje' => '',
            ];

        $respuesta = array_merge([
            'exito' => true,
            'en_curso' => $enCurso,
            'articulos_nuevos_pendientes' => !$enCurso
                ? (int) ($datosProceso['articulos_nuevos_pendientes'] ?? 0)
                : 0,
            'articulos_nuevos_notificados' => !$enCurso
                ? (int) ($datosProceso['articulos_nuevos_notificados'] ?? 0)
                : 0,
        ], $estadoCorreo);

        if ($enCurso) {
            $respuesta['mensaje'] = 'Ya existe una revisión de stock en ejecución en este momento.';
        }

        return $respuesta;
    }

    /**
     * Revisa stock actual y genera el binario .xlsx del almacén aplicando los filtros solicitados.
     *
     * @return array{contenido: string, nombre_archivo: string}
     */
    public function generarReporteExcel(
        ?string $almacenSolicitado,
        string $almActivo,
        bool $esAdminGlobal,
        array $filtrosRaw,
        ?array $usuario
    ): array {
        $almacenAExportar = resolverAlmacenOperacionPost(
            $almacenSolicitado,
            $almActivo,
            $esAdminGlobal,
            'No tiene autorización para exportar los datos de otro almacén.'
        );

        $esPorCategoria = esMonitoreoPorCategoria($almacenAExportar);
        $consultaExport = leerFiltrosYOrdenListado($filtrosRaw, $esPorCategoria, false);
        $filtros = $consultaExport['filtros'];
        $orden = $consultaExport['orden'];

        $usuarioEtiqueta = '';
        if (is_array($usuario)) {
            $uNom = trim((string) ($usuario['usr_nombre'] ?? ''));
            $uCod = trim((string) ($usuario['usr_codigo'] ?? ''));
            $usuarioEtiqueta = ($uNom !== '' && $uCod !== '' && strcasecmp($uNom, $uCod) !== 0)
                ? "{$uNom} ({$uCod})"
                : ($uNom !== '' ? $uNom : $uCod);
        }

        $this->revisarStockAntesDeExportar($almacenAExportar);

        $registros = $this->repositorio->listarConfiguracion($almacenAExportar, $filtros, $orden);

        if (empty($registros)) {
            throw new RuntimeException('La tabla está vacía. No hay registros para exportar a Excel.');
        }

        $desglosePorCategoria = [];
        if ($esPorCategoria) {
            $mapaCodigos = [];
            foreach ($registros as $reg) {
                if (!empty($reg['es_grupo']) && !empty($reg['categorias'])) {
                    foreach ($reg['categorias'] as $cg) {
                        $cCod = trim((string) ($cg['lin_codigo'] ?? ''));
                        if ($cCod !== '') {
                            $mapaCodigos[$cCod] = $cCod;
                        }
                    }
                } else {
                    $cCod = trim((string) ($reg['lin_codigo'] ?? $reg['art_codigo'] ?? ''));
                    if ($cCod !== '' && !str_starts_with(strtoupper($cCod), 'GRP')) {
                        $mapaCodigos[$cCod] = $cCod;
                    }
                }
            }
            $codigosCategorias = array_values($mapaCodigos);
            if (!empty($codigosCategorias)) {
                $desglosePorCategoria = $this->repositorio->listarArticulosPorCategorias(
                    getEmpresaDefecto(),
                    $almacenAExportar,
                    $codigosCategorias,
                    true
                );
            }
        }

        $articulosPendientes = ($esPorCategoria && $this->repositorio->tieneTablaCategoriaArticulo())
            ? $this->repositorio->listarArticulosPendientesPorAlmacen($almacenAExportar, false)
            : [];

        $momentoExportacion = new DateTimeImmutable();
        $nombreAlmacen = getNombreAlmacen($almacenAExportar);

        $contenidoXlsx = $this->excelService->generarReporteStock($registros, [
            'alm_codigo' => $almacenAExportar,
            'alm_nombre' => $nombreAlmacen,
            'almacenes_consulta' => getAlmacenesConsulta($almacenAExportar),
            'almacenes_nombres' => getNombresAlmacenesConsulta($almacenAExportar),
            'modo_monitoreo' => getModoMonitoreoAlmacen($almacenAExportar),
            'desglose_por_categoria' => $desglosePorCategoria,
            'articulos_pendientes' => $articulosPendientes,
            'base_datos' => getDatabaseName(),
            'usuario' => $usuarioEtiqueta,
            'fecha_exportacion' => $momentoExportacion->format('d/m/Y H:i:s'),
        ]);

        return [
            'contenido' => $contenidoXlsx,
            'nombre_archivo' => ExcelExportService::construirNombreArchivo(
                $almacenAExportar,
                $nombreAlmacen,
                $momentoExportacion
            ),
        ];
    }

    private function revisarStockAntesDeExportar(string $almCodigo): void
    {
        for ($intento = 1; $intento <= 3; $intento++) {
            $datosProceso = $this->alertaRunner->ejecutar(false, $almCodigo, false);
            if (empty($datosProceso['en_curso'])) {
                break;
            }
            if ($intento < 3) {
                usleep(1000000);
            }
        }
    }

    /** @return array{estado_correo: string, correo_estado_mensaje: string} */
    private function construirEstadoCorreo(array $datosProceso): array
    {
        $correosEnviados = (int) ($datosProceso['correos_enviados'] ?? 0);
        $correosFallidos = (int) ($datosProceso['correos_fallidos'] ?? 0);
        $erroresBanderas = (int) ($datosProceso['errores_actualizacion_banderas'] ?? 0);

        if ($correosFallidos > 0) {
            return [
                'estado_correo' => 'error',
                'correo_estado_mensaje' => 'Hubo un error al enviar el correo de notificación.',
            ];
        }

        if ($correosEnviados > 0 && $erroresBanderas > 0) {
            return [
                'estado_correo' => 'error',
                'correo_estado_mensaje' => 'Hubo un error al actualizar el estado de la notificación.',
            ];
        }

        if ($correosEnviados > 0) {
            return [
                'estado_correo' => 'enviado',
                'correo_estado_mensaje' => 'El correo de notificación se envió correctamente.',
            ];
        }

        return [
            'estado_correo' => 'ninguno',
            'correo_estado_mensaje' => '',
        ];
    }
}
