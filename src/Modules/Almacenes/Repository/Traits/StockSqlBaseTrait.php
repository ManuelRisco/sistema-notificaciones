<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits;

use RuntimeException;

/**
 * CTEs base, expresiones SQL reutilizables, helpers de consulta/ejecución y pivoteo de métricas.
 */
trait StockSqlBaseTrait
{
    /**
     * Columnas del maestro de artículos (alias: m) con sus catálogos relacionados.
     * Requiere incluir joinsMaestro().
     */
    private function columnasMaestro(): string
    {
        return "
            RTRIM(m.art_nombre) AS art_nombre,
            RTRIM(d.ume_abrv) AS unidad_medida,
            RTRIM(l.lin_nombre) AS categoria,
            RTRIM(f.fam_nombre) AS fam_nombre,
            RTRIM(tf.tfa_nombre) AS tfa_nombre
        ";
    }

    /**
     * JOINs del maestro de artículos hacia unidad de medida, línea, familia y tipo de familia.
     *
     * @param string $alias Alias de la tabla mae_articulo en la consulta.
     */
    private function joinsMaestro(string $alias = 'm'): string
    {
        $db = $this->database;

        return "
            LEFT JOIN [{$db}].dbo.mae_cabumedida d
                ON d.ume_codigo = {$alias}.ume_codigo

            LEFT JOIN [{$db}].dbo.mae_linea l
                ON l.lin_codigo = {$alias}.lin_codigo

            LEFT JOIN [{$db}].dbo.mae_familia f
                ON f.emp_codigo = {$alias}.emp_codigo
                AND f.tar_codigo = {$alias}.tar_codigo
                AND f.fam_codigo = {$alias}.fam_codigo

            LEFT JOIN [{$db}].dbo.mae_tpofamilia tf
                ON tf.emp_codigo = {$alias}.emp_codigo
                AND tf.tar_codigo = {$alias}.tar_codigo
                AND tf.fam_codigo = {$alias}.fam_codigo
                AND tf.tfa_codigo = {$alias}.tfa_codigo
        ";
    }

    /**
     * Expresión que calcula el stock físico (ingresos - salidas) de los movimientos.
     * Requiere los alias a = log_detmov y b = log_cabmov.
     * Ingresos - Salidas
     */
    private function expresionStock(): string
    {
        return "
            SUM(CASE WHEN b.mov_tipo = 'I' THEN a.mov_ctdmov ELSE 0 END)
            - SUM(CASE WHEN b.mov_tipo = 'S' THEN a.mov_ctdmov ELSE 0 END)
        ";
    }

    /**
     * CTE OrdenCosto: costo unitario en dólares por (empresa, orden de compra, artículo).
     * Considera órdenes no anuladas con ord_vunord > 0 tanto en dólares (mon_codigo = '002')
     * como en soles (mon_codigo = '001' con ord_vtc > 0, convertidas a USD dividiendo entre ord_vtc).
     * Si la orden es importación (ord_tipo = 'I'), suma 0.07 fijo al costo unitario en dólares
     * para evitar errores de digitación en ord_fctcos (ej. 0.7000 o 0.0007).
     * Pre-agrega por (emp_codigo, ord_id, art_codigo) para evitar duplicar movimientos de stock.
     */
    private function cteOrdenCostoSql(): string
    {
        $db = $this->database;

        return "
            OrdenCosto AS
            (
                SELECT
                    oc.emp_codigo,
                    oc.ord_id,
                    od.art_codigo,
                    AVG(
                        CASE
                            WHEN oc.mon_codigo = '001' AND oc.ord_vtc > 0
                                THEN CAST(od.ord_vunord AS DECIMAL(18, 6)) / CAST(oc.ord_vtc AS DECIMAL(18, 6))
                            ELSE CAST(od.ord_vunord AS DECIMAL(18, 6))
                        END
                        + CASE WHEN oc.ord_tipo = 'I' THEN CAST(0.07 AS DECIMAL(18, 6)) ELSE CAST(0 AS DECIMAL(18, 6)) END
                    ) AS costo_dolar_unit
                FROM [{$db}].dbo.log_cabordcom oc
                INNER JOIN [{$db}].dbo.log_detordcom od
                    ON od.emp_codigo = oc.emp_codigo
                    AND od.ord_id = oc.ord_id
                WHERE (
                    oc.mon_codigo = '002'
                    OR (oc.mon_codigo = '001' AND oc.ord_vtc > 0)
                )
                  AND oc.ord_flag <> 'A'
                  AND od.ord_vunord > 0
                GROUP BY
                    oc.emp_codigo,
                    oc.ord_id,
                    od.art_codigo
            )
        ";
    }

    /**
     * LEFT JOIN a OrdenCosto para ingresos por compra (tmo_codigo = '001', mov_tipo = 'I').
     */
    private function joinOrdenCosto(
        string $aliasDet = 'a',
        string $aliasCab = 'b',
        string $aliasCosto = 'oc_cos'
    ): string {
        return "
            LEFT JOIN OrdenCosto {$aliasCosto}
                ON {$aliasCosto}.emp_codigo = {$aliasCab}.emp_codigo
                AND {$aliasCosto}.ord_id = {$aliasCab}.ord_id
                AND {$aliasCosto}.art_codigo = {$aliasDet}.art_codigo
                AND {$aliasCab}.tmo_codigo = '001'
                AND {$aliasCab}.mov_tipo = 'I'
        ";
    }

    /**
     * Promedio de costo en dólares sobre ingresos por compra (USD y PEN convertidos con ord_vtc).
     */
    private function expresionCostoDolar(string $aliasCosto = 'oc_cos'): string
    {
        return "AVG({$aliasCosto}.costo_dolar_unit)";
    }

    /**
     * Suma de costo dólar válido para promedios ponderados exactos.
     */
    private function expresionSumaCostoDolar(string $aliasCosto = 'oc_cos'): string
    {
        return "SUM(CASE WHEN {$aliasCosto}.costo_dolar_unit IS NOT NULL THEN {$aliasCosto}.costo_dolar_unit ELSE 0 END)";
    }

    /**
     * Conteo de ingresos por compra con costo válido en dólares.
     */
    private function expresionConteoCostoDolar(string $aliasCosto = 'oc_cos'): string
    {
        return "SUM(CASE WHEN {$aliasCosto}.costo_dolar_unit IS NOT NULL THEN 1 ELSE 0 END)";
    }

    /**
     * CTE StockCalculado: stock físico consolidado de UN artículo en uno o más almacenes.
     * Devuelve el SQL del CTE y los parámetros de almacén (luego el llamador agrega empresa y artículo).
     * Stock real de 1 artículo puntual
     * 
     * @param string[] $almacenes Códigos de almacén del ERP a consolidar.
     * @return array{sql: string, params: string[]}
     */
    private function cteStockArticulo(array $almacenes): array
    {
        $db = $this->database;
        $stock = $this->expresionStock();
        $costoDolar = $this->expresionCostoDolar();
        $filtroAlm = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenes);

        $sql = "
            ;WITH {$this->cteOrdenCostoSql()},
            StockCalculado AS
            (
                SELECT
                    a.emp_codigo,
                    a.art_codigo,
                    {$stock} AS stock_actual,
                    {$costoDolar} AS costo_dolar
                FROM [{$db}].dbo.log_detmov a
                INNER JOIN [{$db}].dbo.log_cabmov b
                    ON b.emp_codigo = a.emp_codigo
                    AND a.mov_id = b.mov_id
                    AND {$filtroAlm['sql']}
                {$this->joinOrdenCosto()}
                WHERE a.emp_codigo = ?
                  AND a.art_codigo = ?
                  AND b.mov_flag <> 'A'
                  AND b.mov_fecemi <= GETDATE()
                GROUP BY
                    a.emp_codigo,
                    a.art_codigo
            )
        ";

        return [
            'sql' => $sql,
            'params' => $filtroAlm['params'],
        ];
    }

    /**
     * CTE reutilizable para calcular el stock físico consolidado de los artículos configurados.
     * Cuando se indica un almacén, filtra los movimientos por todos los almacenes de consulta
     * asociados (ej.: `b.alm_codigo IN (?, ?, ?)` para Materia Prima).
     * Cuando `$almCodigo` es null, aplica dinámicamente el mapeo de cada almacén compuesto configurado.
     * Stock real de artículos configurados
     * 
     * @return array{sql: string, params: string[]}
     */
    private function cteStockConfigurado(?string $almCodigo = null, string $condicionExtra = ''): array
    {
        $db = $this->database;
        $stock = $this->expresionStock();
        $params = [];
        $condicionCfg = '';

        if ($almCodigo !== null && trim($almCodigo) !== '') {
            $almLimpio = trim($almCodigo);
            $almacenesConsulta = $this->resolverAlmacenesConsulta($almLimpio);
            $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);

            $joinAlmacenSql = $filtroMov['sql'];
            $params = array_merge($filtroMov['params'], [$almLimpio]);
            $condicionCfg = 'AND cfg.alm_codigo = ?';
        } else {
            $ramasMulti = [];
            $codigosMulti = [];

            if (function_exists('getAlmacenesSoportados')) {
                foreach (array_keys(getAlmacenesSoportados()) as $codSop) {
                    $codStr = trim((string) $codSop);
                    $consulta = $this->resolverAlmacenesConsulta($codStr);
                    if (count($consulta) > 1 || (count($consulta) === 1 && $consulta[0] !== $codStr)) {
                        $condMov = $this->construirCondicionAlmacenes('b.alm_codigo', $consulta);
                        $ramasMulti[] = "(cfg.alm_codigo = ? AND {$condMov['sql']})";
                        $params[] = $codStr;
                        $params = array_merge($params, $condMov['params']);
                        $codigosMulti[] = $codStr;
                    }
                }
            }

            if (empty($ramasMulti)) {
                $joinAlmacenSql = 'b.alm_codigo = cfg.alm_codigo';
            } else {
                $notInPlaceholders = implode(', ', array_fill(0, count($codigosMulti), '?'));
                $ramasMulti[] = "(cfg.alm_codigo NOT IN ({$notInPlaceholders}) AND b.alm_codigo = cfg.alm_codigo)";
                $params = array_merge($params, $codigosMulti);
                $joinAlmacenSql = '(' . implode(' OR ', $ramasMulti) . ')';
            }
        }

        $tabla = self::TABLA_ARTICULO;
        $costoDolar = $this->expresionCostoDolar();

        $sql = "
            ;WITH {$this->cteOrdenCostoSql()},
            StockCalculado AS
            (
                SELECT
                    cfg.emp_codigo,
                    cfg.art_codigo,
                    cfg.alm_codigo,
                    {$stock} AS stock_actual,
                    {$costoDolar} AS costo_dolar
                FROM [{$db}].dbo.{$tabla} cfg
                INNER JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = cfg.emp_codigo
                    AND a.art_codigo = cfg.art_codigo
                INNER JOIN [{$db}].dbo.log_cabmov b
                    ON b.emp_codigo = a.emp_codigo
                    AND a.mov_id = b.mov_id
                    AND {$joinAlmacenSql}
                {$this->joinOrdenCosto()}
                WHERE b.mov_flag <> 'A'
                  AND b.mov_fecemi <= GETDATE()
                  {$condicionCfg}
                  {$condicionExtra}
                GROUP BY
                    cfg.emp_codigo,
                    cfg.art_codigo,
                    cfg.alm_codigo
            )
        ";

        return [
            'sql' => $sql,
            'params' => $params,
        ];
    }

    /**
     * CTE reutilizable para calcular el stock físico consolidado por categoría (mae_linea)
     * sumando todos los artículos de cada categoría a través de todos los almacenes asociados.
     * Stock real consolidado por categoría
     *
     * @return array{sql: string, params: array}
     */
    private function cteStockConfiguradoCategoria(string $almCodigo): array
    {
        $db = $this->database;
        $stock = $this->expresionStock();
        $costoDolar = $this->expresionCostoDolar();
        $sumaCostoDolar = $this->expresionSumaCostoDolar();
        $cntCostoDolar = $this->expresionConteoCostoDolar();
        $almLimpio = trim($almCodigo);
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almLimpio);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $tabla = self::TABLA_CATEGORIA;
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $joinControlArticulos = '';
        if ($this->tieneTablaCategoriaArticulo()) {
            $joinControlArticulos = "
                INNER JOIN [{$db}].dbo.{$tablaCatArt} ca
                    ON ca.emp_codigo = cfg.emp_codigo
                    AND ca.lin_codigo = cfg.lin_codigo
                    AND ca.alm_codigo = cfg.alm_codigo
                    AND ca.art_codigo = m.art_codigo
                    AND ca.estado = 'ACTIVO'";
        }

        $countArtExpr = $this->tieneTablaCategoriaArticulo()
            ? 'COUNT(*)'
            : 'SUM(tiene_mov)';

        $sql = "
            ;WITH {$this->cteOrdenCostoSql()},
            ArticulosStockCat AS
            (
                SELECT
                    cfg.emp_codigo,
                    cfg.lin_codigo,
                    cfg.alm_codigo,
                    m.art_codigo,
                    ISNULL({$stock}, 0) AS stock_art,
                    {$sumaCostoDolar} AS suma_costo_art,
                    {$cntCostoDolar} AS cnt_costo_art,
                    MAX(NULLIF(RTRIM(d.ume_abrv), '')) AS ume_abrv,
                    MAX(CASE WHEN b.mov_id IS NOT NULL THEN 1 ELSE 0 END) AS tiene_mov
                FROM [{$db}].dbo.{$tabla} cfg
                INNER JOIN [{$db}].dbo.mae_articulo m
                    ON m.emp_codigo = cfg.emp_codigo
                    AND m.lin_codigo = cfg.lin_codigo
                {$joinControlArticulos}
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
                LEFT JOIN [{$db}].dbo.mae_cabumedida d
                    ON d.ume_codigo = m.ume_codigo
                WHERE cfg.alm_codigo = CAST(? AS CHAR(3))
                GROUP BY
                    cfg.emp_codigo,
                    cfg.lin_codigo,
                    cfg.alm_codigo,
                    m.art_codigo
            ),
            StockCalculado AS
            (
                SELECT
                    emp_codigo,
                    lin_codigo,
                    alm_codigo,
                    SUM(stock_art) AS stock_actual,
                    CASE
                        WHEN SUM(cnt_costo_art) > 0
                            THEN SUM(suma_costo_art) / CAST(SUM(cnt_costo_art) AS DECIMAL(18, 6))
                        ELSE NULL
                    END AS costo_dolar,
                    SUM(suma_costo_art) AS suma_costo_dolar,
                    SUM(cnt_costo_art) AS cnt_costo_dolar,
                    {$countArtExpr} AS cant_articulos,
                    SUM(CASE WHEN stock_art > 0 THEN 1 ELSE 0 END) AS cant_articulos_con_stock,
                    CASE
                        WHEN MIN(ume_abrv) IS NULL THEN ''
                        WHEN MIN(ume_abrv) = MAX(ume_abrv) THEN MAX(ume_abrv)
                        ELSE 'MIX'
                    END AS unidad_medida
                FROM ArticulosStockCat
                GROUP BY
                    emp_codigo,
                    lin_codigo,
                    alm_codigo
            )
        ";

        return [
            'sql' => $sql,
            'params' => array_merge($filtroMov['params'], [$almLimpio]),
        ];
    }

    /**
     * Ejecuta una consulta y devuelve todas las filas (arreglo asociativo).
     *
     * @throws RuntimeException Si la consulta falla.
     */
    private function consultar(string $sql, array $params, string $mensajeError): array
    {
        $stmt = sqlsrv_query($this->connection, $sql, $params);

        if ($stmt === false) {
            throw $this->crearErrorSql($mensajeError);
        }

        $filas = [];

        try {
            while (true) {
                $fila = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

                if ($fila === null) {
                    break;
                }

                if ($fila === false) {
                    throw $this->crearErrorSql('Error al recuperar los resultados');
                }

                $filas[] = $fila;
            }
        } finally {
            sqlsrv_free_stmt($stmt);
        }

        return $filas;
    }

    /**
     * Ejecuta una consulta y devuelve la primera fila (o null si no hay resultados).
     * Si $mensajeError es null y la consulta falla, devuelve null sin lanzar excepción.
     *
     * @throws RuntimeException Si $mensajeError no es null y la consulta falla.
     */
    private function consultarFila(string $sql, array $params, ?string $mensajeError = null): ?array
    {
        $stmt = sqlsrv_query($this->connection, $sql, $params);

        if ($stmt === false) {
            if ($mensajeError !== null) {
                throw new RuntimeException($mensajeError);
            }

            return null;
        }

        try {
            $fila = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
        } finally {
            sqlsrv_free_stmt($stmt);
        }

        return is_array($fila) ? $fila : null;
    }

    /**
     * Ejecuta una sentencia de escritura y devuelve las filas afectadas.
     *
     * @throws RuntimeException Si la sentencia falla (con el código de error de SQL Server).
     */
    private function ejecutar(
        string $sql,
        array $params,
        string $mensajeError,
        bool $detallarSql = false
    ): int {
        $stmt = sqlsrv_query($this->connection, $sql, $params);

        if ($stmt === false) {
            $errores = sqlsrv_errors(SQLSRV_ERR_ERRORS) ?: [];
            $codigo = 0;

            foreach ($errores as $errorSql) {
                $actual = (int) ($errorSql['code'] ?? 0);

                // Priorizar el error de clave duplicada.
                if ($actual === 2601 || $actual === 2627) {
                    $codigo = $actual;
                    break;
                }

                if ($codigo === 0) {
                    $codigo = $actual;
                }
            }

            if ($detallarSql) {
                throw $this->crearErrorSql($mensajeError, $codigo);
            }

            throw new RuntimeException($mensajeError, $codigo);
        }

        try {
            return (int) sqlsrv_rows_affected($stmt);
        } finally {
            sqlsrv_free_stmt($stmt);
        }
    }

    /**
     * Formatea un valor de fecha SQL Server (DateTimeInterface o string) a 'd/m/Y H:i'.
     */
    private static function formatearFechaValor(mixed $val, ?string $default = null): ?string
    {
        if ($val instanceof \DateTimeInterface) {
            return $val->format('d/m/Y H:i');
        }
        if (is_string($val) && trim($val) !== '') {
            return trim($val);
        }
        return $default;
    }

    /**
     * Inicializa los acumuladores de stock y costo ponderado por almacén físico.
     *
     * @param string[] $almacenesConsulta
     * @return array<string, mixed>
     */
    private static function inicializarMetricasAlmacen(array $almacenesConsulta): array
    {
        return [
            'stock_por_almacen' => array_fill_keys($almacenesConsulta, 0.0),
            'stock_actual' => 0.0,
            'costo_dolar_por_almacen' => array_fill_keys($almacenesConsulta, null),
            'costo_dolar_suma_por_almacen' => array_fill_keys($almacenesConsulta, 0.0),
            'costo_dolar_cnt_por_almacen' => array_fill_keys($almacenesConsulta, 0),
            'costo_dolar_suma' => 0.0,
            'costo_dolar_cnt' => 0,
            'costo_dolar' => null,
        ];
    }

    /**
     * Acumula stock y costo ponderado de un almacén físico en una entrada pivoteada de artículo.
     */
    private static function acumularMetricasAlmacen(
        array &$entrada,
        string $codAlm,
        float $stockAlm,
        float $sumaCostoAlm,
        int $cntCostoAlm
    ): void {
        if ($codAlm !== '' && array_key_exists($codAlm, $entrada['stock_por_almacen'])) {
            $entrada['stock_por_almacen'][$codAlm] += $stockAlm;
            $entrada['costo_dolar_suma_por_almacen'][$codAlm] += $sumaCostoAlm;
            $entrada['costo_dolar_cnt_por_almacen'][$codAlm] += $cntCostoAlm;
            if ($entrada['costo_dolar_cnt_por_almacen'][$codAlm] > 0) {
                $entrada['costo_dolar_por_almacen'][$codAlm] =
                    $entrada['costo_dolar_suma_por_almacen'][$codAlm]
                    / $entrada['costo_dolar_cnt_por_almacen'][$codAlm];
            }
        }
        $entrada['stock_actual'] += $stockAlm;
        $entrada['costo_dolar_suma'] += $sumaCostoAlm;
        $entrada['costo_dolar_cnt'] += $cntCostoAlm;
        if ($entrada['costo_dolar_cnt'] > 0) {
            $entrada['costo_dolar'] = $entrada['costo_dolar_suma'] / $entrada['costo_dolar_cnt'];
        }
    }

    /**
     * Construye una excepción con los errores de SQL Server.
     */
    private function crearErrorSql(string $mensaje, int $codigo = 0): RuntimeException
    {
        $errores = sqlsrv_errors(SQLSRV_ERR_ALL) ?: [];

        $detalles = [];

        foreach ($errores as $error) {
            $detalles[] = sprintf(
                '[%s] %s',
                $error['code'] ?? 'N/A',
                $error['message'] ?? 'Error desconocido'
            );
        }

        return new RuntimeException(
            $mensaje . ': ' . implode(' | ', $detalles),
            $codigo
        );
    }
}
