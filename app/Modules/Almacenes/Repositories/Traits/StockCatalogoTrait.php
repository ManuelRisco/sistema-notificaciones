<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Repositories\Traits;

use RuntimeException;

/**
 * Consultas del catálogo maestro del ERP (artículos y categorías) y desglose por categoría.
 */
trait StockCatalogoTrait
{
    /**
     * Indica si la categoría existe en el maestro (mae_linea).
     * No filtra por lin_status porque en el ERP las líneas operativas pueden tener lin_status = 0.
     */
    public function existeCategoria(string $linCodigo): bool
    {
        $linLimpio = trim($linCodigo);
        if ($linLimpio === '') {
            return false;
        }

        $sql = "
            SELECT 1 AS existe
            FROM [{$this->database}].dbo.mae_linea
            WHERE lin_codigo = CAST(? AS VARCHAR(3));
        ";

        return $this->consultarFila($sql, [$linLimpio]) !== null;
    }

    /**
     * Nombre de la categoría en el maestro (mae_linea). Devuelve '' si no existe.
     */
    public function obtenerNombreCategoria(string $linCodigo): string
    {
        $linLimpio = trim($linCodigo);
        if ($linLimpio === '') {
            return '';
        }

        $sql = "
            SELECT RTRIM(lin_nombre) AS lin_nombre
            FROM [{$this->database}].dbo.mae_linea
            WHERE lin_codigo = CAST(? AS VARCHAR(3));
        ";

        $fila = $this->consultarFila($sql, [$linLimpio]);

        return $fila ? trim((string) ($fila['lin_nombre'] ?? '')) : '';
    }

    /**
     * Datos del maestro de una categoría (mae_linea) con su stock físico consolidado en los almacenes del grupo.
     * Devuelve null si la categoría no existe en mae_linea.
     */
    public function obtenerCategoriaConStock(string $empresa, string $almacen, string $linCodigo): ?array
    {
        $db = $this->database;
        $linLimpio = trim($linCodigo);
        if ($linLimpio === '') {
            return null;
        }

        $almLimpio = trim($almacen);
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almLimpio);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $stock = $this->expresionStock();

        $usarControl = $this->tieneTablaCategoriaArticulo();
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $joinControl = '';
        $paramsControl = [];
        if ($usarControl) {
            $joinControl = "
                LEFT JOIN [{$db}].dbo.{$tablaCatArt} ca
                    ON ca.emp_codigo = m.emp_codigo
                    AND ca.lin_codigo = m.lin_codigo
                    AND ca.alm_codigo = CAST(? AS CHAR(3))
                    AND ca.art_codigo = m.art_codigo";
            $paramsControl = [$almLimpio];
        }
        $condOrigenArticulo = $usarControl
            ? "((m.tar_codigo = '002' AND m.art_status = 1) OR ca.art_codigo IS NOT NULL OR mv.art_codigo IS NOT NULL)"
            : "((m.tar_codigo = '002' AND m.art_status = 1) OR mv.art_codigo IS NOT NULL)";

        $sql = "
            ;WITH MovimientosPorArticulo AS
            (
                SELECT
                    a.emp_codigo,
                    a.art_codigo,
                    {$stock} AS stock_art
                FROM [{$db}].dbo.mae_articulo m
                INNER JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = m.emp_codigo
                    AND a.art_codigo = m.art_codigo
                INNER JOIN [{$db}].dbo.log_cabmov b
                    ON b.emp_codigo = a.emp_codigo
                    AND b.mov_id = a.mov_id
                    AND {$filtroMov['sql']}
                WHERE m.emp_codigo = CAST(? AS CHAR(3))
                  AND m.lin_codigo = CAST(? AS CHAR(3))
                  AND b.mov_flag <> 'A'
                  AND b.mov_fecemi <= GETDATE()
                GROUP BY
                    a.emp_codigo,
                    a.art_codigo
            ),
            StockCalculado AS
            (
                SELECT
                    m.lin_codigo,
                    SUM(ISNULL(mv.stock_art, 0)) AS stock_actual,
                    COUNT(DISTINCT m.art_codigo) AS cant_articulos,
                    COUNT(DISTINCT CASE WHEN ISNULL(mv.stock_art, 0) > 0 THEN m.art_codigo END) AS cant_articulos_con_stock,
                    CASE
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) IS NULL THEN ''
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) = MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                            THEN MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                        ELSE 'MIX'
                    END AS unidad_medida
                FROM [{$db}].dbo.mae_articulo m
                LEFT JOIN MovimientosPorArticulo mv
                    ON mv.emp_codigo = m.emp_codigo
                    AND mv.art_codigo = m.art_codigo
                {$joinControl}
                LEFT JOIN [{$db}].dbo.mae_cabumedida d
                    ON d.ume_codigo = m.ume_codigo
                WHERE m.emp_codigo = CAST(? AS CHAR(3))
                  AND m.lin_codigo = CAST(? AS CHAR(3))
                  AND {$condOrigenArticulo}
                GROUP BY m.lin_codigo
            )
            SELECT
                RTRIM(l.lin_codigo) AS lin_codigo,
                RTRIM(l.lin_nombre) AS art_nombre,
                RTRIM(l.lin_nombre) AS categoria,
                '' AS fam_nombre,
                '' AS tfa_nombre,
                ISNULL(s.unidad_medida, '') AS unidad_medida,
                ISNULL(s.cant_articulos, 0) AS cant_articulos,
                s.stock_actual
            FROM [{$db}].dbo.mae_linea l
            LEFT JOIN StockCalculado s
                ON s.lin_codigo = l.lin_codigo
            WHERE l.lin_codigo = CAST(? AS VARCHAR(3));
        ";

        $fila = $this->consultarFila(
            $sql,
            array_merge(
                $filtroMov['params'],
                [$empresa, $linLimpio],
                $paramsControl,
                [$empresa, $linLimpio, $linLimpio]
            )
        );

        return ($fila && isset($fila['art_nombre'])) ? $fila : null;
    }

    /**
     * Lista todos los artículos de una categoría con su stock desglosado por cada almacén físico del grupo.
     *
     * @return array<int, array{
     *     art_codigo: string,
     *     art_nombre: string,
     *     unidad_medida: string,
     *     fam_nombre: string,
     *     tfa_nombre: string,
     *     stock_por_almacen: array<string, float>,
     *     stock_actual: float
     * }>
     */
    public function listarArticulosPorCategoria(
        string $empresa,
        string $almacen,
        string $linCodigo,
        bool $soloActivos = false
    ): array {
        $linLimpio = trim($linCodigo);
        if ($linLimpio === '') {
            return [];
        }

        $agrupado = $this->listarArticulosPorCategorias($empresa, $almacen, [$linLimpio], $soloActivos);

        return $agrupado[$linLimpio] ?? [];
    }

    /**
     * Lista los artículos desglosados por almacén físico para múltiples categorías en una sola consulta SQL.
     * Devuelve un mapa lin_codigo => lista de artículos (con la misma estructura que listarArticulosPorCategoria).
     *
     * @param string[] $linCodigos
     * @return array<string, array<int, array{
     *     art_codigo: string,
     *     art_nombre: string,
     *     unidad_medida: string,
     *     fam_nombre: string,
     *     tfa_nombre: string,
     *     estado_articulo: string,
     *     fecha_deteccion: ?string,
     *     fecha_revision: ?string,
     *     stock_por_almacen: array<string, float>,
     *     stock_actual: float
     * }>>
     */
    public function listarArticulosPorCategorias(
        string $empresa,
        string $almacen,
        array $linCodigos,
        bool $soloActivos = false,
        bool $soloConStock = false
    ): array {
        $codigosLimpios = array_values(array_unique(array_filter(
            array_map(static fn(mixed $c): string => trim((string) $c), $linCodigos),
            static fn(string $c): bool => $c !== ''
        )));

        if (empty($codigosLimpios)) {
            return [];
        }

        $db = $this->database;
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almacen);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $stock = $this->expresionStock();
        $sumaCostoDolar = $this->expresionSumaCostoDolar();
        $cntCostoDolar = $this->expresionConteoCostoDolar();
        $placeholdersCat = implode(', ', array_fill(0, count($codigosLimpios), 'CAST(? AS CHAR(3))'));

        $usarControl = $this->tieneTablaCategoriaArticulo();
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $selectControl = $usarControl
            ? "ISNULL(ca.estado, '') AS estado_articulo, ca.fecha_deteccion, ca.fecha_revision"
            : "'' AS estado_articulo, NULL AS fecha_deteccion, NULL AS fecha_revision";
        $joinControl = '';
        $groupByControl = '';
        $paramsControl = [];

        if ($usarControl) {
            $joinTipo = $soloActivos ? 'INNER JOIN' : 'LEFT JOIN';
            $condEstado = $soloActivos ? "AND ca.estado = 'ACTIVO'" : '';
            $joinControl = "
            {$joinTipo} [{$db}].dbo.{$tablaCatArt} ca
                ON ca.emp_codigo = m.emp_codigo
                AND ca.lin_codigo = m.lin_codigo
                AND ca.alm_codigo = CAST(? AS CHAR(3))
                AND ca.art_codigo = m.art_codigo
                {$condEstado}";
            $groupByControl = ", ISNULL(ca.estado, ''), ca.fecha_deteccion, ca.fecha_revision";
            $paramsControl = [trim($almacen)];
        }

        $condOrigenArticulo = $usarControl && !$soloActivos
            ? "((m.tar_codigo = '002' AND m.art_status = 1) OR ca.art_codigo IS NOT NULL OR b.mov_id IS NOT NULL)"
            : "((m.tar_codigo = '002' AND m.art_status = 1) OR b.mov_id IS NOT NULL)";

        $sql = "
            ;WITH {$this->cteOrdenCostoSql()}
            SELECT
                RTRIM(m.lin_codigo) AS lin_codigo,
                RTRIM(m.art_codigo) AS art_codigo,
                ISNULL(RTRIM(b.alm_codigo), '') AS alm_codigo,
                RTRIM(m.art_nombre) AS art_nombre,
                ISNULL(RTRIM(d.ume_abrv), '') AS unidad_medida,
                ISNULL(RTRIM(f.fam_nombre), '') AS fam_nombre,
                ISNULL(RTRIM(tf.tfa_nombre), '') AS tfa_nombre,
                {$selectControl},
                ISNULL({$stock}, 0) AS stock_alm,
                {$sumaCostoDolar} AS suma_costo_dolar,
                {$cntCostoDolar} AS cnt_costo_dolar
            FROM [{$db}].dbo.mae_articulo m
            {$joinControl}
            {$this->joinsMaestro('m')}
            LEFT JOIN [{$db}].dbo.log_detmov a
                ON a.emp_codigo = m.emp_codigo
                AND a.art_codigo = m.art_codigo
            LEFT JOIN [{$db}].dbo.log_cabmov b
                ON b.emp_codigo = a.emp_codigo
                AND b.mov_id = a.mov_id
                AND {$filtroMov['sql']}
                AND b.mov_flag <> 'A'
                AND b.mov_fecemi <= GETDATE()
            {$this->joinOrdenCosto()}
            WHERE m.emp_codigo = CAST(? AS CHAR(3))
              AND m.lin_codigo IN ({$placeholdersCat})
              AND {$condOrigenArticulo}
            GROUP BY
                RTRIM(m.lin_codigo),
                RTRIM(m.art_codigo),
                ISNULL(RTRIM(b.alm_codigo), ''),
                RTRIM(m.art_nombre),
                ISNULL(RTRIM(d.ume_abrv), ''),
                ISNULL(RTRIM(f.fam_nombre), ''),
                ISNULL(RTRIM(tf.tfa_nombre), '')
                {$groupByControl}
            ORDER BY
                RTRIM(m.lin_codigo) ASC,
                RTRIM(m.art_codigo) ASC,
                ISNULL(RTRIM(b.alm_codigo), '') ASC;
        ";

        $filas = $this->consultar(
            $sql,
            array_merge($paramsControl, $filtroMov['params'], [$empresa], $codigosLimpios),
            'No se pudo consultar el desglose de artículos de las categorías'
        );

        $agrupado = $this->agruparDesglosePorCategoria($filas, $almacenesConsulta);

        if (!$soloConStock) {
            return $agrupado;
        }

        foreach ($agrupado as $linCod => $arts) {
            $agrupado[$linCod] = array_values(array_filter(
                $arts,
                static fn(array $a): bool => (float) ($a['stock_actual'] ?? 0.0) > 0.0
            ));
        }

        return $agrupado;
    }

    /**
     * Lista únicamente los artículos con stock físico mayor a cero desglosados por almacén para las categorías indicadas.
     *
     * @param string[] $linCodigos
     */
    public function listarArticulosConStockPorCategorias(
        string $empresa,
        string $almacen,
        array $linCodigos,
        bool $soloActivos = true
    ): array {
        return $this->listarArticulosPorCategorias($empresa, $almacen, $linCodigos, $soloActivos, true);
    }

    /**
     * Pivotea y ordena filas de stock por almacén en un mapa lin_codigo => lista de artículos.
     *
     * @param array<int, array<string, mixed>> $filas
     * @param string[]                         $almacenesConsulta
     * @return array<string, array<int, array{
     *     art_codigo: string,
     *     art_nombre: string,
     *     unidad_medida: string,
     *     fam_nombre: string,
     *     tfa_nombre: string,
     *     estado_articulo: string,
     *     fecha_deteccion: ?string,
     *     fecha_revision: ?string,
     *     stock_por_almacen: array<string, float>,
     *     stock_actual: float
     * }>>
     */
    private function agruparDesglosePorCategoria(
        array $filas,
        array $almacenesConsulta
    ): array {
        $porCategoria = [];

        foreach ($filas as $fila) {
            $linCod = trim((string) ($fila['lin_codigo'] ?? ''));
            $artCod = trim((string) ($fila['art_codigo'] ?? ''));
            if ($linCod === '' || $artCod === '') {
                continue;
            }

            if (!isset($porCategoria[$linCod][$artCod])) {
                $porCategoria[$linCod][$artCod] = array_merge([
                    'art_codigo' => $artCod,
                    'art_nombre' => trim((string) ($fila['art_nombre'] ?? '')),
                    'unidad_medida' => trim((string) ($fila['unidad_medida'] ?? '')),
                    'fam_nombre' => trim((string) ($fila['fam_nombre'] ?? '')),
                    'tfa_nombre' => trim((string) ($fila['tfa_nombre'] ?? '')),
                    'estado_articulo' => strtoupper(trim((string) ($fila['estado_articulo'] ?? ''))),
                    'fecha_deteccion' => self::formatearFechaValor($fila['fecha_deteccion'] ?? null),
                    'fecha_revision' => self::formatearFechaValor($fila['fecha_revision'] ?? null),
                ], self::inicializarMetricasAlmacen($almacenesConsulta));
            }

            self::acumularMetricasAlmacen(
                $porCategoria[$linCod][$artCod],
                trim((string) ($fila['alm_codigo'] ?? '')),
                (float) ($fila['stock_alm'] ?? 0),
                (float) ($fila['suma_costo_dolar'] ?? 0),
                (int) ($fila['cnt_costo_dolar'] ?? 0)
            );
        }

        $prioridadEstado = static fn(string $est): int => match ($est) {
            'PENDIENTE' => 0,
            'EXCLUIDO' => 2,
            default => 1,
        };

        $resultado = [];
        foreach ($porCategoria as $linCod => $mapaArticulos) {
            $lista = array_values($mapaArticulos);
            usort($lista, static function (array $a, array $b) use ($prioridadEstado): int {
                $pA = $prioridadEstado((string) ($a['estado_articulo'] ?? ''));
                $pB = $prioridadEstado((string) ($b['estado_articulo'] ?? ''));
                if ($pA !== $pB) {
                    return $pA <=> $pB;
                }

                $cmpStock = $b['stock_actual'] <=> $a['stock_actual'];
                if ($cmpStock !== 0) {
                    return $cmpStock;
                }

                return strcmp($a['art_codigo'], $b['art_codigo']);
            });
            $resultado[$linCod] = $lista;
        }

        return $resultado;
    }

    /**
     * Indica si el artículo existe en el maestro (mae_articulo).
     */
    public function existeArticulo(string $empresa, string $articulo): bool
    {
        $sql = "
            SELECT 1 AS existe
            FROM [{$this->database}].dbo.mae_articulo
            WHERE emp_codigo = ? AND art_codigo = ?;
        ";

        return $this->consultarFila($sql, [$empresa, $articulo]) !== null;
    }

    /**
     * Nombre del artículo en el maestro. Devuelve '' si no existe.
     */
    public function obtenerNombreArticulo(string $empresa, string $articulo): string
    {
        $sql = "
            SELECT RTRIM(art_nombre) AS art_nombre
            FROM [{$this->database}].dbo.mae_articulo
            WHERE emp_codigo = ? AND art_codigo = ?;
        ";

        $fila = $this->consultarFila($sql, [$empresa, $articulo]);

        return $fila ? trim((string) ($fila['art_nombre'] ?? '')) : '';
    }

    /**
     * Datos del maestro de un artículo con su stock físico consolidado en los almacenes del grupo.
     * Devuelve null si el artículo no existe en el maestro.
     */
    public function obtenerArticuloConStock(string $empresa, string $almacen, string $articulo): ?array
    {
        $db = $this->database;
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almacen);
        $cte = $this->cteStockArticulo($almacenesConsulta);

        $sql = "
            {$cte['sql']}
            SELECT
                {$this->columnasMaestro()},
                s.stock_actual
            FROM [{$db}].dbo.mae_articulo m
            {$this->joinsMaestro('m')}
            LEFT JOIN StockCalculado s
                ON s.emp_codigo = m.emp_codigo
                AND s.art_codigo = m.art_codigo
            WHERE m.emp_codigo = ? AND m.art_codigo = ?;
        ";

        $fila = $this->consultarFila(
            $sql,
            array_merge($cte['params'], [$empresa, $articulo, $empresa, $articulo])
        );

        return ($fila && isset($fila['art_nombre'])) ? $fila : null;
    }

    /**
     * Construye CTE, FROM/JOIN y parámetros compartidos para consultas del catálogo de artículos
     * considerando todos los almacenes de consulta asociados al almacén lógico.
     *
     * @return array{cte: string, fromJoins: string, params: array}
     */
    private function construirBaseCatalogo(string $empresa, string $almacen): array
    {
        $db = $this->database;
        $stock = $this->expresionStock();
        $almLimpio = trim($almacen);
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almLimpio);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $tabla = self::TABLA_ARTICULO;

        $cte = "
            ;WITH StockCalculado AS
            (
                SELECT
                    a.emp_codigo,
                    a.art_codigo,
                    {$stock} AS stock_actual
                FROM [{$db}].dbo.log_detmov a
                INNER JOIN [{$db}].dbo.log_cabmov b
                    ON a.mov_id = b.mov_id
                    AND {$filtroMov['sql']}
                WHERE a.emp_codigo = ?
                  AND b.mov_flag <> 'A'
                  AND b.mov_fecemi <= GETDATE()
                GROUP BY
                    a.emp_codigo,
                    a.art_codigo
            ),
            ArticulosObjetivo AS
            (
                SELECT emp_codigo, art_codigo FROM StockCalculado
                UNION
                SELECT emp_codigo, art_codigo
                FROM [{$db}].dbo.{$tabla}
                WHERE emp_codigo = ? AND alm_codigo = ?
            )
        ";

        $fromJoins = "
            FROM ArticulosObjetivo obj
            INNER JOIN [{$db}].dbo.mae_articulo m
                ON m.emp_codigo = obj.emp_codigo
                AND m.art_codigo = obj.art_codigo
            {$this->joinsMaestro('m')}
            LEFT JOIN StockCalculado s
                ON s.emp_codigo = obj.emp_codigo
                AND s.art_codigo = obj.art_codigo
            LEFT JOIN [{$db}].dbo.{$tabla} c
                ON c.emp_codigo = obj.emp_codigo
                AND c.alm_codigo = ?
                AND c.art_codigo = obj.art_codigo
        ";

        $params = array_merge(
            $filtroMov['params'],
            [$empresa, $empresa, $almLimpio, $almLimpio]
        );

        return [
            'cte' => $cte,
            'fromJoins' => $fromJoins,
            'params' => $params,
        ];
    }

    /**
     * Construye CTE, FROM/JOIN y parámetros compartidos para el catálogo de categorías (mae_linea).
     *
     * @return array{cte: string, fromJoins: string, params: array}
     */
    private function construirBaseCatalogoCategoria(string $empresa, string $almacen): array
    {
        $db = $this->database;
        $stock = $this->expresionStock();
        $almLimpio = trim($almacen);
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almLimpio);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $tabla = self::TABLA_CATEGORIA;
        $tablaGrupo = self::TABLA_GRUPO;

        $usarControl = $this->tieneTablaCategoriaArticulo();
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $joinControl = '';
        $paramsControl = [];
        if ($usarControl) {
            $joinControl = "
                LEFT JOIN [{$db}].dbo.{$tablaCatArt} ca
                    ON ca.emp_codigo = m.emp_codigo
                    AND ca.lin_codigo = m.lin_codigo
                    AND ca.alm_codigo = CAST(? AS CHAR(3))
                    AND ca.art_codigo = m.art_codigo";
            $paramsControl = [$almLimpio];
        }
        $condOrigenArticulo = $usarControl
            ? "((m.tar_codigo = '002' AND m.art_status = 1) OR ca.art_codigo IS NOT NULL OR mv.art_codigo IS NOT NULL)"
            : "((m.tar_codigo = '002' AND m.art_status = 1) OR mv.art_codigo IS NOT NULL)";

        $cte = "
            ;WITH MovimientosPorArticulo AS
            (
                SELECT
                    a.emp_codigo,
                    a.art_codigo,
                    {$stock} AS stock_art
                FROM [{$db}].dbo.log_cabmov b
                INNER JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = b.emp_codigo
                    AND a.mov_id = b.mov_id
                WHERE b.emp_codigo = CAST(? AS CHAR(3))
                  AND {$filtroMov['sql']}
                  AND b.mov_flag <> 'A'
                  AND b.mov_fecemi <= GETDATE()
                GROUP BY
                    a.emp_codigo,
                    a.art_codigo
            ),
            StockCalculado AS
            (
                SELECT
                    m.lin_codigo,
                    SUM(ISNULL(mv.stock_art, 0)) AS stock_actual,
                    COUNT(DISTINCT m.art_codigo) AS cant_articulos,
                    COUNT(DISTINCT CASE WHEN ISNULL(mv.stock_art, 0) > 0 THEN m.art_codigo END) AS cant_articulos_con_stock,
                    CASE
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) IS NULL THEN ''
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) = MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                            THEN MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                        ELSE 'MIX'
                    END AS unidad_medida
                FROM [{$db}].dbo.mae_articulo m
                LEFT JOIN MovimientosPorArticulo mv
                    ON mv.emp_codigo = m.emp_codigo
                    AND mv.art_codigo = m.art_codigo
                {$joinControl}
                LEFT JOIN [{$db}].dbo.mae_cabumedida d
                    ON d.ume_codigo = m.ume_codigo
                WHERE m.emp_codigo = CAST(? AS CHAR(3))
                  AND m.lin_codigo IS NOT NULL
                  AND m.lin_codigo <> ''
                  AND {$condOrigenArticulo}
                GROUP BY m.lin_codigo
            )
        ";

        $fromJoins = "
            FROM [{$db}].dbo.mae_linea l
            LEFT JOIN StockCalculado s
                ON s.lin_codigo = l.lin_codigo
            LEFT JOIN [{$db}].dbo.{$tabla} c
                ON c.emp_codigo = CAST(? AS CHAR(3))
                AND c.alm_codigo = CAST(? AS CHAR(3))
                AND c.lin_codigo = l.lin_codigo
            LEFT JOIN [{$db}].dbo.{$tablaGrupo} gr
                ON gr.id_grupo = c.id_grupo
        ";

        $params = array_merge(
            [$empresa],
            $filtroMov['params'],
            $paramsControl,
            [$empresa, $empresa, $almLimpio]
        );

        return [
            'cte' => $cte,
            'fromJoins' => $fromJoins,
            'params' => $params,
        ];
    }

    /**
     * Catálogo paginado de artículos o categorías disponibles para configurar en un almacén,
     * con búsqueda, filtro opcional solo con stock y ordenamiento.
     *
     * @param array $filtros Claves opcionales: busqueda (string), solo_stock (bool), art_actual (string).
     * @param string $orden  defecto | desc | asc
     * @return array{items: array<int, array>, total: int, pagina: int, por_pagina: int, total_paginas: int}
     * @throws RuntimeException Si la consulta falla.
     */
    public function listarCatalogoPaginado(
        string $empresa,
        string $almacen,
        array $filtros = [],
        string $orden = 'defecto',
        int $pagina = 1,
        int $porPagina = 10
    ): array {
        if ($this->esPorCategoria($almacen)) {
            $base = $this->construirBaseCatalogoCategoria($empresa, $almacen);
            $params = $base['params'];
            $condiciones = ['(s.lin_codigo IS NOT NULL OR c.lin_codigo IS NOT NULL)'];

            $artActual = trim((string) ($filtros['art_actual'] ?? ''));
            $soloStock = !empty($filtros['solo_stock']);
            $busqueda = (string) ($filtros['busqueda'] ?? '');

            if ($artActual !== '') {
                $condiciones[] = '(c.disponible IS NULL OR c.disponible <> 1 OR l.lin_codigo = CAST(? AS VARCHAR(3)))';
                $params[] = $artActual;
            } else {
                $condiciones[] = '(c.disponible IS NULL OR c.disponible <> 1)';
            }

            if ($soloStock) {
                $condiciones[] = 'ISNULL(s.stock_actual, 0) > 0';
            }

            $clausulaBusqueda = $this->construirClausulasBusqueda(
                $busqueda,
                [
                    'RTRIM(l.lin_codigo)',
                    "ISNULL(RTRIM(l.lin_nombre), '')",
                    "ISNULL(RTRIM(gr.nombre), '')",
                ],
                $params
            );
            if ($clausulaBusqueda !== null) {
                $condiciones[] = $clausulaBusqueda;
            }

            $where = 'WHERE ' . implode(' AND ', $condiciones);

            $orderBy = match ($orden) {
                'desc' => 'ORDER BY ISNULL(s.stock_actual, 0) DESC, l.lin_codigo ASC',
                'asc'  => 'ORDER BY ISNULL(s.stock_actual, 0) ASC, l.lin_codigo ASC',
                default => 'ORDER BY l.lin_codigo ASC',
            };

            $sqlConteo = "
                {$base['cte']}
                SELECT COUNT(*) AS total
                {$base['fromJoins']}
                {$where};
            ";

            $sqlDatos = "
                {$base['cte']}
                SELECT
                    RTRIM(l.lin_codigo) AS art_codigo,
                    RTRIM(l.lin_codigo) AS lin_codigo,
                    RTRIM(l.lin_nombre) AS art_nombre,
                    ISNULL(s.unidad_medida, '') AS unidad_medida,
                    RTRIM(l.lin_nombre) AS categoria,
                    '' AS fam_nombre,
                    '' AS tfa_nombre,
                    ISNULL(s.cant_articulos, 0) AS cant_articulos,
                    ISNULL(s.cant_articulos_con_stock, 0) AS cant_articulos_con_stock,
                    s.stock_actual,
                    c.disponible,
                    c.id_grupo,
                    gr.nombre AS grupo_nombre,
                    COUNT(*) OVER() AS total_registros
                {$base['fromJoins']}
                {$where}
                {$orderBy}
                OFFSET ? ROWS FETCH NEXT ? ROWS ONLY;
            ";

            return $this->ejecutarConsultaPaginadaVentana(
                $sqlDatos,
                $sqlConteo,
                $params,
                $pagina,
                $porPagina,
                'Error al consultar el catálogo de categorías'
            );
        }

        $base = $this->construirBaseCatalogo($empresa, $almacen);
        $params = $base['params'];
        $condiciones = [];

        $artActual = trim((string) ($filtros['art_actual'] ?? ''));
        $soloStock = !empty($filtros['solo_stock']);
        $busqueda = (string) ($filtros['busqueda'] ?? '');

        if ($artActual !== '') {
            $condiciones[] = '(c.disponible IS NULL OR c.disponible <> 1 OR RTRIM(m.art_codigo) = ?)';
            $params[] = $artActual;
        } else {
            $condiciones[] = '(c.disponible IS NULL OR c.disponible <> 1)';
        }

        if ($soloStock) {
            $condiciones[] = 'ISNULL(s.stock_actual, 0) > 0';
        }

        $clausulaBusqueda = $this->construirClausulasBusqueda(
            $busqueda,
            [
                'RTRIM(m.art_codigo)',
                "ISNULL(RTRIM(m.art_nombre), '')",
                "ISNULL(RTRIM(l.lin_nombre), '')",
                "ISNULL(RTRIM(f.fam_nombre), '')",
                "ISNULL(RTRIM(tf.tfa_nombre), '')",
            ],
            $params
        );
        if ($clausulaBusqueda !== null) {
            $condiciones[] = $clausulaBusqueda;
        }

        $where = 'WHERE ' . implode(' AND ', $condiciones);

        $orderBy = match ($orden) {
            'desc' => 'ORDER BY ISNULL(s.stock_actual, 0) DESC, m.art_codigo ASC',
            'asc'  => 'ORDER BY ISNULL(s.stock_actual, 0) ASC, m.art_codigo ASC',
            default => 'ORDER BY m.art_codigo ASC',
        };

        $sqlConteo = "
            {$base['cte']}
            SELECT COUNT(*) AS total
            {$base['fromJoins']}
            {$where};
        ";

        $sqlDatos = "
            {$base['cte']}
            SELECT
                RTRIM(m.art_codigo) AS art_codigo,
                {$this->columnasMaestro()},
                s.stock_actual,
                c.disponible
            {$base['fromJoins']}
            {$where}
            {$orderBy}
            OFFSET ? ROWS FETCH NEXT ? ROWS ONLY;
        ";

        return $this->ejecutarConsultaPaginada(
            $sqlConteo,
            $sqlDatos,
            $params,
            $pagina,
            $porPagina,
            'Error al consultar el catálogo de artículos'
        );
    }
}
