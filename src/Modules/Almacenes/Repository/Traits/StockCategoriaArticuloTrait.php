<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits;

use RuntimeException;

/**
 * Control de artículos por categoría (ACTIVO / PENDIENTE / EXCLUIDO) en dbo.cfg_categoria_articulo.
 */
trait StockCategoriaArticuloTrait
{
    /**
     * Registra como ACTIVO los artículos que actualmente tienen movimientos en el ERP
     * para una categoría recién configurada, evitando falsas alertas al crearla.
     */
    public function sembrarArticulosInicialesCategoria(
        string $empresa,
        string $almacen,
        string $linCodigo
    ): int {
        if (!$this->esPorCategoria($almacen) || !$this->tieneTablaCategoriaArticulo()) {
            return 0;
        }

        $empLimpio = trim($empresa);
        $almLimpio = trim($almacen);
        $linLimpio = trim($linCodigo);
        if ($empLimpio === '' || $almLimpio === '' || $linLimpio === '') {
            return 0;
        }

        $db = $this->database;
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almLimpio);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);

        $sql = "
            INSERT INTO [{$db}].dbo.{$tablaCatArt}
                (emp_codigo, lin_codigo, alm_codigo, art_codigo, estado, notificado, fecha_deteccion, fecha_revision)
            SELECT DISTINCT
                CAST(? AS CHAR(3)),
                CAST(? AS CHAR(3)),
                CAST(? AS CHAR(3)),
                m.art_codigo,
                'ACTIVO',
                1,
                SYSDATETIME(),
                SYSDATETIME()
            FROM [{$db}].dbo.mae_articulo m
            LEFT JOIN [{$db}].dbo.log_detmov a
                ON a.emp_codigo = m.emp_codigo
                AND a.art_codigo = m.art_codigo
            LEFT JOIN [{$db}].dbo.log_cabmov b
                ON b.emp_codigo = a.emp_codigo
                AND b.mov_id = a.mov_id
                AND {$filtroMov['sql']}
                AND b.mov_flag <> 'A'
                AND b.mov_fecemi <= GETDATE()
            WHERE m.emp_codigo = CAST(? AS CHAR(3))
              AND m.lin_codigo = CAST(? AS CHAR(3))
              AND ((m.tar_codigo = '002' AND m.art_status = 1) OR b.mov_id IS NOT NULL)
              AND NOT EXISTS (
                  SELECT 1
                  FROM [{$db}].dbo.{$tablaCatArt} ca
                  WHERE ca.emp_codigo = CAST(? AS CHAR(3))
                    AND ca.lin_codigo = CAST(? AS CHAR(3))
                    AND ca.alm_codigo = CAST(? AS CHAR(3))
                    AND ca.art_codigo = m.art_codigo
              );
        ";

        $params = array_merge(
            [$empLimpio, $linLimpio, $almLimpio],
            $filtroMov['params'],
            [$empLimpio, $linLimpio, $empLimpio, $linLimpio, $almLimpio]
        );

        return $this->ejecutar(
            $sql,
            $params,
            'No se pudieron registrar los artículos iniciales de la categoría.'
        );
    }

    /**
     * Detecta artículos con movimientos en el ERP pertenecientes a categorías activas
     * que aún no están registrados en dbo.cfg_categoria_articulo.
     *
     * Si $persistir es true, los inserta con estado = 'PENDIENTE' y notificado = 0
     * para que no sumen al stock hasta ser revisados. En simulación ($persistir = false)
     * únicamente realiza consulta de lectura.
     *
     * @return array<int, array<string, mixed>>
     */
    public function detectarArticulosNuevosCategoria(string $almacen, bool $persistir = true): array
    {
        if (!$this->esPorCategoria($almacen) || !$this->tieneTablaCategoriaArticulo()) {
            return [];
        }

        $db = $this->database;
        $almLimpio = trim($almacen);
        $tablaCat = self::TABLA_CATEGORIA;
        $tablaGrupo = self::TABLA_GRUPO;
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almLimpio);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $stock = $this->expresionStock();
        $sumaCostoDolar = $this->expresionSumaCostoDolar();
        $cntCostoDolar = $this->expresionConteoCostoDolar();

        $sqlSelect = "
            ;WITH {$this->cteOrdenCostoSql()}
            SELECT
                cfg.emp_codigo,
                cfg.alm_codigo,
                RTRIM(cfg.lin_codigo) AS lin_codigo,
                ISNULL(RTRIM(l.lin_nombre), '') AS lin_nombre,
                cfg.id_grupo,
                CASE WHEN cfg.id_grupo IS NOT NULL THEN RTRIM(g.nombre) ELSE NULL END AS grupo_nombre,
                RTRIM(m.art_codigo) AS art_codigo,
                ISNULL(RTRIM(m.art_nombre), '') AS art_nombre,
                ISNULL(RTRIM(d.ume_abrv), '') AS unidad_medida,
                0 AS notificado,
                NULL AS fecha_deteccion,
                RTRIM(b.alm_codigo) AS mov_alm_codigo,
                {$stock} AS stock_alm,
                {$sumaCostoDolar} AS suma_costo_dolar,
                {$cntCostoDolar} AS cnt_costo_dolar
            FROM [{$db}].dbo.{$tablaCat} cfg
            LEFT JOIN [{$db}].dbo.{$tablaGrupo} g
                ON g.id_grupo = cfg.id_grupo
                AND g.emp_codigo = cfg.emp_codigo
                AND g.alm_codigo = cfg.alm_codigo
            INNER JOIN [{$db}].dbo.mae_linea l
                ON l.lin_codigo = cfg.lin_codigo
            INNER JOIN [{$db}].dbo.mae_articulo m
                ON m.emp_codigo = cfg.emp_codigo
                AND m.lin_codigo = cfg.lin_codigo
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
              AND (
                  (cfg.id_grupo IS NULL AND cfg.disponible = 1)
                  OR (cfg.id_grupo IS NOT NULL AND g.disponible = 1)
              )
              AND ((m.tar_codigo = '002' AND m.art_status = 1) OR b.mov_id IS NOT NULL)
              AND NOT EXISTS (
                  SELECT 1
                  FROM [{$db}].dbo.{$tablaCatArt} ca
                  WHERE ca.emp_codigo = cfg.emp_codigo
                    AND ca.lin_codigo = cfg.lin_codigo
                    AND ca.alm_codigo = cfg.alm_codigo
                    AND ca.art_codigo = m.art_codigo
              )
            GROUP BY
                cfg.emp_codigo,
                cfg.alm_codigo,
                cfg.lin_codigo,
                l.lin_nombre,
                cfg.id_grupo,
                g.nombre,
                m.art_codigo,
                m.art_nombre,
                d.ume_abrv,
                b.alm_codigo
            ORDER BY
                CASE WHEN cfg.id_grupo IS NOT NULL THEN 0 ELSE 1 END ASC,
                g.nombre ASC,
                cfg.lin_codigo ASC,
                m.art_codigo ASC,
                b.alm_codigo ASC;
        ";

        $filas = $this->consultar(
            $sqlSelect,
            array_merge($filtroMov['params'], [$almLimpio]),
            'No se pudo verificar los artículos nuevos de las categorías.'
        );

        if (empty($filas)) {
            return [];
        }

        if ($persistir) {
            $sqlInsert = "
                INSERT INTO [{$db}].dbo.{$tablaCatArt}
                    (emp_codigo, lin_codigo, alm_codigo, art_codigo, estado, notificado, fecha_deteccion, fecha_revision)
                SELECT DISTINCT
                    cfg.emp_codigo,
                    cfg.lin_codigo,
                    cfg.alm_codigo,
                    m.art_codigo,
                    'PENDIENTE',
                    0,
                    SYSDATETIME(),
                    NULL
                FROM [{$db}].dbo.{$tablaCat} cfg
                LEFT JOIN [{$db}].dbo.{$tablaGrupo} g
                    ON g.id_grupo = cfg.id_grupo
                    AND g.emp_codigo = cfg.emp_codigo
                    AND g.alm_codigo = cfg.alm_codigo
                INNER JOIN [{$db}].dbo.mae_articulo m
                    ON m.emp_codigo = cfg.emp_codigo
                    AND m.lin_codigo = cfg.lin_codigo
                LEFT JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = m.emp_codigo
                    AND a.art_codigo = m.art_codigo
                LEFT JOIN [{$db}].dbo.log_cabmov b
                    ON b.emp_codigo = a.emp_codigo
                    AND b.mov_id = a.mov_id
                    AND {$filtroMov['sql']}
                    AND b.mov_flag <> 'A'
                    AND b.mov_fecemi <= GETDATE()
                WHERE cfg.alm_codigo = CAST(? AS CHAR(3))
                  AND (
                      (cfg.id_grupo IS NULL AND cfg.disponible = 1)
                      OR (cfg.id_grupo IS NOT NULL AND g.disponible = 1)
                  )
                  AND ((m.tar_codigo = '002' AND m.art_status = 1) OR b.mov_id IS NOT NULL)
                  AND NOT EXISTS (
                      SELECT 1
                      FROM [{$db}].dbo.{$tablaCatArt} ca WITH (HOLDLOCK)
                      WHERE ca.emp_codigo = cfg.emp_codigo
                        AND ca.lin_codigo = cfg.lin_codigo
                        AND ca.alm_codigo = cfg.alm_codigo
                        AND ca.art_codigo = m.art_codigo
                  );
            ";

            try {
                $this->ejecutar(
                    $sqlInsert,
                    array_merge($filtroMov['params'], [$almLimpio]),
                    'No se pudieron registrar los artículos nuevos como pendientes.'
                );
            } catch (RuntimeException $e) {
                if ($e->getCode() !== 2601 && $e->getCode() !== 2627) {
                    throw $e;
                }
            }
        }

        return $this->pivoteoArticulosPendientes($filas, $almacenesConsulta);
    }

    /**
     * Lista los artículos en estado PENDIENTE de un almacén por categoría,
     * con su stock desglosado por cada almacén físico consultado.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarArticulosPendientesPorAlmacen(string $almacen, bool $soloNoNotificados = false): array
    {
        if (!$this->esPorCategoria($almacen) || !$this->tieneTablaCategoriaArticulo()) {
            return [];
        }

        $db = $this->database;
        $almLimpio = trim($almacen);
        $tablaCat = self::TABLA_CATEGORIA;
        $tablaGrupo = self::TABLA_GRUPO;
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almLimpio);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $stock = $this->expresionStock();
        $sumaCostoDolar = $this->expresionSumaCostoDolar();
        $cntCostoDolar = $this->expresionConteoCostoDolar();
        $condNotificado = $soloNoNotificados ? 'AND ca.notificado = 0' : '';

        $sql = "
            ;WITH {$this->cteOrdenCostoSql()}
            SELECT
                ca.emp_codigo,
                ca.alm_codigo,
                RTRIM(ca.lin_codigo) AS lin_codigo,
                ISNULL(RTRIM(l.lin_nombre), '') AS lin_nombre,
                cfg.id_grupo,
                CASE WHEN cfg.id_grupo IS NOT NULL THEN RTRIM(g.nombre) ELSE NULL END AS grupo_nombre,
                RTRIM(ca.art_codigo) AS art_codigo,
                ISNULL(RTRIM(m.art_nombre), '') AS art_nombre,
                ISNULL(RTRIM(d.ume_abrv), '') AS unidad_medida,
                ca.notificado,
                ca.fecha_deteccion,
                RTRIM(b.alm_codigo) AS mov_alm_codigo,
                {$stock} AS stock_alm,
                {$sumaCostoDolar} AS suma_costo_dolar,
                {$cntCostoDolar} AS cnt_costo_dolar
            FROM [{$db}].dbo.{$tablaCatArt} ca
            INNER JOIN [{$db}].dbo.{$tablaCat} cfg
                ON cfg.emp_codigo = ca.emp_codigo
                AND cfg.lin_codigo = ca.lin_codigo
                AND cfg.alm_codigo = ca.alm_codigo
            LEFT JOIN [{$db}].dbo.{$tablaGrupo} g
                ON g.id_grupo = cfg.id_grupo
                AND g.emp_codigo = cfg.emp_codigo
                AND g.alm_codigo = cfg.alm_codigo
            INNER JOIN [{$db}].dbo.mae_linea l
                ON l.lin_codigo = ca.lin_codigo
            LEFT JOIN [{$db}].dbo.mae_articulo m
                ON m.emp_codigo = ca.emp_codigo
                AND m.art_codigo = ca.art_codigo
            LEFT JOIN [{$db}].dbo.mae_cabumedida d
                ON d.ume_codigo = m.ume_codigo
            LEFT JOIN [{$db}].dbo.log_detmov a
                ON a.emp_codigo = ca.emp_codigo
                AND a.art_codigo = ca.art_codigo
            LEFT JOIN [{$db}].dbo.log_cabmov b
                ON b.emp_codigo = a.emp_codigo
                AND b.mov_id = a.mov_id
                AND {$filtroMov['sql']}
                AND b.mov_flag <> 'A'
                AND b.mov_fecemi <= GETDATE()
            {$this->joinOrdenCosto()}
            WHERE ca.alm_codigo = CAST(? AS CHAR(3))
              AND ca.estado = 'PENDIENTE'
              {$condNotificado}
              AND (
                  (cfg.id_grupo IS NULL AND cfg.disponible = 1)
                  OR (cfg.id_grupo IS NOT NULL AND g.disponible = 1)
              )
            GROUP BY
                ca.emp_codigo,
                ca.alm_codigo,
                ca.lin_codigo,
                l.lin_nombre,
                cfg.id_grupo,
                g.nombre,
                ca.art_codigo,
                m.art_nombre,
                d.ume_abrv,
                ca.notificado,
                ca.fecha_deteccion,
                b.alm_codigo
            ORDER BY
                CASE WHEN cfg.id_grupo IS NOT NULL THEN 0 ELSE 1 END ASC,
                g.nombre ASC,
                ca.lin_codigo ASC,
                ca.art_codigo ASC,
                b.alm_codigo ASC;
        ";

        $filas = $this->consultar(
            $sql,
            array_merge($filtroMov['params'], [$almLimpio]),
            'No se pudieron consultar los artículos pendientes de revisión.'
        );

        return $this->pivoteoArticulosPendientes($filas, $almacenesConsulta);
    }

    /**
     * Pivotea filas por artículo y almacén físico para la lista de pendientes / detectados.
     *
     * @param array<int, array<string, mixed>> $filas
     * @param string[]                         $almacenesConsulta
     * @return array<int, array<string, mixed>>
     */
    private function pivoteoArticulosPendientes(array $filas, array $almacenesConsulta): array
    {
        $agrupado = [];
        $ahoraFmt = date('d/m/Y H:i');

        foreach ($filas as $f) {
            $emp = trim((string) ($f['emp_codigo'] ?? ''));
            $alm = trim((string) ($f['alm_codigo'] ?? ''));
            $lin = trim((string) ($f['lin_codigo'] ?? ''));
            $art = trim((string) ($f['art_codigo'] ?? ''));
            if ($lin === '' || $art === '') {
                continue;
            }

            $clave = "{$emp}|{$alm}|{$lin}|{$art}";
            if (!isset($agrupado[$clave])) {
                $agrupado[$clave] = array_merge([
                    'emp_codigo' => $emp,
                    'alm_codigo' => $alm,
                    'lin_codigo' => $lin,
                    'lin_nombre' => trim((string) ($f['lin_nombre'] ?? '')),
                    'id_grupo' => isset($f['id_grupo']) && $f['id_grupo'] !== null ? (int) $f['id_grupo'] : null,
                    'grupo_nombre' => isset($f['grupo_nombre']) && $f['grupo_nombre'] !== null ? trim((string) $f['grupo_nombre']) : null,
                    'art_codigo' => $art,
                    'art_nombre' => trim((string) ($f['art_nombre'] ?? '')),
                    'unidad_medida' => trim((string) ($f['unidad_medida'] ?? '')),
                    'estado' => 'PENDIENTE',
                    'notificado' => (int) ($f['notificado'] ?? 0),
                    'fecha_deteccion' => (string) self::formatearFechaValor($f['fecha_deteccion'] ?? null, $ahoraFmt),
                ], self::inicializarMetricasAlmacen($almacenesConsulta));
            }

            self::acumularMetricasAlmacen(
                $agrupado[$clave],
                trim((string) ($f['mov_alm_codigo'] ?? '')),
                (float) ($f['stock_alm'] ?? 0),
                (float) ($f['suma_costo_dolar'] ?? 0),
                (int) ($f['cnt_costo_dolar'] ?? 0)
            );
        }

        return array_values($agrupado);
    }

    /**
     * Cuenta los artículos en estado PENDIENTE agrupados por categoría independiente y por grupo,
     * incluyendo el detalle legible de dónde se encuentran (grupo y/o categoría).
     *
     * @return array{
     *     total: int,
     *     por_categoria: array<string, int>,
     *     por_grupo: array<int, int>,
     *     detalle: array<int, array{id_grupo: ?int, grupo_nombre: string, lin_codigo: string, lin_nombre: string, cant: int}>
     * }
     */
    public function contarPendientesPorEntidad(string $almacen): array
    {
        $vacio = [
            'total' => 0,
            'por_categoria' => [],
            'por_grupo' => [],
            'detalle' => [],
        ];

        if (!$this->esPorCategoria($almacen) || !$this->tieneTablaCategoriaArticulo()) {
            return $vacio;
        }

        $db = $this->database;
        $tablaCat = self::TABLA_CATEGORIA;
        $tablaGrupo = self::TABLA_GRUPO;
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $almLimpio = trim($almacen);

        $sql = "
            SELECT
                cfg.id_grupo,
                ISNULL(RTRIM(g.nombre), '') AS grupo_nombre,
                RTRIM(ca.lin_codigo) AS lin_codigo,
                ISNULL(RTRIM(l.lin_nombre), '') AS lin_nombre,
                COUNT(*) AS cant
            FROM [{$db}].dbo.{$tablaCatArt} ca
            INNER JOIN [{$db}].dbo.{$tablaCat} cfg
                ON cfg.emp_codigo = ca.emp_codigo
                AND cfg.lin_codigo = ca.lin_codigo
                AND cfg.alm_codigo = ca.alm_codigo
            LEFT JOIN [{$db}].dbo.{$tablaGrupo} g
                ON g.id_grupo = cfg.id_grupo
                AND g.emp_codigo = cfg.emp_codigo
                AND g.alm_codigo = cfg.alm_codigo
            LEFT JOIN [{$db}].dbo.mae_linea l
                ON l.lin_codigo = ca.lin_codigo
            WHERE ca.alm_codigo = CAST(? AS CHAR(3))
              AND ca.estado = 'PENDIENTE'
              AND (
                  (cfg.id_grupo IS NULL AND cfg.disponible = 1)
                  OR (cfg.id_grupo IS NOT NULL AND g.disponible = 1)
              )
            GROUP BY
                cfg.id_grupo,
                ISNULL(RTRIM(g.nombre), ''),
                RTRIM(ca.lin_codigo),
                ISNULL(RTRIM(l.lin_nombre), '')
            ORDER BY
                CASE WHEN cfg.id_grupo IS NULL THEN 1 ELSE 0 END,
                ISNULL(RTRIM(g.nombre), ''),
                RTRIM(ca.lin_codigo);
        ";

        $filas = $this->consultar($sql, [$almLimpio], 'No se pudieron contar los artículos pendientes.');
        $total = 0;
        $porCategoria = [];
        $porGrupo = [];
        $detalle = [];

        foreach ($filas as $f) {
            $cant = (int) ($f['cant'] ?? 0);
            if ($cant <= 0) {
                continue;
            }
            $total += $cant;
            $linCod = trim((string) ($f['lin_codigo'] ?? ''));
            $linNom = trim((string) ($f['lin_nombre'] ?? ''));
            $idGrupo = (isset($f['id_grupo']) && $f['id_grupo'] !== null) ? (int) $f['id_grupo'] : null;
            $grupoNom = trim((string) ($f['grupo_nombre'] ?? ''));

            if ($linCod !== '') {
                $porCategoria[$linCod] = ($porCategoria[$linCod] ?? 0) + $cant;
            }
            if ($idGrupo !== null) {
                $porGrupo[$idGrupo] = ($porGrupo[$idGrupo] ?? 0) + $cant;
            }

            $detalle[] = [
                'id_grupo' => $idGrupo,
                'grupo_nombre' => $grupoNom,
                'lin_codigo' => $linCod,
                'lin_nombre' => $linNom,
                'cant' => $cant,
            ];
        }

        return [
            'total' => $total,
            'por_categoria' => $porCategoria,
            'por_grupo' => $porGrupo,
            'detalle' => $detalle,
        ];
    }

    /**
     * Marca como notificados (notificado = 1) los artículos nuevos indicados.
     *
     * @param array<int, array{lin_codigo: string, art_codigo: string}> $paresLinArt
     */
    public function marcarArticulosNuevosNotificados(
        string $empresa,
        string $almacen,
        array $paresLinArt
    ): int {
        if (empty($paresLinArt) || !$this->esPorCategoria($almacen) || !$this->tieneTablaCategoriaArticulo()) {
            return 0;
        }

        $db = $this->database;
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $empLimpio = trim($empresa);
        $almLimpio = trim($almacen);
        $actualizados = 0;

        if (sqlsrv_begin_transaction($this->connection) === false) {
            throw $this->crearErrorSql('No se pudo iniciar la transacción para marcar artículos notificados');
        }

        try {
            $vistos = [];
            $sql = "
                UPDATE [{$db}].dbo.{$tablaCatArt}
                SET notificado = 1
                WHERE emp_codigo = CAST(? AS CHAR(3))
                  AND lin_codigo = CAST(? AS CHAR(3))
                  AND alm_codigo = CAST(? AS CHAR(3))
                  AND RTRIM(art_codigo) = ?
                  AND estado = 'PENDIENTE'
                  AND notificado = 0;
            ";

            foreach ($paresLinArt as $par) {
                $lin = trim((string) ($par['lin_codigo'] ?? ''));
                $art = trim((string) ($par['art_codigo'] ?? ''));
                if ($lin === '' || $art === '') {
                    continue;
                }
                $clave = "{$lin}|{$art}";
                if (isset($vistos[$clave])) {
                    continue;
                }
                $vistos[$clave] = true;

                $actualizados += $this->ejecutar(
                    $sql,
                    [$empLimpio, $lin, $almLimpio, $art],
                    'No se pudo actualizar el indicador de notificación del artículo.'
                );
            }

            sqlsrv_commit($this->connection);
            return $actualizados;
        } catch (\Throwable $e) {
            sqlsrv_rollback($this->connection);
            throw $e;
        }
    }

    /**
     * Cambia el estado ('ACTIVO' o 'EXCLUIDO') de un artículo perteneciente a una categoría configurada.
     *
     * @return array{lin_codigo: string, art_codigo: string, estado: string, pendientes_restantes: int}
     */
    public function actualizarEstadoArticuloCategoria(
        string $empresa,
        string $almacen,
        string $linCodigo,
        string $artCodigo,
        string $nuevoEstado
    ): array {
        $estadoNorm = strtoupper(trim($nuevoEstado));
        if (!in_array($estadoNorm, ['ACTIVO', 'EXCLUIDO'], true)) {
            throw new RuntimeException('Estado no válido. Solo se permite ACTIVO o EXCLUIDO.');
        }

        $linLimpio = trim($linCodigo);
        $artLimpio = trim($artCodigo);
        if ($linLimpio === '' || strlen($linLimpio) > 3 || $artLimpio === '') {
            throw new RuntimeException('Identificación de categoría o artículo no válida.');
        }

        $afectadas = $this->ejecutarCambioEstadoArticulos(
            $empresa,
            $almacen,
            [['lin_codigo' => $linLimpio, 'art_codigo' => $artLimpio]],
            $estadoNorm
        );

        if ($afectadas < 1) {
            throw new RuntimeException("No se encontró el artículo '{$artLimpio}' en la categoría '{$linLimpio}'.");
        }

        $conteo = $this->contarPendientesPorEntidad($almacen);

        return [
            'lin_codigo' => $linLimpio,
            'art_codigo' => $artLimpio,
            'estado' => $estadoNorm,
            'pendientes_restantes' => $conteo['total'],
        ];
    }

    /**
     * Cambia el estado ('ACTIVO' o 'EXCLUIDO') de múltiples artículos de categorías en una sola transacción.
     *
     * @param array<int, array{lin_codigo: string, art_codigo: string}> $paresLinArt
     */
    public function actualizarEstadoArticulosEnLote(
        string $empresa,
        string $almacen,
        array $paresLinArt,
        string $nuevoEstado
    ): int {
        $estadoNorm = strtoupper(trim($nuevoEstado));
        if (!in_array($estadoNorm, ['ACTIVO', 'EXCLUIDO'], true)) {
            throw new RuntimeException('Estado no válido. Solo se permite ACTIVO o EXCLUIDO.');
        }

        return $this->ejecutarCambioEstadoArticulos($empresa, $almacen, $paresLinArt, $estadoNorm);
    }

    /**
     * Guarda en una sola transacción la selección explícita de qué artículos se cuentan ('ACTIVO')
     * y cuáles se excluyen ('EXCLUIDO') para una o varias categorías del almacén.
     *
     * @param array<int, array{lin_codigo: string, art_codigo: string, estado: string}> $items
     * @return array{actualizados: int, activos: int, excluidos: int}
     */
    public function guardarSeleccionArticulosCategoria(
        string $empresa,
        string $almacen,
        array $items
    ): array {
        if (!$this->esPorCategoria($almacen) || !$this->tieneTablaCategoriaArticulo()) {
            throw new RuntimeException('El control de artículos por categoría no está habilitado para este almacén.');
        }

        if (empty($items)) {
            throw new RuntimeException('No se recibieron artículos para guardar la selección.');
        }

        $normalizados = [];
        $vistos = [];
        $activos = 0;
        $excluidos = 0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $lin = trim((string) ($item['lin_codigo'] ?? ''));
            $art = trim((string) ($item['art_codigo'] ?? ''));
            $est = strtoupper(trim((string) ($item['estado'] ?? '')));

            if ($lin === '' || strlen($lin) > 3 || $art === '' || strlen($art) > 15) {
                continue;
            }
            if (!in_array($est, ['ACTIVO', 'EXCLUIDO'], true)) {
                throw new RuntimeException("Estado no válido '{$est}' para el artículo {$art}.");
            }

            $clave = "{$lin}|{$art}";
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;

            $normalizados[] = [
                'lin_codigo' => $lin,
                'art_codigo' => $art,
                'estado' => $est,
            ];
            if ($est === 'ACTIVO') {
                $activos++;
            } else {
                $excluidos++;
            }
        }

        if (empty($normalizados)) {
            throw new RuntimeException('Ninguno de los artículos enviados para guardar selección es válido.');
        }

        $afectadas = $this->upsertEstadosArticulosEnTransaccion($empresa, $almacen, $normalizados);

        return [
            'actualizados' => $afectadas,
            'activos' => $activos,
            'excluidos' => $excluidos,
        ];
    }

    /**
     * Ejecuta de forma transaccional el cambio de estado de uno o varios artículos de categoría.
     * Si algún artículo aún no estaba sembrado en cfg_categoria_articulo, lo inserta con el estado indicado.
     *
     * @param array<int, array{lin_codigo: string, art_codigo: string}> $paresLinArt
     */
    private function ejecutarCambioEstadoArticulos(
        string $empresa,
        string $almacen,
        array $paresLinArt,
        string $estadoNorm
    ): int {
        if (!$this->esPorCategoria($almacen) || !$this->tieneTablaCategoriaArticulo()) {
            throw new RuntimeException('El control de artículos por categoría no está habilitado para este almacén.');
        }

        if (empty($paresLinArt)) {
            throw new RuntimeException('No se recibieron artículos para actualizar.');
        }

        $normalizados = [];
        $vistos = [];
        foreach ($paresLinArt as $par) {
            $lin = trim((string) ($par['lin_codigo'] ?? ''));
            $art = trim((string) ($par['art_codigo'] ?? ''));
            if ($lin === '' || strlen($lin) > 3 || $art === '' || strlen($art) > 15) {
                continue;
            }
            $clave = "{$lin}|{$art}";
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $normalizados[] = [
                'lin_codigo' => $lin,
                'art_codigo' => $art,
                'estado' => $estadoNorm,
            ];
        }

        if (empty($normalizados)) {
            return 0;
        }

        return $this->upsertEstadosArticulosEnTransaccion($empresa, $almacen, $normalizados);
    }

    /**
     * Actualiza o inserta en una transacción el estado (ACTIVO / EXCLUIDO) de artículos en cfg_categoria_articulo.
     *
     * @param array<int, array{lin_codigo: string, art_codigo: string, estado: string}> $registros
     */
    private function upsertEstadosArticulosEnTransaccion(
        string $empresa,
        string $almacen,
        array $registros
    ): int {
        $db = $this->database;
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $empLimpio = trim($empresa);
        $almLimpio = trim($almacen);
        $afectadas = 0;

        if (sqlsrv_begin_transaction($this->connection) === false) {
            throw $this->crearErrorSql('No se pudo iniciar la transacción para actualizar artículos');
        }

        try {
            $sqlUpd = "
                UPDATE [{$db}].dbo.{$tablaCatArt}
                SET estado = ?,
                    notificado = 1,
                    fecha_revision = SYSDATETIME()
                WHERE emp_codigo = CAST(? AS CHAR(3))
                  AND lin_codigo = CAST(? AS CHAR(3))
                  AND alm_codigo = CAST(? AS CHAR(3))
                  AND RTRIM(art_codigo) = ?;
            ";

            $sqlIns = "
                INSERT INTO [{$db}].dbo.{$tablaCatArt}
                    (emp_codigo, lin_codigo, alm_codigo, art_codigo, estado, notificado, fecha_deteccion, fecha_revision)
                SELECT
                    cfg.emp_codigo,
                    cfg.lin_codigo,
                    cfg.alm_codigo,
                    m.art_codigo,
                    ?,
                    1,
                    SYSDATETIME(),
                    SYSDATETIME()
                FROM [{$db}].dbo.cfg_alerta_stock_categoria cfg
                INNER JOIN [{$db}].dbo.mae_articulo m
                    ON m.emp_codigo = cfg.emp_codigo
                    AND m.lin_codigo = cfg.lin_codigo
                WHERE cfg.emp_codigo = CAST(? AS CHAR(3))
                  AND cfg.lin_codigo = CAST(? AS CHAR(3))
                  AND cfg.alm_codigo = CAST(? AS CHAR(3))
                  AND RTRIM(m.art_codigo) = ?
                  AND NOT EXISTS (
                      SELECT 1
                      FROM [{$db}].dbo.{$tablaCatArt} ca
                      WHERE ca.emp_codigo = cfg.emp_codigo
                        AND ca.lin_codigo = cfg.lin_codigo
                        AND ca.alm_codigo = cfg.alm_codigo
                        AND ca.art_codigo = m.art_codigo
                  );
            ";

            foreach ($registros as $reg) {
                $upd = $this->ejecutar(
                    $sqlUpd,
                    [$reg['estado'], $empLimpio, $reg['lin_codigo'], $almLimpio, $reg['art_codigo']],
                    'No se pudo actualizar el estado del artículo en la categoría.'
                );

                if ($upd === 0) {
                    $upd = $this->ejecutar(
                        $sqlIns,
                        [$reg['estado'], $empLimpio, $reg['lin_codigo'], $almLimpio, $reg['art_codigo']],
                        'No se pudo registrar el estado del artículo en la categoría.'
                    );
                }

                $afectadas += $upd;
            }

            sqlsrv_commit($this->connection);
            return $afectadas;
        } catch (\Throwable $e) {
            sqlsrv_rollback($this->connection);
            throw $e;
        }
    }
}
