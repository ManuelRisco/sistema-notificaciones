<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Service;

use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\StockRepository;
use RuntimeException;

/**
 * Servicio de negocio para control y revisión de artículos nuevos en categorías (PENDIENTE/ACTIVO/EXCLUIDO).
 */
class CategoriaArticuloService
{
    public function __construct(private StockRepository $repositorio)
    {
    }

    public function listarPendientes(string $empCodigo, string $almActivo, bool $detectar = true): array
    {
        $almacenesConsulta = getAlmacenesConsulta($almActivo);
        $almacenesNombres = getNombresAlmacenesConsulta($almActivo);

        if (!$this->repositorio->tieneTablaCategoriaArticulo()) {
            return [
                'exito' => true,
                'tabla_disponible' => false,
                'total' => 0,
                'almacenes' => $almacenesConsulta,
                'almacenes_nombres' => $almacenesNombres,
                'articulos' => [],
                'conteos' => ['total' => 0, 'por_categoria' => [], 'por_grupo' => [], 'detalle' => []],
            ];
        }

        if ($detectar) {
            $this->repositorio->detectarArticulosNuevosCategoria($almActivo, true);
        }

        $pendientes = $this->repositorio->listarArticulosPendientesPorAlmacen($almActivo, false);
        $articulosFormateados = [];

        foreach ($pendientes as $art) {
            $umeArt = trim((string) ($art['unidad_medida'] ?? ''));
            $stockPorAlmFmt = formatearStockPorAlmacenJson($art, $almacenesConsulta, $umeArt, false);
            $stockTotalArt = (float) ($art['stock_actual'] ?? 0.0);
            $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                ? (float) $art['costo_dolar']
                : null;

            $articulosFormateados[] = [
                'emp_codigo' => (string) ($art['emp_codigo'] ?? $empCodigo),
                'alm_codigo' => (string) ($art['alm_codigo'] ?? $almActivo),
                'lin_codigo' => (string) ($art['lin_codigo'] ?? ''),
                'lin_nombre' => (string) ($art['lin_nombre'] ?? ''),
                'id_grupo' => $art['id_grupo'] !== null ? (int) $art['id_grupo'] : null,
                'grupo_nombre' => $art['grupo_nombre'] ?? null,
                'art_codigo' => (string) ($art['art_codigo'] ?? ''),
                'art_nombre' => (string) ($art['art_nombre'] ?? ''),
                'unidad_medida' => $umeArt,
                'estado' => (string) ($art['estado'] ?? 'PENDIENTE'),
                'notificado' => (int) ($art['notificado'] ?? 0),
                'fecha_deteccion' => (string) ($art['fecha_deteccion'] ?? ''),
                'stock_por_almacen' => $stockPorAlmFmt,
                'stock_actual' => $stockTotalArt,
                'stock_formateado' => formatearStockCantidad($stockTotalArt, $umeArt),
                'costo_dolar' => $costoArt,
                'costo_dolar_formateado' => formatearCostoDolar($costoArt, '-'),
            ];
        }

        return [
            'exito' => true,
            'tabla_disponible' => true,
            'total' => count($articulosFormateados),
            'almacenes' => $almacenesConsulta,
            'almacenes_nombres' => $almacenesNombres,
            'articulos' => $articulosFormateados,
            'conteos' => $this->repositorio->contarPendientesPorEntidad($almActivo),
        ];
    }

    public function cambiarEstadoUno(
        string $empCodigo,
        string $almActivo,
        string $linCodigo,
        string $artCodigo,
        string $nuevoEstado
    ): array {
        $this->asegurarTablaDisponible();

        $linLimpio = trim($linCodigo);
        $artLimpio = trim($artCodigo);
        $estadoNorm = strtoupper(trim($nuevoEstado));

        if ($linLimpio === '' || $artLimpio === '' || $estadoNorm === '') {
            throw new RuntimeException('Faltan datos obligatorios para actualizar el estado del artículo.');
        }

        $resultado = $this->repositorio->actualizarEstadoArticuloCategoria(
            $empCodigo,
            $almActivo,
            $linLimpio,
            $artLimpio,
            $estadoNorm
        );
        $conteos = $this->repositorio->contarPendientesPorEntidad($almActivo);

        $etiquetaAccion = match ($estadoNorm) {
            'ACTIVO' => 'aprobado e incluido en el cálculo de stock',
            'EXCLUIDO' => 'excluido del cálculo de stock',
            default => 'actualizado',
        };

        return [
            'exito' => true,
            'estado' => $estadoNorm,
            'resultado' => $resultado,
            'conteos' => $conteos,
            'mensaje' => "Artículo {$artLimpio} {$etiquetaAccion} correctamente.",
        ];
    }

    public function cambiarEstadoLote(
        string $empCodigo,
        string $almActivo,
        mixed $articulosRaw,
        string $nuevoEstado
    ): array {
        $this->asegurarTablaDisponible();

        $estadoNorm = strtoupper(trim($nuevoEstado));
        if ($estadoNorm === '') {
            throw new RuntimeException('Debe indicar el nuevo estado a aplicar.');
        }

        if (is_string($articulosRaw)) {
            $decodificados = json_decode($articulosRaw, true);
            $articulosRaw = is_array($decodificados) ? $decodificados : [];
        }

        if (!is_array($articulosRaw) || empty($articulosRaw)) {
            throw new RuntimeException('No se especificaron artículos para actualizar.');
        }

        $pares = [];
        foreach ($articulosRaw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $lin = trim((string) ($item['lin_codigo'] ?? ''));
            $art = trim((string) ($item['art_codigo'] ?? ''));
            if ($lin !== '' && $art !== '') {
                $pares[] = [
                    'lin_codigo' => $lin,
                    'art_codigo' => $art,
                ];
            }
        }

        if (empty($pares)) {
            throw new RuntimeException('Ninguno de los artículos enviados es válido.');
        }

        $actualizados = $this->repositorio->actualizarEstadoArticulosEnLote(
            $empCodigo,
            $almActivo,
            $pares,
            $estadoNorm
        );
        $conteos = $this->repositorio->contarPendientesPorEntidad($almActivo);

        $etiquetaLote = match ($estadoNorm) {
            'ACTIVO' => 'aprobado(s) e incluido(s) en el cálculo de stock',
            'EXCLUIDO' => 'excluido(s) del cálculo de stock',
            default => 'actualizado(s)',
        };

        return [
            'exito' => true,
            'estado' => $estadoNorm,
            'actualizados' => $actualizados,
            'conteos' => $conteos,
            'mensaje' => "{$actualizados} artículo(s) {$etiquetaLote} correctamente.",
        ];
    }

    public function guardarSeleccion(string $empCodigo, string $almActivo, mixed $seleccionRaw): array
    {
        $this->asegurarTablaDisponible();

        if (is_string($seleccionRaw)) {
            $decodificados = json_decode($seleccionRaw, true);
            $seleccionRaw = is_array($decodificados) ? $decodificados : [];
        }

        if (!is_array($seleccionRaw) || empty($seleccionRaw)) {
            throw new RuntimeException('No se recibieron artículos para guardar la selección.');
        }

        $res = $this->repositorio->guardarSeleccionArticulosCategoria($empCodigo, $almActivo, $seleccionRaw);
        $conteos = $this->repositorio->contarPendientesPorEntidad($almActivo);

        $txtActivos = $res['activos'] === 1 ? '1 activo' : "{$res['activos']} activos";
        $txtExcluidos = $res['excluidos'] === 1 ? '1 excluido' : "{$res['excluidos']} excluidos";

        return [
            'exito' => true,
            'actualizados' => $res['actualizados'],
            'activos' => $res['activos'],
            'excluidos' => $res['excluidos'],
            'conteos' => $conteos,
            'mensaje' => "Selección guardada: {$txtActivos}, {$txtExcluidos}.",
        ];
    }

    private function asegurarTablaDisponible(): void
    {
        if (!$this->repositorio->tieneTablaCategoriaArticulo()) {
            throw new RuntimeException(
                'La tabla dbo.cfg_categoria_articulo aún no existe en la base de datos.'
            );
        }
    }
}
