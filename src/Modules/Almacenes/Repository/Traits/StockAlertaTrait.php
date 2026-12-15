<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits;

use RuntimeException;

/**
 * Consultas de monitoreo de stock configurado y actualización de banderas de alerta/correo.
 */
trait StockAlertaTrait
{
    /**
     * Obtiene el stock físico total de los elementos configurados y DISPONIBLES (disponible = 1).
     * Suma todos los lotes y todos los almacenes asociados a cada almacén lógico configurado.
     * Puede filtrar por un almacén específico o retornar todos los configurados si $almCodigo es null.
     */
    public function obtenerStockConfigurado(?string $almCodigo = null): array
    {
        $almLimpio = ($almCodigo !== null && trim($almCodigo) !== '') ? trim($almCodigo) : null;

        if ($almLimpio !== null) {
            return $this->esPorCategoria($almLimpio)
                ? $this->obtenerStockConfiguradoCategoria($almLimpio)
                : $this->obtenerStockConfiguradoArticulo($almLimpio);
        }

        if (!function_exists('getAlmacenesSoportados')) {
            return $this->obtenerStockConfiguradoArticulo(null);
        }

        $resultados = [];
        foreach (array_keys(getAlmacenesSoportados()) as $codSop) {
            $codStr = trim((string) $codSop);
            if ($codStr === '') {
                continue;
            }

            $filas = $this->esPorCategoria($codStr)
                ? $this->obtenerStockConfiguradoCategoria($codStr)
                : $this->obtenerStockConfiguradoArticulo($codStr);

            foreach ($filas as $fila) {
                $resultados[] = $fila;
            }
        }

        usort($resultados, static function (array $a, array $b): int {
            $cmpAlm = strcmp(trim((string) ($a['alm_codigo'] ?? '')), trim((string) ($b['alm_codigo'] ?? '')));
            if ($cmpAlm !== 0) {
                return $cmpAlm;
            }

            return strcmp(trim((string) ($a['art_codigo'] ?? '')), trim((string) ($b['art_codigo'] ?? '')));
        });

        return $resultados;
    }

    /**
     * Obtiene el stock físico configurado por artículo (modo 'articulo').
     */
    private function obtenerStockConfiguradoArticulo(?string $almCodigo = null): array
    {
        $cte = $this->cteStockConfigurado($almCodigo, 'AND cfg.disponible = 1');

        $condicionAlmMain = '';
        $params = $cte['params'];

        if ($almCodigo !== null && trim($almCodigo) !== '') {
            $condicionAlmMain = 'AND cfg.alm_codigo = ?';
            $params[] = trim($almCodigo);
        }

        $tabla = self::TABLA_ARTICULO;

        $sql = "
            {$cte['sql']}

            SELECT
                cfg.emp_codigo,
                cfg.art_codigo,
                RTRIM(c.art_nombre) AS descripcion,
                cfg.alm_codigo,
                RTRIM(d.ume_abrv) AS unidad_medida,

                RTRIM(l.lin_nombre) AS categoria,
                RTRIM(f.fam_nombre) AS fam_nombre,
                RTRIM(tf.tfa_nombre) AS tfa_nombre,

                ISNULL(s.stock_actual, 0) AS stock_actual,
                s.costo_dolar AS costo_dolar,
                CAST(1 AS INT) AS cant_articulos,

                cfg.stock_minimo,
                cfg.band_stock,
                cfg.band_correo,
                cfg.disponible,
                'articulo' AS modo_monitoreo

            FROM [{$this->database}].dbo.{$tabla} cfg

            INNER JOIN [{$this->database}].dbo.mae_articulo c
                ON c.emp_codigo = cfg.emp_codigo
                AND c.art_codigo = cfg.art_codigo

            {$this->joinsMaestro('c')}

            LEFT JOIN StockCalculado s
                ON s.emp_codigo = cfg.emp_codigo
                AND s.art_codigo = cfg.art_codigo
                AND s.alm_codigo = cfg.alm_codigo

            WHERE cfg.disponible = 1
              {$condicionAlmMain}

            ORDER BY cfg.alm_codigo, cfg.art_codigo;
        ";

        return $this->consultar(
            $sql,
            $params,
            'No se pudo obtener el stock configurado'
        );
    }

    /**
     * Obtiene el stock físico consolidado por categoría (modo 'categoria').
     */
    private function obtenerStockConfiguradoCategoria(string $almCodigo): array
    {
        $almLimpio = trim($almCodigo);
        $cte = $this->cteStockConfiguradoCategoria($almLimpio);
        $tabla = self::TABLA_CATEGORIA;
        $tablaGrupo = self::TABLA_GRUPO;

        // 1. Categorías independientes (sin grupo) activas
        $sqlCat = "
            {$cte['sql']}

            SELECT
                cfg.emp_codigo,
                RTRIM(cfg.lin_codigo) AS art_codigo,
                RTRIM(cfg.lin_codigo) AS lin_codigo,
                RTRIM(l.lin_nombre) AS descripcion,
                cfg.alm_codigo,
                ISNULL(s.unidad_medida, '') AS unidad_medida,
                RTRIM(l.lin_nombre) AS categoria,
                '' AS fam_nombre,
                '' AS tfa_nombre,
                ISNULL(s.stock_actual, 0) AS stock_actual,
                s.costo_dolar AS costo_dolar,
                ISNULL(s.cant_articulos, 0) AS cant_articulos,
                cfg.stock_minimo,
                cfg.band_stock,
                cfg.band_correo,
                cfg.disponible,
                NULL AS id_grupo,
                NULL AS grupo_nombre,
                'categoria' AS modo_monitoreo
            FROM [{$this->database}].dbo.{$tabla} cfg
            INNER JOIN [{$this->database}].dbo.mae_linea l
                ON l.lin_codigo = cfg.lin_codigo
            LEFT JOIN StockCalculado s
                ON s.emp_codigo = cfg.emp_codigo
                AND s.lin_codigo = cfg.lin_codigo
                AND s.alm_codigo = cfg.alm_codigo
            WHERE cfg.id_grupo IS NULL
              AND cfg.disponible = 1
              AND cfg.alm_codigo = CAST(? AS CHAR(3))
            ORDER BY cfg.lin_codigo ASC;
        ";

        $filasIndependientes = $this->consultar(
            $sqlCat,
            array_merge($cte['params'], [$almLimpio]),
            'No se pudo obtener el stock configurado de categorías'
        );

        // 2. Grupos activos (stock_minimo, band_stock, band_correo y disponible viven en cfg_grupo)
        $sqlGrupos = "
            {$cte['sql']}

            SELECT
                g.emp_codigo,
                g.alm_codigo,
                g.id_grupo,
                RTRIM(g.nombre) AS grupo_nombre,
                g.stock_minimo,
                g.band_stock,
                g.band_correo,
                g.disponible,
                RTRIM(cfg.lin_codigo) AS lin_codigo,
                RTRIM(l.lin_nombre) AS lin_nombre,
                ISNULL(s.unidad_medida, '') AS unidad_medida,
                ISNULL(s.stock_actual, 0) AS stock_actual,
                s.costo_dolar AS costo_dolar,
                ISNULL(s.suma_costo_dolar, 0) AS suma_costo_dolar,
                ISNULL(s.cnt_costo_dolar, 0) AS cnt_costo_dolar,
                ISNULL(s.cant_articulos, 0) AS cant_articulos
            FROM [{$this->database}].dbo.{$tablaGrupo} g
            LEFT JOIN [{$this->database}].dbo.{$tabla} cfg
                ON cfg.id_grupo = g.id_grupo
                AND cfg.emp_codigo = g.emp_codigo
                AND cfg.alm_codigo = g.alm_codigo
            LEFT JOIN [{$this->database}].dbo.mae_linea l
                ON l.lin_codigo = cfg.lin_codigo
            LEFT JOIN StockCalculado s
                ON s.emp_codigo = cfg.emp_codigo
                AND s.lin_codigo = cfg.lin_codigo
                AND s.alm_codigo = cfg.alm_codigo
            WHERE g.disponible = 1
              AND g.alm_codigo = CAST(? AS CHAR(3))
            ORDER BY g.nombre ASC, cfg.lin_codigo ASC;
        ";

        $filasGrupos = $this->consultar(
            $sqlGrupos,
            array_merge($cte['params'], [$almLimpio]),
            'No se pudo obtener el stock configurado de grupos'
        );

        $gruposConsolidados = [];
        foreach ($filasGrupos as $fg) {
            $idGrp = (int) $fg['id_grupo'];
            if (!isset($gruposConsolidados[$idGrp])) {
                $nombreGrp = trim((string) ($fg['grupo_nombre'] ?? ''));
                $gruposConsolidados[$idGrp] = [
                    'emp_codigo' => $fg['emp_codigo'],
                    'art_codigo' => 'GRP' . $idGrp,
                    'lin_codigo' => 'GRP' . $idGrp,
                    'descripcion' => $nombreGrp !== '' ? $nombreGrp : ('Grupo ' . $idGrp),
                    'alm_codigo' => $fg['alm_codigo'],
                    'unidad_medida' => '',
                    'categoria' => $nombreGrp,
                    'fam_nombre' => '',
                    'tfa_nombre' => '',
                    'stock_actual' => 0.0,
                    'costo_dolar' => null,
                    'cant_articulos' => 0,
                    'stock_minimo' => (float) ($fg['stock_minimo'] ?? 0),
                    'band_stock' => (int) ($fg['band_stock'] ?? 0),
                    'band_correo' => (int) ($fg['band_correo'] ?? 0),
                    'disponible' => (int) ($fg['disponible'] ?? 1),
                    'modo_monitoreo' => 'grupo',
                    'id_grupo' => $idGrp,
                    'grupo_nombre' => $nombreGrp,
                    'categorias' => [],
                    'categorias_codigos' => [],
                    '_unidades' => [],
                    '_suma_costo_dolar' => 0.0,
                    '_cnt_costo_dolar' => 0,
                ];
            }

            $linCod = trim((string) ($fg['lin_codigo'] ?? ''));
            if ($linCod !== '') {
                $stockCat = (float) ($fg['stock_actual'] ?? 0);
                $cantCat = (int) ($fg['cant_articulos'] ?? 0);
                $umeCat = trim((string) ($fg['unidad_medida'] ?? ''));
                $costoCat = isset($fg['costo_dolar']) && $fg['costo_dolar'] !== null
                    ? (float) $fg['costo_dolar']
                    : null;
                $gruposConsolidados[$idGrp]['stock_actual'] += $stockCat;
                $gruposConsolidados[$idGrp]['cant_articulos'] += $cantCat;
                $gruposConsolidados[$idGrp]['_suma_costo_dolar'] += (float) ($fg['suma_costo_dolar'] ?? 0);
                $gruposConsolidados[$idGrp]['_cnt_costo_dolar'] += (int) ($fg['cnt_costo_dolar'] ?? 0);
                if ($umeCat !== '') {
                    $gruposConsolidados[$idGrp]['_unidades'][$umeCat] = true;
                }
                $gruposConsolidados[$idGrp]['categorias_codigos'][] = $linCod;
                $gruposConsolidados[$idGrp]['categorias'][] = [
                    'lin_codigo' => $linCod,
                    'nombre' => trim((string) ($fg['lin_nombre'] ?? '')),
                    'stock_actual' => $stockCat,
                    'costo_dolar' => $costoCat,
                    'cant_articulos' => $cantCat,
                    'unidad_medida' => $umeCat,
                ];
            }
        }

        $resultado = [];
        foreach ($gruposConsolidados as $grpItem) {
            // Omitir grupos vacíos (sin categorías asignadas) para que no disparen alertas ni correos
            if (empty($grpItem['categorias_codigos'])) {
                continue;
            }
            $unidades = array_keys($grpItem['_unidades']);
            $grpItem['unidad_medida'] = match (count($unidades)) {
                0 => '',
                1 => (string) $unidades[0],
                default => 'MIX',
            };
            $grpItem['costo_dolar'] = ($grpItem['_cnt_costo_dolar'] > 0)
                ? ($grpItem['_suma_costo_dolar'] / $grpItem['_cnt_costo_dolar'])
                : null;
            unset($grpItem['_unidades'], $grpItem['_suma_costo_dolar'], $grpItem['_cnt_costo_dolar']);
            $resultado[] = $grpItem;
        }

        foreach ($filasIndependientes as $fi) {
            $fi['id_grupo'] = null;
            $fi['grupo_nombre'] = null;
            $fi['categorias'] = [];
            $fi['categorias_codigos'] = [];
            $resultado[] = $fi;
        }

        return $resultado;
    }

    /**
     * Actualiza las banderas de un artículo o categoría según el modo del almacén.
     */
    public function actualizarBanderas(
        string $empresa,
        string $articulo,
        string $almacen,
        int $bandStock,
        int $bandCorreo
    ): void {
        if (!in_array($bandStock, [0, 1], true)
            || !in_array($bandCorreo, [0, 1], true)) {
            throw new RuntimeException(
                'Las banderas solamente aceptan 0 o 1.'
            );
        }

        if ($this->esPorCategoria($almacen)) {
            $codigoLimpio = trim($articulo);
            if (preg_match('/^GRP(\d+)$/i', $codigoLimpio, $m)) {
                $idGrupo = (int) $m[1];
                $tablaGrupo = self::TABLA_GRUPO;
                $sqlGrupo = "
                    UPDATE [{$this->database}].dbo.{$tablaGrupo}
                    SET
                        band_stock = ?,
                        band_correo = ?,
                        fecha_actualizacion = SYSDATETIME()
                    WHERE
                        id_grupo = ?
                        AND emp_codigo = ?
                        AND alm_codigo = ?
                        AND (
                            band_stock <> ?
                            OR band_correo <> ?
                        );
                ";

                $this->ejecutar(
                    $sqlGrupo,
                    [$bandStock, $bandCorreo, $idGrupo, $empresa, $almacen, $bandStock, $bandCorreo],
                    'No se pudieron actualizar las banderas del grupo',
                    true
                );
                return;
            }

            $tabla = self::TABLA_CATEGORIA;
            $condCodigo = 'RTRIM(lin_codigo) = ?';
            $codigoParam = $codigoLimpio;
        } else {
            $tabla = self::TABLA_ARTICULO;
            $condCodigo = 'art_codigo = ?';
            $codigoParam = $articulo;
        }

        $sql = "
            UPDATE [{$this->database}].dbo.{$tabla}
            SET
                band_stock = ?,
                band_correo = ?,
                fecha_actualizacion = SYSDATETIME()
            WHERE
                emp_codigo = ?
                AND {$condCodigo}
                AND alm_codigo = ?
                AND (
                    band_stock <> ?
                    OR band_correo <> ?
                );
        ";

        $this->ejecutar(
            $sql,
            [
                $bandStock,
                $bandCorreo,
                $empresa,
                $codigoParam,
                $almacen,
                $bandStock,
                $bandCorreo
            ],
            'No se pudieron actualizar las banderas',
            true
        );
    }

    /**
     * Marca una alerta como notificada (artículo o categoría según el modo del almacén).
     */
    public function marcarCorreoEnviado(
        string $empresa,
        string $articulo,
        string $almacen
    ): void {
        if ($this->esPorCategoria($almacen)) {
            $codigoLimpio = trim($articulo);
            if (preg_match('/^GRP(\d+)$/i', $codigoLimpio, $m)) {
                $idGrupo = (int) $m[1];
                $tablaGrupo = self::TABLA_GRUPO;
                $sqlGrupo = "
                    UPDATE [{$this->database}].dbo.{$tablaGrupo}
                    SET
                        band_correo = 1,
                        fecha_actualizacion = SYSDATETIME()
                    WHERE
                        id_grupo = ?
                        AND emp_codigo = ?
                        AND alm_codigo = ?
                        AND band_stock = 1
                        AND band_correo = 0;
                ";

                $this->ejecutar(
                    $sqlGrupo,
                    [$idGrupo, $empresa, $almacen],
                    'No se pudo marcar el correo del grupo como enviado',
                    true
                );
                return;
            }

            $tabla = self::TABLA_CATEGORIA;
            $condCodigo = 'RTRIM(lin_codigo) = ?';
            $codigoParam = $codigoLimpio;
        } else {
            $tabla = self::TABLA_ARTICULO;
            $condCodigo = 'art_codigo = ?';
            $codigoParam = $articulo;
        }

        $sql = "
            UPDATE [{$this->database}].dbo.{$tabla}
            SET
                band_correo = 1,
                fecha_actualizacion = SYSDATETIME()
            WHERE
                emp_codigo = ?
                AND {$condCodigo}
                AND alm_codigo = ?
                AND band_stock = 1
                AND band_correo = 0;
        ";

        $this->ejecutar(
            $sql,
            [$empresa, $codigoParam, $almacen],
            'No se pudo marcar el correo como enviado',
            true
        );
    }
}
