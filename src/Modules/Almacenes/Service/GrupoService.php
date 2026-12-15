<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Service;

use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\StockRepository;
use RuntimeException;

/**
 * Servicio de negocio para gestión de grupos de categorías (Materia Prima).
 */
class GrupoService
{
    public function __construct(private StockRepository $repositorio)
    {
    }

    public function obtenerDatosModal(string $empCodigo, string $almActivo, ?int $idGrupo): array
    {
        $grupo = null;
        if ($idGrupo !== null && $idGrupo > 0) {
            $grupo = $this->repositorio->obtenerGrupoCompleto($empCodigo, $almActivo, $idGrupo);
            if ($grupo === null) {
                throw new RuntimeException('El grupo solicitado no existe.');
            }
            $grupo['stock_minimo'] = normalizarStock($grupo['stock_minimo'] ?? 0);
        }

        $categorias = $this->repositorio->listarCategoriasDisponiblesParaGrupo($empCodigo, $almActivo, $idGrupo);
        foreach ($categorias as &$cat) {
            $cat['stock_formateado'] = formatearStockCantidad((float) $cat['stock_actual'], (string) $cat['unidad_medida']);
        }
        unset($cat);

        return [
            'exito' => true,
            'grupo' => $grupo,
            'categorias' => $categorias,
        ];
    }

    public function crear(string $empCodigo, string $almActivo, array $datos): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        $stockMinimo = str_replace(',', '', trim((string) ($datos['stock_minimo'] ?? '0')));
        $disponible = isset($datos['disponible']) && (string) $datos['disponible'] === '0' ? 0 : 1;
        $categoriasSel = is_array($datos['categorias'] ?? null) ? $datos['categorias'] : [];

        $creado = $this->repositorio->crearGrupoConCategorias(
            $empCodigo,
            $almActivo,
            $nombre,
            $stockMinimo,
            $disponible,
            $categoriasSel
        );

        $this->aplicarSeleccionesPendientes($empCodigo, $almActivo, $datos['selecciones_articulos'] ?? null);

        return [
            'exito' => true,
            'grupo' => $creado,
            'mensaje' => "Grupo '{$creado['nombre']}' creado correctamente con {$creado['cant_categorias']} "
                . ($creado['cant_categorias'] === 1 ? 'categoría' : 'categorías') . '.',
        ];
    }

    public function actualizar(string $empCodigo, string $almActivo, int $idGrupo, array $datos): array
    {
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        $stockMinimo = str_replace(',', '', trim((string) ($datos['stock_minimo'] ?? '0')));
        $disponible = isset($datos['disponible']) && (string) $datos['disponible'] === '0' ? 0 : 1;
        $categoriasSel = is_array($datos['categorias'] ?? null) ? $datos['categorias'] : [];

        $actualizado = $this->repositorio->actualizarGrupoConCategorias(
            $empCodigo,
            $almActivo,
            $idGrupo,
            $nombre,
            $stockMinimo,
            $disponible,
            $categoriasSel
        );

        $this->aplicarSeleccionesPendientes($empCodigo, $almActivo, $datos['selecciones_articulos'] ?? null);

        return [
            'exito' => true,
            'grupo' => $actualizado,
            'mensaje' => "Grupo '{$actualizado['nombre']}' actualizado correctamente.",
        ];
    }

    public function asignarCategoria(string $empCodigo, string $almActivo, string $linCodigo, ?int $idGrupo): array
    {
        $linLimpio = trim($linCodigo);
        $res = $this->repositorio->asignarCategoriaAGrupo($empCodigo, $linLimpio, $almActivo, $idGrupo);
        $msg = $res['id_grupo'] !== null
            ? "Categoría {$linLimpio} asignada al grupo '{$res['grupo_nombre']}'."
            : "Categoría {$linLimpio} quitada del grupo.";

        return [
            'exito' => true,
            'resultado' => $res,
            'mensaje' => $msg,
        ];
    }

    private function aplicarSeleccionesPendientes(string $empCodigo, string $almActivo, mixed $raw): void
    {
        if (!$this->repositorio->tieneTablaCategoriaArticulo() || empty($raw)) {
            return;
        }

        $selDec = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (is_array($selDec) && !empty($selDec)) {
            $this->repositorio->guardarSeleccionArticulosCategoria($empCodigo, $almActivo, $selDec);
        }
    }
}
