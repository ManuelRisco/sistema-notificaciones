<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Repository;

use Manue\SistemaNotificaciones\Shared\Repository\BaseSqlRepository;
use RuntimeException;
use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits\StockAlertaTrait;
use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits\StockCatalogoTrait;
use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits\StockCategoriaArticuloTrait;
use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits\StockConfigCrudTrait;
use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits\StockGrupoTrait;
use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits\StockListadoTrait;
use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits\StockSqlBaseTrait;

class StockRepository extends BaseSqlRepository
{

    use StockSqlBaseTrait;
    use StockAlertaTrait;
    use StockListadoTrait;
    use StockConfigCrudTrait;
    use StockCatalogoTrait;
    use StockGrupoTrait;
    use StockCategoriaArticuloTrait;

    private const TABLA_ARTICULO = 'cfg_alerta_stock_articulo';
    private const TABLA_CATEGORIA = 'cfg_alerta_stock_categoria';
    private const TABLA_GRUPO = 'cfg_grupo';
    private const TABLA_CAT_ARTICULO = 'cfg_categoria_articulo';

    private ?bool $tablaCatArticuloExiste = null;

    /**
     * Indica si la tabla de control de artículos por categoría existe en la BD activa.
     */
    public function tieneTablaCategoriaArticulo(): bool
    {
        if ($this->tablaCatArticuloExiste !== null) {
            return $this->tablaCatArticuloExiste;
        }

        $tabla = self::TABLA_CAT_ARTICULO;
        $fila = $this->consultarFila(
            "SELECT CASE WHEN OBJECT_ID(N'[{$this->database}].dbo.{$tabla}', N'U') IS NOT NULL THEN 1 ELSE 0 END AS existe;",
            []
        );
        $this->tablaCatArticuloExiste = !empty($fila['existe']);

        return $this->tablaCatArticuloExiste;
    }

    /**
     * Indica si el almacén indicado opera en modo de monitoreo por categoría.
     */
    private function esPorCategoria(string $almCodigo): bool
    {
        return function_exists('esMonitoreoPorCategoria') && esMonitoreoPorCategoria($almCodigo);
    }

    /**
     * Resuelve la lista de códigos de almacén del ERP a consultar para un almacén lógico.
     *
     * @return string[]
     */
    private function resolverAlmacenesConsulta(string $almCodigo): array
    {
        if (function_exists('getAlmacenesConsulta')) {
            $lista = getAlmacenesConsulta($almCodigo);
            if (!empty($lista)) {
                return $lista;
            }
        }

        $limpio = trim($almCodigo);
        return $limpio !== '' ? [$limpio] : [];
    }

    /**
     * Construye una cláusula SQL parametrizada para filtrar una columna por uno o varios almacenes.
     * Genera `columna = ?` si hay un solo almacén o `columna IN (?, ?, ...)` si hay más de uno.
     *
     * @param string   $columna   Columna SQL a filtrar (ej.: 'b.alm_codigo').
     * @param string[] $almacenes Códigos de almacén a incluir.
     * @return array{sql: string, params: string[]}
     */
    private function construirCondicionAlmacenes(string $columna, array $almacenes): array
    {
        $limpios = array_values(array_unique(array_filter(
            array_map(static fn(mixed $c): string => trim((string) $c), $almacenes),
            static fn(string $c): bool => $c !== ''
        )));

        if (empty($limpios)) {
            throw new RuntimeException('Debe especificarse al menos un código de almacén para filtrar.');
        }

        if (count($limpios) === 1) {
            return [
                'sql' => "{$columna} = CAST(? AS CHAR(3))",
                'params' => $limpios,
            ];
        }

        $placeholders = implode(', ', array_fill(0, count($limpios), 'CAST(? AS CHAR(3))'));

        return [
            'sql' => "{$columna} IN ({$placeholders})",
            'params' => $limpios,
        ];
    }
}
