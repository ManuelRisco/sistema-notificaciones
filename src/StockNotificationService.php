<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones;

use RuntimeException;
use Throwable;

class StockNotificationService
{
    private StockAlertService $stockAlertService;
    private EmailService $emailService;
    private StockRepository $repository;

    public function __construct(
        StockAlertService $stockAlertService,
        EmailService $emailService,
        StockRepository $repository
    ) {
        $this->stockAlertService = $stockAlertService;
        $this->emailService = $emailService;
        $this->repository = $repository;
    }

    /**
     * Procesa el inventario y agrupa las alertas
     * en un solo correo por cada almacén independiente.
     *
     * @param bool $modoSimulacion
     * true  = no modifica SQL ni envía correos.
     * false = actualiza SQL y envía el correo agrupado.
     * @param string|null $almacenFiltro
     * null = procesa todos los almacenes configurados.
     * string = procesa exclusivamente el almacén indicado.
     */
    public function ejecutar(bool $modoSimulacion = false, ?string $almacenFiltro = null): array
    {
        $almacenNormalizado = $this->validarAlmacenFiltro($almacenFiltro);

        // Detectar artículos nuevos en almacenes configurados por categoría (ej. 001 Materia Prima)
        // antes de calcular el stock consolidado, para que entren como PENDIENTE sin alterar alertas.
        $almacenesCategoria = $this->obtenerAlmacenesCategoriaARevisar($almacenNormalizado);
        $deteccionNuevos = $this->detectarYAgruparArticulosNuevos($almacenesCategoria, !$modoSimulacion);
        $nuevosPorAlmacen = $deteccionNuevos['por_almacen'];
        $totalNuevosPendientes = $deteccionNuevos['total'];

        // Analizar los artículos y actualizar banderas solamente cuando no estamos simulando.
        $resultados = $this->stockAlertService->procesar(
            !$modoSimulacion,
            $almacenNormalizado
        );

        $resumen = $this->prepararPendientes($resultados);
        $resultados = $resumen['resultados'];
        $pendientesPorAlmacen = $resumen['pendientes_por_almacen'];

        $metricasEnvio = [
            'correos_enviados' => 0,
            'correos_fallidos' => 0,
            'articulos_notificados' => 0,
            'articulos_nuevos_notificados' => 0,
            'errores_actualizacion_banderas' => 0,
            'estado_nuevos_por_almacen' => [],
        ];

        // En producción, enviar un correo agrupado por cada almacén que tenga alertas o artículos nuevos pendientes.
        if (!$modoSimulacion && (!empty($pendientesPorAlmacen) || !empty($nuevosPorAlmacen))) {
            $metricasEnvio = $this->despacharCorreosPorAlmacen(
                $pendientesPorAlmacen,
                $nuevosPorAlmacen,
                $resultados
            );
        }

        return [
            'modo_simulacion' => $modoSimulacion,
            'total_articulos' => count($resultados),
            'articulos_pendientes' => $resumen['articulos_pendientes'],
            'articulos_notificados' => $metricasEnvio['articulos_notificados'],
            'articulos_nuevos_pendientes' => $totalNuevosPendientes,
            'articulos_nuevos_notificados' => $metricasEnvio['articulos_nuevos_notificados'],
            'articulos_nuevos_por_almacen' => $nuevosPorAlmacen,
            'estado_nuevos_por_almacen' => $metricasEnvio['estado_nuevos_por_almacen'],
            'correos_enviados' => $metricasEnvio['correos_enviados'],
            'correos_fallidos' => $metricasEnvio['correos_fallidos'],
            'errores_actualizacion_banderas' => $metricasEnvio['errores_actualizacion_banderas'],
            'resultados' => $resultados
        ];
    }

    /**
     * Obtiene los códigos de almacenes configurados en modo categoría que entran en esta ejecución.
     *
     * @return string[]
     */
    private function obtenerAlmacenesCategoriaARevisar(?string $almacenNormalizado): array
    {
        if (!function_exists('esMonitoreoPorCategoria')) {
            return [];
        }

        if ($almacenNormalizado !== null) {
            return esMonitoreoPorCategoria($almacenNormalizado) ? [$almacenNormalizado] : [];
        }

        if (!function_exists('getAlmacenesSoportados')) {
            return [];
        }

        $lista = [];
        foreach (array_keys(getAlmacenesSoportados()) as $codAlm) {
            $codLimpio = trim((string) $codAlm);
            if ($codLimpio !== '' && esMonitoreoPorCategoria($codLimpio)) {
                $lista[] = $codLimpio;
            }
        }

        return $lista;
    }

    /**
     * Detecta nuevos artículos en ERP y recupera todos los PENDIENTE no notificados por almacén.
     *
     * @param string[] $almacenesCategoria
     * @return array{
     *     por_almacen: array<string, array<int, array<string, mixed>>>,
     *     total: int
     * }
     */
    private function detectarYAgruparArticulosNuevos(array $almacenesCategoria, bool $persistir): array
    {
        $porAlmacen = [];
        $total = 0;

        if (empty($almacenesCategoria) || !$this->repository->tieneTablaCategoriaArticulo()) {
            return ['por_almacen' => $porAlmacen, 'total' => 0];
        }

        foreach ($almacenesCategoria as $almCat) {
            $detectados = $this->repository->detectarArticulosNuevosCategoria($almCat, $persistir);
            $pendientesNoNotificados = $this->repository->listarArticulosPendientesPorAlmacen($almCat, true);

            if ($persistir) {
                $combinados = $pendientesNoNotificados;
            } else {
                $combinados = $pendientesNoNotificados;
                $vistos = [];
                foreach ($pendientesNoNotificados as $itemExistente) {
                    $clave = trim((string) ($itemExistente['lin_codigo'] ?? '')) . '|'
                        . trim((string) ($itemExistente['art_codigo'] ?? ''));
                    $vistos[$clave] = true;
                }
                foreach ($detectados as $itemNuevo) {
                    $clave = trim((string) ($itemNuevo['lin_codigo'] ?? '')) . '|'
                        . trim((string) ($itemNuevo['art_codigo'] ?? ''));
                    if (!isset($vistos[$clave])) {
                        $vistos[$clave] = true;
                        $combinados[] = $itemNuevo;
                    }
                }
            }

            if (!empty($combinados)) {
                $porAlmacen[$almCat] = $combinados;
                $total += count($combinados);
            }
        }

        return [
            'por_almacen' => $porAlmacen,
            'total' => $total,
        ];
    }

    private function validarAlmacenFiltro(?string $almacenFiltro): ?string
    {
        if ($almacenFiltro === null || trim($almacenFiltro) === '') {
            return null;
        }

        $almacen = trim($almacenFiltro);
        if (function_exists('esAlmacenSoportado') && !esAlmacenSoportado($almacen)) {
            throw new RuntimeException("El almacén '{$almacen}' no está soportado en la configuración.");
        }

        return $almacen;
    }

    private function prepararPendientes(array $resultados): array
    {
        $articulosPendientes = 0;
        $pendientesPorAlmacen = [];

        foreach ($resultados as $indice => $articulo) {
            $resultados[$indice]['correo_enviado'] = false;
            $resultados[$indice]['error_correo'] = null;
            $resultados[$indice]['error_actualizacion_bandera'] = null;
            $resultados[$indice]['band_correo_actualizada'] = false;

            if ($articulo['correo_pendiente']) {
                $alm = trim((string) ($articulo['alm_codigo'] ?? ''));
                if ($alm !== '') {
                    $pendientesPorAlmacen[$alm][] = [
                        'indice' => $indice,
                        'articulo' => $articulo
                    ];
                }
                $articulosPendientes++;
            }
        }

        return [
            'resultados' => $resultados,
            'pendientes_por_almacen' => $pendientesPorAlmacen,
            'articulos_pendientes' => $articulosPendientes,
        ];
    }

    private function despacharCorreosPorAlmacen(
        array $pendientesPorAlmacen,
        array $nuevosPorAlmacen,
        array &$resultados
    ): array {
        $correosEnviados = 0;
        $correosFallidos = 0;
        $articulosNotificados = 0;
        $articulosNuevosNotificados = 0;
        $erroresBanderas = 0;
        $estadoNuevosPorAlmacen = [];

        $almacenesADespachar = array_values(array_unique(array_merge(
            array_keys($pendientesPorAlmacen),
            array_keys($nuevosPorAlmacen)
        )));

        foreach ($almacenesADespachar as $almCodigo) {
            $itemsAlmacen = $pendientesPorAlmacen[$almCodigo] ?? [];
            $nuevosDelAlmacen = $nuevosPorAlmacen[$almCodigo] ?? [];

            $articulosDelAlmacen = array_column($itemsAlmacen, 'articulo');
            $indicesDelAlmacen = array_column($itemsAlmacen, 'indice');

            try {
                $opcionesCorreo = $this->construirOpcionesCorreo(
                    $almCodigo,
                    $articulosDelAlmacen,
                    $nuevosDelAlmacen
                );

                if (!empty($articulosDelAlmacen)) {
                    $enviado = $this->emailService->enviarAlertasPorAlmacen(
                        $almCodigo,
                        $articulosDelAlmacen,
                        null,
                        $opcionesCorreo
                    );
                    if (!$enviado) {
                        throw new RuntimeException(
                            "No se confirmó el envío del correo agrupado para el almacén {$almCodigo}."
                        );
                    }

                    $correosEnviados++;
                    $articulosNotificados += count($articulosDelAlmacen);
                    $erroresBanderas += $this->marcarArticulosNotificados($indicesDelAlmacen, $resultados);

                    if (!empty($nuevosDelAlmacen)) {
                        $marcaNuevos = $this->marcarNuevosNotificadosSafe($almCodigo, $nuevosDelAlmacen);
                        $articulosNuevosNotificados += $marcaNuevos['notificados'];
                        $erroresBanderas += $marcaNuevos['errores'];
                        $estadoNuevosPorAlmacen[$almCodigo] = $marcaNuevos['estado'];
                    }
                } elseif (!empty($nuevosDelAlmacen)) {
                    $enviado = $this->emailService->enviarAlertaArticulosNuevos(
                        $almCodigo,
                        $nuevosDelAlmacen,
                        null,
                        $opcionesCorreo
                    );
                    if (!$enviado) {
                        throw new RuntimeException(
                            "No se confirmó el envío de notificación de artículos nuevos para el almacén {$almCodigo}."
                        );
                    }

                    $correosEnviados++;
                    $marcaNuevos = $this->marcarNuevosNotificadosSafe($almCodigo, $nuevosDelAlmacen);
                    $articulosNuevosNotificados += $marcaNuevos['notificados'];
                    $erroresBanderas += $marcaNuevos['errores'];
                    $estadoNuevosPorAlmacen[$almCodigo] = $marcaNuevos['estado'];
                }
            } catch (Throwable $e) {
                $correosFallidos++;
                foreach ($indicesDelAlmacen as $indice) {
                    $resultados[$indice]['error_correo'] = $e->getMessage();
                }
                if (!empty($nuevosDelAlmacen)) {
                    $estadoNuevosPorAlmacen[$almCodigo] = [
                        'enviado' => false,
                        'notificados' => 0,
                        'error' => $e->getMessage(),
                    ];
                }
            }
        }

        return [
            'correos_enviados' => $correosEnviados,
            'correos_fallidos' => $correosFallidos,
            'articulos_notificados' => $articulosNotificados,
            'articulos_nuevos_notificados' => $articulosNuevosNotificados,
            'errores_actualizacion_banderas' => $erroresBanderas,
            'estado_nuevos_por_almacen' => $estadoNuevosPorAlmacen,
        ];
    }

    /**
     * Marca notificado = 1 en dbo.cfg_categoria_articulo para los artículos recién incluidos en el correo.
     *
     * @param array<int, array<string, mixed>> $nuevosDelAlmacen
     * @return array{notificados: int, errores: int, estado: array<string, mixed>}
     */
    private function marcarNuevosNotificadosSafe(string $almCodigo, array $nuevosDelAlmacen): array
    {
        $empDefecto = function_exists('getEmpresaDefecto') ? getEmpresaDefecto() : '001';
        $paresPorEmpresa = [];

        foreach ($nuevosDelAlmacen as $nuevo) {
            $emp = trim((string) ($nuevo['emp_codigo'] ?? $empDefecto));
            $lin = trim((string) ($nuevo['lin_codigo'] ?? ''));
            $art = trim((string) ($nuevo['art_codigo'] ?? ''));
            if ($lin === '' || $art === '') {
                continue;
            }
            $paresPorEmpresa[$emp][] = [
                'lin_codigo' => $lin,
                'art_codigo' => $art,
            ];
        }

        $totalNotificados = 0;
        $errores = 0;
        $ultimoError = null;

        foreach ($paresPorEmpresa as $empCod => $pares) {
            try {
                $actualizados = $this->repository->marcarArticulosNuevosNotificados(
                    $empCod,
                    $almCodigo,
                    $pares
                );
                $totalNotificados += max($actualizados, count($pares));
            } catch (Throwable $e) {
                $errores++;
                $ultimoError = $e->getMessage();
            }
        }

        return [
            'notificados' => $totalNotificados,
            'errores' => $errores,
            'estado' => [
                'enviado' => $errores === 0,
                'notificados' => $totalNotificados,
                'error' => $ultimoError,
            ],
        ];
    }

    /**
     * Prepara el contexto del almacén y, cuando aplica monitoreo por categoría,
     * consulta en lote el desglose de artículos de las categorías en alerta.
     *
     * @param array<int, array<string, mixed>> $articulosDelAlmacen
     * @param array<int, array<string, mixed>> $nuevosDelAlmacen
     * @return array<string, mixed>
     */
    private function construirOpcionesCorreo(
        string $almCodigo,
        array $articulosDelAlmacen,
        array $nuevosDelAlmacen = []
    ): array {
        $esPorCategoria = function_exists('esMonitoreoPorCategoria') && esMonitoreoPorCategoria($almCodigo);
        $desglosePorCategoria = [];

        if ($esPorCategoria) {
            $codigosPorEmpresa = [];
            foreach ($articulosDelAlmacen as $articulo) {
                $empCod = trim((string) ($articulo['emp_codigo'] ?? ''));
                if ($empCod === '') {
                    continue;
                }

                // Si es un grupo, recolectar todas las categorías que lo integran
                if (($articulo['modo_monitoreo'] ?? '') === 'grupo' && !empty($articulo['categorias_codigos'])) {
                    foreach ($articulo['categorias_codigos'] as $codCatGrupo) {
                        $codLimpio = trim((string) $codCatGrupo);
                        if ($codLimpio !== '') {
                            $codigosPorEmpresa[$empCod][$codLimpio] = $codLimpio;
                        }
                    }
                    continue;
                }

                $catCod = trim((string) ($articulo['art_codigo'] ?? ''));
                if ($catCod !== '') {
                    $codigosPorEmpresa[$empCod][$catCod] = $catCod;
                }
            }

            foreach ($codigosPorEmpresa as $empCod => $mapaCodigos) {
                $lote = $this->repository->listarArticulosPorCategorias(
                    $empCod,
                    $almCodigo,
                    array_values($mapaCodigos),
                    true
                );
                foreach ($lote as $linCod => $arts) {
                    $desglosePorCategoria[$linCod] = $arts;
                }
            }
        }

        return [
            'desglose_por_categoria' => $desglosePorCategoria,
            'articulos_nuevos_pendientes' => $nuevosDelAlmacen,
            'almacenes_consulta' => function_exists('getAlmacenesConsulta')
                ? getAlmacenesConsulta($almCodigo)
                : [$almCodigo],
            'almacenes_nombres' => function_exists('getNombresAlmacenesConsulta')
                ? getNombresAlmacenesConsulta($almCodigo)
                : [],
            'base_datos' => function_exists('getDatabaseName') ? getDatabaseName() : '',
            'adjuntar_excel' => true,
        ];
    }

    private function marcarArticulosNotificados(array $indicesDelAlmacen, array &$resultados): int
    {
        $errores = 0;

        foreach ($indicesDelAlmacen as $indice) {
            $articulo = $resultados[$indice];
            $resultados[$indice]['correo_enviado'] = true;
            $resultados[$indice]['correo_pendiente'] = false;

            try {
                $this->repository->marcarCorreoEnviado(
                    $articulo['emp_codigo'],
                    $articulo['art_codigo'],
                    $articulo['alm_codigo']
                );
                $resultados[$indice]['band_correo_actualizada'] = true;
            } catch (Throwable $e) {
                $resultados[$indice]['error_actualizacion_bandera'] = $e->getMessage();
                $errores++;
            }
        }

        return $errores;
    }
}
