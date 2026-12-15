<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits;

use RuntimeException;

/**
 * Consultas paginadas, filtros dinámicos, totales y opciones de clasificación del tablero principal.
 */
trait StockListadoTrait
{
    /**
     * Totales de la configuración de un almacén (para las tarjetas del index).
     * Los artículos no encontrados en el maestro se excluyen de las métricas de stock y correo.
     */
    public function obtenerTotalesConfiguracion(string $almCodigo): array
    {
        $totales = [
            'total' => 0,
            'disponibles' => 0,
            'no_disponibles' => 0,
            'con_stock' => 0,
            'sin_stock' => 0,
            'correo_enviado' => 0,
            'correo_no_enviado' => 0,
            'no_encontrados' => 0
        ];

        $db = $this->database;

        if ($this->esPorCategoria($almCodigo)) {
            $tabla = self::TABLA_CATEGORIA;
            $tablaGrupo = self::TABLA_GRUPO;
            $sql = "
                ;WITH Entidades AS (
                    SELECT
                        g.disponible,
                        g.band_stock,
                        g.band_correo,
                        CAST(1 AS BIT) AS encontrado
                    FROM [{$db}].dbo.{$tablaGrupo} g
                    WHERE g.alm_codigo = CAST(? AS CHAR(3))

                    UNION ALL

                    SELECT
                        cfg.disponible,
                        cfg.band_stock,
                        cfg.band_correo,
                        CASE WHEN l.lin_codigo IS NOT NULL THEN CAST(1 AS BIT) ELSE CAST(0 AS BIT) END AS encontrado
                    FROM [{$db}].dbo.{$tabla} cfg
                    LEFT JOIN [{$db}].dbo.mae_linea l
                        ON RTRIM(l.lin_codigo) = RTRIM(cfg.lin_codigo)
                    WHERE cfg.alm_codigo = CAST(? AS CHAR(3))
                      AND cfg.id_grupo IS NULL
                )
                SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN disponible = 1 THEN 1 ELSE 0 END) AS disponibles,
                    SUM(CASE WHEN disponible = 0 THEN 1 ELSE 0 END) AS no_disponibles,
                    SUM(CASE WHEN encontrado = 1 AND band_stock = 0 THEN 1 ELSE 0 END) AS con_stock,
                    SUM(CASE WHEN encontrado = 1 AND band_stock = 1 THEN 1 ELSE 0 END) AS sin_stock,
                    SUM(CASE WHEN encontrado = 1 AND band_correo = 1 THEN 1 ELSE 0 END) AS correo_enviado,
                    SUM(CASE WHEN encontrado = 1 AND band_correo = 0 THEN 1 ELSE 0 END) AS correo_no_enviado,
                    SUM(CASE WHEN encontrado = 0 THEN 1 ELSE 0 END) AS no_encontrados
                FROM Entidades;
            ";
            $fila = $this->consultarFila($sql, [$almCodigo, $almCodigo]);
            if ($fila !== null) {
                foreach (array_keys($totales) as $clave) {
                    $totales[$clave] = (int) ($fila[$clave] ?? 0);
                }
            }
            return $totales;
        } else {
            $tabla = self::TABLA_ARTICULO;
            $sql = "
                SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN cfg.disponible = 1 THEN 1 ELSE 0 END) AS disponibles,
                    SUM(CASE WHEN cfg.disponible = 0 THEN 1 ELSE 0 END) AS no_disponibles,
                    SUM(CASE WHEN m.art_codigo IS NOT NULL AND cfg.band_stock = 0 THEN 1 ELSE 0 END) AS con_stock,
                    SUM(CASE WHEN m.art_codigo IS NOT NULL AND cfg.band_stock = 1 THEN 1 ELSE 0 END) AS sin_stock,
                    SUM(CASE WHEN m.art_codigo IS NOT NULL AND cfg.band_correo = 1 THEN 1 ELSE 0 END) AS correo_enviado,
                    SUM(CASE WHEN m.art_codigo IS NOT NULL AND cfg.band_correo = 0 THEN 1 ELSE 0 END) AS correo_no_enviado,
                    SUM(CASE WHEN m.art_codigo IS NULL THEN 1 ELSE 0 END) AS no_encontrados
                FROM [{$db}].dbo.{$tabla} cfg
                LEFT JOIN [{$db}].dbo.mae_articulo m
                    ON m.emp_codigo = cfg.emp_codigo
                    AND m.art_codigo = cfg.art_codigo
                WHERE cfg.alm_codigo = ?;
            ";
        }

        $fila = $this->consultarFila($sql, [$almCodigo]);

        if ($fila !== null) {
            foreach (array_keys($totales) as $clave) {
                $totales[$clave] = (int) ($fila[$clave] ?? 0);
            }
        }

        return $totales;
    }

    /**
     * Construye condiciones LIKE parametrizadas para buscar por palabras dentro de varias columnas.
     *
     * @param string   $busqueda            Texto ingresado por el usuario.
     * @param string[] $expresionesColumnas Expresiones SQL a evaluar con OR por cada token.
     * @param array    $params              Arreglo de parámetros por referencia.
     */
    private function construirClausulasBusqueda(string $busqueda, array $expresionesColumnas, array &$params): ?string
    {
        $limpio = trim($busqueda);
        if ($limpio === '' || empty($expresionesColumnas)) {
            return null;
        }

        $tokens = preg_split('/\s+/', $limpio) ?: [];
        $tokens = array_values(array_filter(array_slice($tokens, 0, 5), static fn(string $t): bool => $t !== ''));
        if (empty($tokens)) {
            return null;
        }

        $clausulasToken = [];
        foreach ($tokens as $token) {
            $escapado = strtr($token, [
                '\\' => '\\\\',
                '%'  => '\%',
                '_'  => '\_',
                '['  => '\[',
            ]);
            $patron = '%' . $escapado . '%';

            $subcondiciones = [];
            foreach ($expresionesColumnas as $expr) {
                $subcondiciones[] = "{$expr} LIKE ? ESCAPE '\\'";
                $params[] = $patron;
            }

            $clausulasToken[] = '(' . implode(' OR ', $subcondiciones) . ')';
        }

        return implode(' AND ', $clausulasToken);
    }

    /**
     * Ejecuta una consulta paginada (conteo + OFFSET/FETCH) asegurando página dentro de rango.
     *
     * @return array{items: array<int, array>, total: int, pagina: int, por_pagina: int, total_paginas: int}
     */
    private function ejecutarConsultaPaginada(
        string $sqlConteo,
        string $sqlDatos,
        array $paramsBase,
        int $pagina,
        int $porPagina,
        string $mensajeError
    ): array {
        $porPagina = max(1, min(100, $porPagina));
        $pagina = max(1, $pagina);

        $filaConteo = $this->consultarFila($sqlConteo, $paramsBase, $mensajeError);
        $total = (int) ($filaConteo['total'] ?? 0);
        $totalPaginas = max(1, (int) ceil($total / $porPagina));
        $paginaActual = min($pagina, $totalPaginas);

        if ($total === 0) {
            return [
                'items' => [],
                'total' => 0,
                'pagina' => 1,
                'por_pagina' => $porPagina,
                'total_paginas' => 1,
            ];
        }

        $offset = ($paginaActual - 1) * $porPagina;
        $items = $this->consultar(
            $sqlDatos,
            array_merge($paramsBase, [$offset, $porPagina]),
            $mensajeError
        );

        return [
            'items' => $items,
            'total' => $total,
            'pagina' => $paginaActual,
            'por_pagina' => $porPagina,
            'total_paginas' => $totalPaginas,
        ];
    }

    /**
     * Ejecuta una consulta paginada en una sola ida usando COUNT(*) OVER() AS total_registros.
     * Solo ejecuta la consulta de conteo de respaldo si una página > 1 quedó fuera de rango.
     *
     * @return array{items: array<int, array>, total: int, pagina: int, por_pagina: int, total_paginas: int}
     */
    private function ejecutarConsultaPaginadaVentana(
        string $sqlDatosConTotal,
        string $sqlConteoFallback,
        array $paramsBase,
        int $pagina,
        int $porPagina,
        string $mensajeError
    ): array {
        $porPagina = max(1, min(100, $porPagina));
        $pagina = max(1, $pagina);
        $offset = ($pagina - 1) * $porPagina;

        $filas = $this->consultar(
            $sqlDatosConTotal,
            array_merge($paramsBase, [$offset, $porPagina]),
            $mensajeError
        );

        if (!empty($filas)) {
            $total = (int) ($filas[0]['total_registros'] ?? 0);
            foreach ($filas as &$fila) {
                unset($fila['total_registros']);
            }
            unset($fila);

            $totalPaginas = max(1, (int) ceil($total / $porPagina));

            return [
                'items' => $filas,
                'total' => $total,
                'pagina' => $pagina,
                'por_pagina' => $porPagina,
                'total_paginas' => $totalPaginas,
            ];
        }

        if ($pagina === 1) {
            return [
                'items' => [],
                'total' => 0,
                'pagina' => 1,
                'por_pagina' => $porPagina,
                'total_paginas' => 1,
            ];
        }

        $filaConteo = $this->consultarFila($sqlConteoFallback, $paramsBase, $mensajeError);
        $total = (int) ($filaConteo['total'] ?? 0);

        if ($total === 0) {
            return [
                'items' => [],
                'total' => 0,
                'pagina' => 1,
                'por_pagina' => $porPagina,
                'total_paginas' => 1,
            ];
        }

        $totalPaginas = max(1, (int) ceil($total / $porPagina));
        $paginaActual = min($pagina, $totalPaginas);
        $offset = ($paginaActual - 1) * $porPagina;

        $filas = $this->consultar(
            $sqlDatosConTotal,
            array_merge($paramsBase, [$offset, $porPagina]),
            $mensajeError
        );
        foreach ($filas as &$fila) {
            unset($fila['total_registros']);
        }
        unset($fila);

        return [
            'items' => $filas,
            'total' => $total,
            'pagina' => $paginaActual,
            'por_pagina' => $porPagina,
            'total_paginas' => $totalPaginas,
        ];
    }

    /**
     * Construye CTE, FROM/WHERE, ORDER BY y parámetros compartidos para listar configuraciones.
     *
     * @return array{cte: string, fromWhere: string, orderBy: string, params: array}
     */
    private function construirConsultaConfiguracion(string $almCodigo, array $filtros = [], string $orden = ''): array
    {
        $db = $this->database;

        $condiciones = ['cfg.alm_codigo = ?'];
        $whereParams = [$almCodigo];

        $disponible = (string) ($filtros['disponible'] ?? '');
        $catalogo = (string) ($filtros['catalogo'] ?? '');
        $bandStock = (string) ($filtros['stock'] ?? '');
        $bandCorreo = (string) ($filtros['correo'] ?? '');
        $categoria = (string) ($filtros['categoria'] ?? '');
        $familia = (string) ($filtros['familia'] ?? '');
        $tfa = (string) ($filtros['tfa'] ?? '');
        $busqueda = (string) ($filtros['busqueda'] ?? '');

        if ($disponible !== '') {
            $condiciones[] = 'cfg.disponible = ?';
            $whereParams[] = (int) $disponible;
        }

        if ($catalogo === 'no_encontrado') {
            $condiciones[] = 'm.art_codigo IS NULL';
        }

        if ($bandStock !== '') {
            $condiciones[] = 'cfg.band_stock = ? AND m.art_codigo IS NOT NULL';
            $whereParams[] = (int) $bandStock;
        }

        if ($bandCorreo !== '') {
            $condiciones[] = 'cfg.band_correo = ? AND m.art_codigo IS NOT NULL';
            $whereParams[] = (int) $bandCorreo;
        }

        if ($categoria !== '') {
            $condiciones[] = 'RTRIM(l.lin_nombre) = ?';
            $whereParams[] = $categoria;
        }

        if ($familia !== '') {
            $condiciones[] = 'RTRIM(f.fam_nombre) = ?';
            $whereParams[] = $familia;
        }

        if ($tfa !== '') {
            $condiciones[] = 'RTRIM(tf.tfa_nombre) = ?';
            $whereParams[] = $tfa;
        }

        $clausulaBusqueda = $this->construirClausulasBusqueda(
            $busqueda,
            ['RTRIM(cfg.art_codigo)', "ISNULL(RTRIM(m.art_nombre), '')"],
            $whereParams
        );
        if ($clausulaBusqueda !== null) {
            $condiciones[] = $clausulaBusqueda;
        }

        $where = 'WHERE ' . implode(' AND ', $condiciones);

        $orderBy = match ($orden) {
            'stock_desc'  => 'ORDER BY ISNULL(s.stock_actual, 0) DESC, cfg.disponible DESC, cfg.art_codigo ASC',
            'stock_asc'   => 'ORDER BY ISNULL(s.stock_actual, 0) ASC, cfg.disponible DESC, cfg.art_codigo ASC',
            'minimo_desc' => 'ORDER BY ISNULL(cfg.stock_minimo, 0) DESC, cfg.disponible DESC, cfg.art_codigo ASC',
            'minimo_asc'  => 'ORDER BY ISNULL(cfg.stock_minimo, 0) ASC, cfg.disponible DESC, cfg.art_codigo ASC',
            'costo_desc'  => 'ORDER BY CASE WHEN s.costo_dolar IS NULL THEN 1 ELSE 0 END ASC, s.costo_dolar DESC, cfg.disponible DESC, cfg.art_codigo ASC',
            'costo_asc'   => 'ORDER BY CASE WHEN s.costo_dolar IS NULL THEN 1 ELSE 0 END ASC, s.costo_dolar ASC, cfg.disponible DESC, cfg.art_codigo ASC',
            default       => 'ORDER BY cfg.disponible DESC, cfg.emp_codigo, cfg.art_codigo, cfg.alm_codigo',
        };

        $cte = $this->cteStockConfigurado($almCodigo);
        $tabla = self::TABLA_ARTICULO;

        $fromWhere = "
            FROM [{$db}].dbo.{$tabla} cfg

            LEFT JOIN StockCalculado s
                ON s.emp_codigo = cfg.emp_codigo
                AND s.art_codigo = cfg.art_codigo
                AND s.alm_codigo = cfg.alm_codigo

            LEFT JOIN [{$db}].dbo.mae_articulo m
                ON m.emp_codigo = cfg.emp_codigo
                AND m.art_codigo = cfg.art_codigo

            {$this->joinsMaestro('m')}

            {$where}
        ";

        return [
            'cte' => $cte['sql'],
            'fromWhere' => $fromWhere,
            'orderBy' => $orderBy,
            'params' => array_merge($cte['params'], $whereParams),
        ];
    }

    /**
     * Construye CTE, FROM/WHERE, ORDER BY y parámetros compartidos para listar configuraciones por categoría.
     *
     * @return array{cte: string, fromWhere: string, orderBy: string, params: array}
     */
    private function construirConsultaConfiguracionCategoria(string $almCodigo, array $filtros = [], string $orden = ''): array
    {
        $db = $this->database;
        $tabla = self::TABLA_CATEGORIA;
        $tablaGrupo = self::TABLA_GRUPO;
        $almLimpio = trim($almCodigo);

        $cteBase = $this->cteStockConfiguradoCategoria($almLimpio);

        $cteUnificado = "
            {$cteBase['sql']},
            StockGrupo AS
            (
                SELECT
                    cg.emp_codigo,
                    cg.alm_codigo,
                    cg.id_grupo,
                    SUM(ISNULL(sc.stock_actual, 0)) AS stock_grupo,
                    CASE
                        WHEN SUM(ISNULL(sc.cnt_costo_dolar, 0)) > 0
                            THEN SUM(ISNULL(sc.suma_costo_dolar, 0)) / CAST(SUM(ISNULL(sc.cnt_costo_dolar, 0)) AS DECIMAL(18, 6))
                        ELSE NULL
                    END AS costo_dolar_grupo,
                    SUM(ISNULL(sc.cant_articulos, 0)) AS cant_articulos_grupo,
                    SUM(ISNULL(sc.cant_articulos_con_stock, 0)) AS cant_articulos_con_stock_grupo,
                    COUNT(*) AS cant_categorias_grupo,
                    CASE
                        WHEN MIN(NULLIF(RTRIM(sc.unidad_medida), '')) IS NULL THEN ''
                        WHEN MIN(NULLIF(RTRIM(sc.unidad_medida), '')) = MAX(NULLIF(RTRIM(sc.unidad_medida), ''))
                            THEN MAX(NULLIF(RTRIM(sc.unidad_medida), ''))
                        ELSE 'MIX'
                    END AS unidad_medida_grupo
                FROM [{$db}].dbo.{$tabla} cg
                LEFT JOIN StockCalculado sc
                    ON sc.emp_codigo = cg.emp_codigo
                    AND sc.lin_codigo = cg.lin_codigo
                    AND sc.alm_codigo = cg.alm_codigo
                WHERE cg.id_grupo IS NOT NULL
                  AND cg.alm_codigo = CAST(? AS CHAR(3))
                GROUP BY cg.emp_codigo, cg.alm_codigo, cg.id_grupo
            ),
            EntidadesUnificadas AS
            (
                -- 1 fila por cada Grupo
                SELECT
                    CAST(1 AS BIT) AS es_grupo,
                    g.id_grupo AS id_grupo,
                    RTRIM(g.nombre) AS grupo_nombre,
                    g.emp_codigo AS emp_codigo,
                    CAST('GRP' + CAST(g.id_grupo AS VARCHAR(15)) AS VARCHAR(30)) AS art_codigo,
                    CAST('GRP' + CAST(g.id_grupo AS VARCHAR(15)) AS VARCHAR(30)) AS lin_codigo,
                    g.alm_codigo AS alm_codigo,
                    g.stock_minimo AS stock_minimo,
                    g.band_stock AS band_stock,
                    g.band_correo AS band_correo,
                    g.disponible AS disponible,
                    CAST('GRP' AS VARCHAR(10)) AS mae_art_codigo,
                    RTRIM(g.nombre) AS art_nombre,
                    ISNULL(sg.unidad_medida_grupo, '') AS unidad_medida,
                    RTRIM(g.nombre) AS categoria,
                    '' AS fam_nombre,
                    '' AS tfa_nombre,
                    ISNULL(sg.cant_articulos_grupo, 0) AS cant_articulos,
                    ISNULL(sg.cant_articulos_con_stock_grupo, 0) AS cant_articulos_con_stock,
                    ISNULL(sg.cant_categorias_grupo, 0) AS cant_categorias,
                    CAST(ISNULL(sg.stock_grupo, 0) AS NUMERIC(18,5)) AS stock_actual,
                    CAST(sg.costo_dolar_grupo AS DECIMAL(18,6)) AS costo_dolar,
                    g.fecha_actualizacion AS fecha_actualizacion
                FROM [{$db}].dbo.{$tablaGrupo} g
                LEFT JOIN StockGrupo sg
                    ON sg.emp_codigo = g.emp_codigo
                    AND sg.alm_codigo = g.alm_codigo
                    AND sg.id_grupo = g.id_grupo
                WHERE g.alm_codigo = CAST(? AS CHAR(3))

                UNION ALL

                -- 1 fila por cada Categoría independiente (sin grupo)
                SELECT
                    CAST(0 AS BIT) AS es_grupo,
                    CAST(NULL AS INT) AS id_grupo,
                    CAST(NULL AS VARCHAR(50)) AS grupo_nombre,
                    cfg.emp_codigo AS emp_codigo,
                    CAST(RTRIM(cfg.lin_codigo) AS VARCHAR(30)) AS art_codigo,
                    CAST(RTRIM(cfg.lin_codigo) AS VARCHAR(30)) AS lin_codigo,
                    cfg.alm_codigo AS alm_codigo,
                    cfg.stock_minimo AS stock_minimo,
                    cfg.band_stock AS band_stock,
                    cfg.band_correo AS band_correo,
                    cfg.disponible AS disponible,
                    CAST(l.lin_codigo AS VARCHAR(10)) AS mae_art_codigo,
                    RTRIM(l.lin_nombre) AS art_nombre,
                    ISNULL(s.unidad_medida, '') AS unidad_medida,
                    RTRIM(l.lin_nombre) AS categoria,
                    '' AS fam_nombre,
                    '' AS tfa_nombre,
                    ISNULL(s.cant_articulos, 0) AS cant_articulos,
                    ISNULL(s.cant_articulos_con_stock, 0) AS cant_articulos_con_stock,
                    CAST(1 AS INT) AS cant_categorias,
                    CAST(s.stock_actual AS NUMERIC(18,5)) AS stock_actual,
                    CAST(s.costo_dolar AS DECIMAL(18,6)) AS costo_dolar,
                    cfg.fecha_actualizacion AS fecha_actualizacion
                FROM [{$db}].dbo.{$tabla} cfg
                LEFT JOIN StockCalculado s
                    ON s.emp_codigo = cfg.emp_codigo
                    AND s.lin_codigo = cfg.lin_codigo
                    AND s.alm_codigo = cfg.alm_codigo
                LEFT JOIN [{$db}].dbo.mae_linea l
                    ON l.lin_codigo = cfg.lin_codigo
                WHERE cfg.alm_codigo = CAST(? AS CHAR(3))
                  AND cfg.id_grupo IS NULL
            )
        ";

        $cteParams = array_merge($cteBase['params'], [$almLimpio, $almLimpio, $almLimpio]);

        $condiciones = ['1 = 1'];
        $whereParams = [];

        $disponible = (string) ($filtros['disponible'] ?? '');
        $catalogo = (string) ($filtros['catalogo'] ?? '');
        $bandStock = (string) ($filtros['stock'] ?? '');
        $bandCorreo = (string) ($filtros['correo'] ?? '');
        $grupo = trim((string) ($filtros['grupo'] ?? ''));
        $soloPendientes = (($filtros['pendientes'] ?? '') === '1');
        $busqueda = (string) ($filtros['busqueda'] ?? '');

        if ($soloPendientes) {
            if ($this->tieneTablaCategoriaArticulo()) {
                $tablaCatArt = self::TABLA_CAT_ARTICULO;
                $condiciones[] = "(
                    (e.es_grupo = 0 AND EXISTS (
                        SELECT 1
                        FROM [{$db}].dbo.{$tablaCatArt} caP
                        WHERE caP.emp_codigo = e.emp_codigo
                          AND RTRIM(caP.lin_codigo) = e.lin_codigo
                          AND caP.alm_codigo = e.alm_codigo
                          AND caP.estado = 'PENDIENTE'
                    ))
                    OR
                    (e.es_grupo = 1 AND EXISTS (
                        SELECT 1
                        FROM [{$db}].dbo.{$tabla} cgP
                        INNER JOIN [{$db}].dbo.{$tablaCatArt} caP
                            ON caP.emp_codigo = cgP.emp_codigo
                           AND caP.lin_codigo = cgP.lin_codigo
                           AND caP.alm_codigo = cgP.alm_codigo
                        WHERE cgP.emp_codigo = e.emp_codigo
                          AND cgP.alm_codigo = e.alm_codigo
                          AND cgP.id_grupo = e.id_grupo
                          AND caP.estado = 'PENDIENTE'
                    ))
                )";
            } else {
                $condiciones[] = '1 = 0';
            }
        }

        if ($disponible !== '') {
            $condiciones[] = 'e.disponible = ?';
            $whereParams[] = (int) $disponible;
        }

        if ($catalogo === 'no_encontrado') {
            $condiciones[] = 'e.mae_art_codigo IS NULL';
        }

        if ($bandStock !== '') {
            $condiciones[] = 'e.band_stock = ? AND e.mae_art_codigo IS NOT NULL';
            $whereParams[] = (int) $bandStock;
        }

        if ($bandCorreo !== '') {
            $condiciones[] = 'e.band_correo = ? AND e.mae_art_codigo IS NOT NULL';
            $whereParams[] = (int) $bandCorreo;
        }

        if ($grupo === 'sin_grupo') {
            $condiciones[] = 'e.es_grupo = 0';
        } elseif ($grupo === 'solo_grupos') {
            $condiciones[] = 'e.es_grupo = 1';
        } elseif ($grupo !== '' && ctype_digit($grupo) && (int) $grupo > 0) {
            $condiciones[] = 'e.id_grupo = ?';
            $whereParams[] = (int) $grupo;
        }

        $busqLimpia = trim($busqueda);
        if ($busqLimpia !== '') {
            $tokens = preg_split('/\s+/', $busqLimpia) ?: [];
            $tokens = array_values(array_filter(array_slice($tokens, 0, 5), static fn(string $t): bool => $t !== ''));
            foreach ($tokens as $tok) {
                $esc = strtr($tok, ['\\' => '\\\\', '%' => '\%', '_' => '\_', '[' => '\[']);
                $pat = '%' . $esc . '%';
                $condiciones[] = "(
                    e.art_codigo LIKE ? ESCAPE '\\'
                    OR ISNULL(e.art_nombre, '') LIKE ? ESCAPE '\\'
                    OR ISNULL(e.grupo_nombre, '') LIKE ? ESCAPE '\\'
                    OR (e.es_grupo = 1 AND EXISTS (
                        SELECT 1
                        FROM [{$db}].dbo.{$tabla} cgB
                        LEFT JOIN [{$db}].dbo.mae_linea lB ON lB.lin_codigo = cgB.lin_codigo
                        WHERE cgB.id_grupo = e.id_grupo
                          AND cgB.emp_codigo = e.emp_codigo
                          AND cgB.alm_codigo = e.alm_codigo
                          AND (RTRIM(cgB.lin_codigo) LIKE ? ESCAPE '\\' OR ISNULL(RTRIM(lB.lin_nombre), '') LIKE ? ESCAPE '\\')
                    ))
                )";
                array_push($whereParams, $pat, $pat, $pat, $pat, $pat);
            }
        }

        $where = 'WHERE ' . implode(' AND ', $condiciones);

        $orderBy = match ($orden) {
            'stock_desc'  => "ORDER BY ISNULL(e.stock_actual, 0) DESC, e.disponible DESC, e.es_grupo DESC, e.art_nombre ASC",
            'stock_asc'   => "ORDER BY ISNULL(e.stock_actual, 0) ASC, e.disponible DESC, e.es_grupo DESC, e.art_nombre ASC",
            'minimo_desc' => "ORDER BY ISNULL(e.stock_minimo, 0) DESC, e.disponible DESC, e.es_grupo DESC, e.art_nombre ASC",
            'minimo_asc'  => "ORDER BY ISNULL(e.stock_minimo, 0) ASC, e.disponible DESC, e.es_grupo DESC, e.art_nombre ASC",
            'costo_desc'  => "ORDER BY CASE WHEN e.costo_dolar IS NULL THEN 1 ELSE 0 END ASC, e.costo_dolar DESC, e.disponible DESC, e.es_grupo DESC, e.art_nombre ASC",
            'costo_asc'   => "ORDER BY CASE WHEN e.costo_dolar IS NULL THEN 1 ELSE 0 END ASC, e.costo_dolar ASC, e.disponible DESC, e.es_grupo DESC, e.art_nombre ASC",
            default       => "ORDER BY e.disponible DESC, e.es_grupo DESC, ISNULL(e.grupo_nombre, '') ASC, e.art_codigo ASC",
        };

        return [
            'cte' => $cteUnificado,
            'fromWhere' => "FROM EntidadesUnificadas e {$where}",
            'orderBy' => $orderBy,
            'params' => array_merge($cteParams, $whereParams),
        ];
    }

    /**
     * Adjunta el listado de categorías pertenecientes a cada fila de grupo en el resultado.
     *
     * @param array<int, array<string, mixed>> $filas
     * @return array<int, array<string, mixed>>
     */
    private function adjuntarCategoriasDeGrupos(string $almCodigo, array $filas): array
    {
        $idsGrupo = [];
        foreach ($filas as $f) {
            if (!empty($f['es_grupo']) && !empty($f['id_grupo'])) {
                $idsGrupo[(int) $f['id_grupo']] = (int) $f['id_grupo'];
            }
        }

        if (empty($idsGrupo)) {
            foreach ($filas as &$f) {
                $f['categorias'] = [];
            }
            unset($f);
            return $filas;
        }

        $db = $this->database;
        $tabla = self::TABLA_CATEGORIA;
        $almLimpio = trim($almCodigo);
        $idsLista = array_values($idsGrupo);
        $placeholders = implode(', ', array_fill(0, count($idsLista), '?'));
        $cte = $this->cteStockConfiguradoCategoria($almLimpio);

        $sql = "
            {$cte['sql']}
            SELECT
                cfg.id_grupo,
                RTRIM(cfg.lin_codigo) AS lin_codigo,
                RTRIM(l.lin_nombre) AS lin_nombre,
                ISNULL(s.stock_actual, 0) AS stock_actual,
                s.costo_dolar AS costo_dolar,
                ISNULL(s.cant_articulos, 0) AS cant_articulos,
                ISNULL(s.unidad_medida, '') AS unidad_medida
            FROM [{$db}].dbo.{$tabla} cfg
            LEFT JOIN [{$db}].dbo.mae_linea l
                ON l.lin_codigo = cfg.lin_codigo
            LEFT JOIN StockCalculado s
                ON s.emp_codigo = cfg.emp_codigo
                AND s.lin_codigo = cfg.lin_codigo
                AND s.alm_codigo = cfg.alm_codigo
            WHERE cfg.alm_codigo = CAST(? AS CHAR(3))
              AND cfg.id_grupo IN ({$placeholders})
            ORDER BY cfg.id_grupo ASC, cfg.lin_codigo ASC;
        ";

        $detalles = $this->consultar(
            $sql,
            array_merge($cte['params'], [$almLimpio], $idsLista),
            'No se pudieron consultar las categorías de los grupos'
        );

        $porGrupo = [];
        foreach ($detalles as $d) {
            $idG = (int) $d['id_grupo'];
            $porGrupo[$idG][] = [
                'lin_codigo' => trim((string) ($d['lin_codigo'] ?? '')),
                'nombre' => trim((string) ($d['lin_nombre'] ?? '')),
                'stock_actual' => (float) ($d['stock_actual'] ?? 0),
                'costo_dolar' => isset($d['costo_dolar']) && $d['costo_dolar'] !== null
                    ? (float) $d['costo_dolar']
                    : null,
                'cant_articulos' => (int) ($d['cant_articulos'] ?? 0),
                'unidad_medida' => trim((string) ($d['unidad_medida'] ?? '')),
            ];
        }

        foreach ($filas as &$f) {
            if (!empty($f['es_grupo']) && !empty($f['id_grupo'])) {
                $f['categorias'] = $porGrupo[(int) $f['id_grupo']] ?? [];
            } else {
                $f['categorias'] = [];
            }
        }
        unset($f);

        return $filas;
    }

    /**
     * Lista la configuración de un almacén con su stock físico, aplicando filtros y orden.
     *
     * @param array $filtros Claves opcionales (cadena vacía = sin filtro):
     *                       disponible, catalogo ('no_encontrado'), stock, correo,
     *                       grupo, categoria, familia, tfa, busqueda.
     * @param string $orden  stock_desc | stock_asc | minimo_desc | minimo_asc | '' (por defecto)
     */
    public function listarConfiguracion(string $almCodigo, array $filtros = [], string $orden = ''): array
    {
        if ($this->esPorCategoria($almCodigo)) {
            $partes = $this->construirConsultaConfiguracionCategoria($almCodigo, $filtros, $orden);

            $sql = "
                {$partes['cte']}

                SELECT
                    e.es_grupo,
                    e.id_grupo,
                    e.grupo_nombre,
                    e.emp_codigo,
                    e.art_codigo,
                    e.lin_codigo,
                    e.alm_codigo,
                    e.stock_minimo,
                    e.band_stock,
                    e.band_correo,
                    e.disponible,
                    e.mae_art_codigo,
                    e.art_nombre,
                    e.unidad_medida,
                    e.categoria,
                    e.fam_nombre,
                    e.tfa_nombre,
                    e.cant_articulos,
                    e.cant_articulos_con_stock,
                    e.cant_categorias,
                    e.stock_actual,
                    e.costo_dolar,
                    e.fecha_actualizacion
                {$partes['fromWhere']}
                {$partes['orderBy']};
            ";

            $filas = $this->consultar(
                $sql,
                $partes['params'],
                'No se pudo consultar la configuración de stock'
            );

            return $this->adjuntarCategoriasDeGrupos($almCodigo, $filas);
        }

        $partes = $this->construirConsultaConfiguracion($almCodigo, $filtros, $orden);

        $sql = "
            {$partes['cte']}

            SELECT
                cfg.emp_codigo,
                cfg.art_codigo,
                cfg.alm_codigo,
                cfg.stock_minimo,
                cfg.band_stock,
                cfg.band_correo,
                cfg.disponible,

                m.art_codigo AS mae_art_codigo,
                {$this->columnasMaestro()},

                s.stock_actual AS stock_actual,
                s.costo_dolar AS costo_dolar,
                cfg.fecha_actualizacion

            {$partes['fromWhere']}

            {$partes['orderBy']};
        ";

        return $this->consultar(
            $sql,
            $partes['params'],
            'No se pudo consultar la configuración de stock'
        );
    }

    /**
     * Lista la configuración de un almacén de forma paginada aplicando filtros, búsqueda y orden.
     *
     * @return array{items: array<int, array>, total: int, pagina: int, por_pagina: int, total_paginas: int}
     */
    public function listarConfiguracionPaginada(
        string $almCodigo,
        array $filtros = [],
        string $orden = '',
        int $pagina = 1,
        int $porPagina = 10
    ): array {
        if ($this->esPorCategoria($almCodigo)) {
            $partes = $this->construirConsultaConfiguracionCategoria($almCodigo, $filtros, $orden);

            $sqlConteo = "
                {$partes['cte']}
                SELECT COUNT(*) AS total
                {$partes['fromWhere']};
            ";

            $sqlDatos = "
                {$partes['cte']}

                SELECT
                    e.es_grupo,
                    e.id_grupo,
                    e.grupo_nombre,
                    e.emp_codigo,
                    e.art_codigo,
                    e.lin_codigo,
                    e.alm_codigo,
                    e.stock_minimo,
                    e.band_stock,
                    e.band_correo,
                    e.disponible,
                    e.mae_art_codigo,
                    e.art_nombre,
                    e.unidad_medida,
                    e.categoria,
                    e.fam_nombre,
                    e.tfa_nombre,
                    e.cant_articulos,
                    e.cant_articulos_con_stock,
                    e.cant_categorias,
                    e.stock_actual,
                    e.costo_dolar,
                    COUNT(*) OVER() AS total_registros
                {$partes['fromWhere']}
                {$partes['orderBy']}
                OFFSET ? ROWS FETCH NEXT ? ROWS ONLY;
            ";

            $res = $this->ejecutarConsultaPaginadaVentana(
                $sqlDatos,
                $sqlConteo,
                $partes['params'],
                $pagina,
                $porPagina,
                'No se pudo consultar la configuración de stock'
            );

            $res['items'] = $this->adjuntarCategoriasDeGrupos($almCodigo, $res['items']);
            return $res;
        }

        $partes = $this->construirConsultaConfiguracion($almCodigo, $filtros, $orden);

        $sqlConteo = "
            {$partes['cte']}
            SELECT COUNT(*) AS total
            {$partes['fromWhere']};
        ";

        $sqlDatos = "
            {$partes['cte']}

            SELECT
                cfg.emp_codigo,
                cfg.art_codigo,
                cfg.alm_codigo,
                cfg.stock_minimo,
                cfg.band_stock,
                cfg.band_correo,
                cfg.disponible,

                m.art_codigo AS mae_art_codigo,
                {$this->columnasMaestro()},

                s.stock_actual AS stock_actual,
                s.costo_dolar AS costo_dolar

            {$partes['fromWhere']}

            {$partes['orderBy']}
            OFFSET ? ROWS FETCH NEXT ? ROWS ONLY;
        ";

        return $this->ejecutarConsultaPaginada(
            $sqlConteo,
            $sqlDatos,
            $partes['params'],
            $pagina,
            $porPagina,
            'No se pudo consultar la configuración de stock'
        );
    }

    /**
     * Opciones distintas de clasificación (categoría, familia, tipo de familia)
     * de los artículos configurados en un almacén, ordenadas alfabéticamente.
     * En almacenes por categoría devuelve listas vacías (no aplica).
     *
     * @return array{categorias: string[], familias: string[], tipos_familia: string[]}
     */
    public function obtenerOpcionesClasificacion(string $almCodigo): array
    {
        if ($this->esPorCategoria($almCodigo)) {
            return [
                'categorias' => [],
                'familias' => [],
                'tipos_familia' => [],
            ];
        }

        $db = $this->database;
        $tabla = self::TABLA_ARTICULO;

        $sql = "
            SELECT DISTINCT
                RTRIM(l.lin_nombre) AS categoria,
                RTRIM(f.fam_nombre) AS fam_nombre,
                RTRIM(tf.tfa_nombre) AS tfa_nombre
            FROM [{$db}].dbo.{$tabla} cfg
            INNER JOIN [{$db}].dbo.mae_articulo m
                ON m.emp_codigo = cfg.emp_codigo
                AND m.art_codigo = cfg.art_codigo
            {$this->joinsMaestro('m')}
            WHERE cfg.alm_codigo = ?;
        ";

        $categorias = [];
        $familias = [];
        $tipos = [];

        try {
            $filas = $this->consultar($sql, [$almCodigo], 'No se pudieron consultar las clasificaciones');
        } catch (RuntimeException) {
            $filas = [];
        }

        foreach ($filas as $fila) {
            $cat = trim((string) ($fila['categoria'] ?? ''));
            $fam = trim((string) ($fila['fam_nombre'] ?? ''));
            $tfa = trim((string) ($fila['tfa_nombre'] ?? ''));

            if ($cat !== '') {
                $categorias[$cat] = true;
            }
            if ($fam !== '') {
                $familias[$fam] = true;
            }
            if ($tfa !== '') {
                $tipos[$tfa] = true;
            }
        }

        $categorias = array_keys($categorias);
        $familias = array_keys($familias);
        $tipos = array_keys($tipos);

        sort($categorias, SORT_NATURAL | SORT_FLAG_CASE);
        sort($familias, SORT_NATURAL | SORT_FLAG_CASE);
        sort($tipos, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'categorias' => $categorias,
            'familias' => $familias,
            'tipos_familia' => $tipos
        ];
    }
}
