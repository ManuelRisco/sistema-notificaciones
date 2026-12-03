<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones;

use RuntimeException;

class StockRepository
{
    private const TABLA_ARTICULO = 'cfg_alerta_stock_articulo';
    private const TABLA_CATEGORIA = 'cfg_alerta_stock_categoria';
    private const TABLA_GRUPO = 'cfg_grupo';

    private mixed $connection;
    private string $database;

    /**
     * Indica si el almacén indicado opera en modo de monitoreo por categoría.
     */
    private function esPorCategoria(string $almCodigo): bool
    {
        return function_exists('esMonitoreoPorCategoria') && esMonitoreoPorCategoria($almCodigo);
    }

    /**
     * Recibe la conexión existente de SQL Server y opcionalmente el nombre de la BD.
     */
    public function __construct(mixed $connection, ?string $database = null)
    {
        $this->connection = $connection;

        if ($database !== null && trim($database) !== '') {
            $this->database = $this->validarDatabase($database);
            return;
        }

        if (!function_exists('getDatabaseName')) {
            $archivoBootstrap = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
            if (!is_file($archivoBootstrap)) {
                throw new RuntimeException(
                    'No se encontró config/bootstrap.php para cargar la configuración .env.'
                );
            }
            require_once $archivoBootstrap;
        }

        $this->database = $this->validarDatabase(getDatabaseName());
    }

    private function validarDatabase(string $db): string
    {
        if (function_exists('validarNombreBaseDatos')) {
            return validarNombreBaseDatos($db);
        }

        $cleaned = trim($db);
        if (!preg_match('/\A[A-Za-z0-9_]+\z/', $cleaned)) {
            throw new RuntimeException("El nombre de la base de datos '{$cleaned}' contiene caracteres no permitidos.");
        }

        return $cleaned;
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
        $cte = $this->cteStockConfiguradoCategoria($almLimpio, '');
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
                ];
            }

            $linCod = trim((string) ($fg['lin_codigo'] ?? ''));
            if ($linCod !== '') {
                $stockCat = (float) ($fg['stock_actual'] ?? 0);
                $cantCat = (int) ($fg['cant_articulos'] ?? 0);
                $umeCat = trim((string) ($fg['unidad_medida'] ?? ''));
                $gruposConsolidados[$idGrp]['stock_actual'] += $stockCat;
                $gruposConsolidados[$idGrp]['cant_articulos'] += $cantCat;
                if ($umeCat !== '') {
                    $gruposConsolidados[$idGrp]['_unidades'][$umeCat] = true;
                }
                $gruposConsolidados[$idGrp]['categorias_codigos'][] = $linCod;
                $gruposConsolidados[$idGrp]['categorias'][] = [
                    'lin_codigo' => $linCod,
                    'nombre' => trim((string) ($fg['lin_nombre'] ?? '')),
                    'stock_actual' => $stockCat,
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
            unset($grpItem['_unidades']);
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
     * Reemplaza las categorías que pertenecen a un grupo por UNA sola fila consolidada por grupo.
     * Las categorías sin grupo (id_grupo vacío) se conservan tal cual (flujo normal).
     *
     * La fila del grupo suma el stock y la cantidad de artículos de sus categorías disponibles,
     * usa el stock mínimo del grupo y lleva el detalle de sus categorías en 'categorias'.
     * Banderas: band_stock = la mayor del grupo, band_correo = la menor (si algún integrante
     * no fue notificado, el grupo se considera pendiente de notificar).
     *
     * @param array<int, array<string, mixed>> $filas Filas por categoría con id_grupo y grupo_nombre.
     * @return array<int, array<string, mixed>>
     */
    private function consolidarGruposEnFilas(array $filas): array
    {
        $resultado = [];
        $gruposPorId = [];

        foreach ($filas as $fila) {
            $idGrupo = isset($fila['id_grupo']) && $fila['id_grupo'] !== null ? (int) $fila['id_grupo'] : 0;

            if ($idGrupo <= 0) {
                $fila['id_grupo'] = null;
                $fila['grupo_nombre'] = null;
                $resultado[] = $fila;
                continue;
            }

            $linCod = trim((string) ($fila['lin_codigo'] ?? $fila['art_codigo'] ?? ''));
            $stockCat = (float) ($fila['stock_actual'] ?? 0);
            $cantCat = (int) ($fila['cant_articulos'] ?? 0);
            $umeCat = trim((string) ($fila['unidad_medida'] ?? ''));

            if (!isset($gruposPorId[$idGrupo])) {
                $gruposPorId[$idGrupo] = count($resultado);
                $nombreGrupo = trim((string) ($fila['grupo_nombre'] ?? ''));
                $resultado[] = [
                    'emp_codigo' => $fila['emp_codigo'],
                    'art_codigo' => 'GRP' . $idGrupo,
                    'lin_codigo' => 'GRP' . $idGrupo,
                    'descripcion' => $nombreGrupo !== '' ? $nombreGrupo : ('Grupo ' . $idGrupo),
                    'alm_codigo' => $fila['alm_codigo'],
                    'unidad_medida' => '',
                    'categoria' => $nombreGrupo,
                    'fam_nombre' => '',
                    'tfa_nombre' => '',
                    'stock_actual' => 0.0,
                    'cant_articulos' => 0,
                    'stock_minimo' => (float) ($fila['stock_minimo'] ?? 0),
                    'band_stock' => (int) $fila['band_stock'],
                    'band_correo' => (int) $fila['band_correo'],
                    'disponible' => 1,
                    'modo_monitoreo' => 'grupo',
                    'id_grupo' => $idGrupo,
                    'grupo_nombre' => $nombreGrupo,
                    'categorias' => [],
                    'categorias_codigos' => [],
                    '_unidades' => [],
                ];
            }

            $pos = $gruposPorId[$idGrupo];
            $resultado[$pos]['stock_actual'] += $stockCat;
            $resultado[$pos]['cant_articulos'] += $cantCat;
            $resultado[$pos]['stock_minimo'] = max(
                (float) $resultado[$pos]['stock_minimo'],
                (float) ($fila['stock_minimo'] ?? 0)
            );
            $resultado[$pos]['band_stock'] = max((int) $resultado[$pos]['band_stock'], (int) $fila['band_stock']);
            $resultado[$pos]['band_correo'] = min((int) $resultado[$pos]['band_correo'], (int) $fila['band_correo']);
            if ($umeCat !== '') {
                $resultado[$pos]['_unidades'][$umeCat] = true;
            }
            $resultado[$pos]['categorias_codigos'][] = $linCod;
            $resultado[$pos]['categorias'][] = [
                'lin_codigo' => $linCod,
                'nombre' => trim((string) ($fila['descripcion'] ?? $fila['categoria'] ?? '')),
                'stock_actual' => $stockCat,
                'cant_articulos' => $cantCat,
                'unidad_medida' => $umeCat,
            ];
        }

        foreach ($resultado as $i => $item) {
            if (($item['modo_monitoreo'] ?? '') !== 'grupo') {
                continue;
            }
            $unidades = array_keys($item['_unidades'] ?? []);
            $resultado[$i]['unidad_medida'] = match (count($unidades)) {
                0 => '',
                1 => (string) $unidades[0],
                default => 'MIX',
            };
            unset($resultado[$i]['_unidades']);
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

    // ------------------------------------------------------------------
    // Consultas usadas por la interfaz web (index, crear, editar, etc.)
    // ------------------------------------------------------------------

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
     */
    private function expresionStock(): string
    {
        return "
            SUM(CASE WHEN b.mov_tipo = 'I' THEN a.mov_ctdmov ELSE 0 END)
            - SUM(CASE WHEN b.mov_tipo = 'S' THEN a.mov_ctdmov ELSE 0 END)
        ";
    }

    /**
     * CTE StockCalculado: stock físico consolidado de UN artículo en uno o más almacenes.
     * Devuelve el SQL del CTE y los parámetros de almacén (luego el llamador agrega empresa y artículo).
     *
     * @param string[] $almacenes Códigos de almacén del ERP a consolidar.
     * @return array{sql: string, params: string[]}
     */
    private function cteStockArticulo(array $almacenes): array
    {
        $db = $this->database;
        $stock = $this->expresionStock();
        $filtroAlm = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenes);

        $sql = "
            ;WITH StockCalculado AS
            (
                SELECT
                    a.emp_codigo,
                    a.art_codigo,
                    {$stock} AS stock_actual
                FROM [{$db}].dbo.log_detmov a
                INNER JOIN [{$db}].dbo.log_cabmov b
                    ON a.mov_id = b.mov_id
                    AND {$filtroAlm['sql']}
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

        $sql = "
            ;WITH StockCalculado AS
            (
                SELECT
                    cfg.emp_codigo,
                    cfg.art_codigo,
                    cfg.alm_codigo,
                    {$stock} AS stock_actual
                FROM [{$db}].dbo.{$tabla} cfg
                INNER JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = cfg.emp_codigo
                    AND a.art_codigo = cfg.art_codigo
                INNER JOIN [{$db}].dbo.log_cabmov b
                    ON a.mov_id = b.mov_id
                    AND {$joinAlmacenSql}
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
     *
     * @return array{sql: string, params: array}
     */
    private function cteStockConfiguradoCategoria(string $almCodigo, string $condicionExtra = '', bool $conGrupo = false): array
    {
        $db = $this->database;
        $stock = $this->expresionStock();
        $almLimpio = trim($almCodigo);
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almLimpio);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $tabla = self::TABLA_CATEGORIA;

        // Totales por grupo (solo categorías disponibles): suma de stock y de artículos.
        $cteGrupo = '';
        $paramsGrupo = [];
        if ($conGrupo) {
            $cteGrupo = "
            , StockGrupo AS
            (
                SELECT
                    cg.id_grupo,
                    SUM(ISNULL(sc.stock_actual, 0)) AS stock_grupo,
                    SUM(ISNULL(sc.cant_articulos, 0)) AS cant_articulos_grupo,
                    COUNT(*) AS cant_categorias_grupo
                FROM [{$db}].dbo.{$tabla} cg
                LEFT JOIN StockCalculado sc
                    ON sc.emp_codigo = cg.emp_codigo
                    AND sc.lin_codigo = cg.lin_codigo
                    AND sc.alm_codigo = cg.alm_codigo
                WHERE cg.id_grupo IS NOT NULL
                  AND cg.disponible = 1
                  AND cg.alm_codigo = CAST(? AS CHAR(3))
                GROUP BY cg.id_grupo
            )";
            $paramsGrupo = [$almLimpio];
        }

        $sql = "
            ;WITH StockCalculado AS
            (
                SELECT
                    cfg.emp_codigo,
                    cfg.lin_codigo,
                    cfg.alm_codigo,
                    {$stock} AS stock_actual,
                    COUNT(DISTINCT a.art_codigo) AS cant_articulos,
                    CASE
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) IS NULL THEN ''
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) = MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                            THEN MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                        ELSE 'MIX'
                    END AS unidad_medida
                FROM [{$db}].dbo.{$tabla} cfg
                INNER JOIN [{$db}].dbo.mae_articulo m
                    ON m.emp_codigo = cfg.emp_codigo
                    AND m.lin_codigo = cfg.lin_codigo
                INNER JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = m.emp_codigo
                    AND a.art_codigo = m.art_codigo
                INNER JOIN [{$db}].dbo.log_cabmov b
                    ON b.emp_codigo = a.emp_codigo
                    AND b.mov_id = a.mov_id
                    AND {$filtroMov['sql']}
                LEFT JOIN [{$db}].dbo.mae_cabumedida d
                    ON d.ume_codigo = m.ume_codigo
                WHERE cfg.alm_codigo = CAST(? AS CHAR(3))
                  AND b.mov_flag <> 'A'
                  AND b.mov_fecemi <= GETDATE()
                  {$condicionExtra}
                GROUP BY
                    cfg.emp_codigo,
                    cfg.lin_codigo,
                    cfg.alm_codigo
            )
            {$cteGrupo}
        ";

        return [
            'sql' => $sql,
            'params' => array_merge($filtroMov['params'], [$almLimpio], $paramsGrupo),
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

        $cteBase = $this->cteStockConfiguradoCategoria($almLimpio, '', false);

        $cteUnificado = "
            {$cteBase['sql']},
            StockGrupo AS
            (
                SELECT
                    cg.emp_codigo,
                    cg.alm_codigo,
                    cg.id_grupo,
                    SUM(ISNULL(sc.stock_actual, 0)) AS stock_grupo,
                    SUM(ISNULL(sc.cant_articulos, 0)) AS cant_articulos_grupo,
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
                    ISNULL(sg.cant_categorias_grupo, 0) AS cant_categorias,
                    CAST(ISNULL(sg.stock_grupo, 0) AS NUMERIC(18,5)) AS stock_actual,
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
                    CAST(1 AS INT) AS cant_categorias,
                    CAST(s.stock_actual AS NUMERIC(18,5)) AS stock_actual,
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
        $busqueda = (string) ($filtros['busqueda'] ?? '');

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
        $cte = $this->cteStockConfiguradoCategoria($almLimpio, '', false);

        $sql = "
            {$cte['sql']}
            SELECT
                cfg.id_grupo,
                RTRIM(cfg.lin_codigo) AS lin_codigo,
                RTRIM(l.lin_nombre) AS lin_nombre,
                ISNULL(s.stock_actual, 0) AS stock_actual,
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
                    e.cant_categorias,
                    e.stock_actual,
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
                    e.cant_categorias,
                    e.stock_actual,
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

                s.stock_actual AS stock_actual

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

    /**
     * Registro de configuración (artículo o categoría según el almacén) con los datos del maestro y su stock físico consolidado.
     * Devuelve null si el registro no existe.
     */
    public function obtenerConfiguracion(string $empresa, string $articulo, string $almacen): ?array
    {
        if ($this->esPorCategoria($almacen)) {
            return $this->obtenerConfiguracionCategoria($empresa, $articulo, $almacen);
        }

        $db = $this->database;
        $tabla = self::TABLA_ARTICULO;
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almacen);
        $cte = $this->cteStockArticulo($almacenesConsulta);

        $sql = "
            {$cte['sql']}
            SELECT
                cfg.emp_codigo,
                cfg.art_codigo,
                cfg.alm_codigo,
                cfg.stock_minimo,
                cfg.disponible,
                {$this->columnasMaestro()},
                s.stock_actual
            FROM [{$db}].dbo.{$tabla} cfg
            LEFT JOIN [{$db}].dbo.mae_articulo m
                ON m.emp_codigo = cfg.emp_codigo
                AND m.art_codigo = cfg.art_codigo
            {$this->joinsMaestro('m')}
            LEFT JOIN StockCalculado s
                ON s.emp_codigo = cfg.emp_codigo
                AND s.art_codigo = cfg.art_codigo
            WHERE cfg.emp_codigo = ?
              AND cfg.art_codigo = ?
              AND cfg.alm_codigo = ?;
        ";

        return $this->consultarFila(
            $sql,
            array_merge($cte['params'], [$empresa, $articulo, $empresa, $articulo, $almacen]),
            'No se pudo consultar el registro'
        );
    }

    /**
     * Registro de configuración de una categoría (cfg_alerta_stock_categoria) con su stock consolidado.
     */
    private function obtenerConfiguracionCategoria(string $empresa, string $linCodigo, string $almacen): ?array
    {
        $db = $this->database;
        $tabla = self::TABLA_CATEGORIA;
        $tablaGrupo = self::TABLA_GRUPO;
        $linLimpio = trim($linCodigo);
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almacen);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $stock = $this->expresionStock();

        $sql = "
            ;WITH StockCalculado AS
            (
                SELECT
                    m.emp_codigo,
                    m.lin_codigo,
                    {$stock} AS stock_actual,
                    COUNT(DISTINCT a.art_codigo) AS cant_articulos,
                    CASE
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) IS NULL THEN ''
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) = MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                            THEN MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                        ELSE 'MIX'
                    END AS unidad_medida
                FROM [{$db}].dbo.mae_articulo m
                INNER JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = m.emp_codigo
                    AND a.art_codigo = m.art_codigo
                INNER JOIN [{$db}].dbo.log_cabmov b
                    ON b.emp_codigo = a.emp_codigo
                    AND b.mov_id = a.mov_id
                    AND {$filtroMov['sql']}
                LEFT JOIN [{$db}].dbo.mae_cabumedida d
                    ON d.ume_codigo = m.ume_codigo
                WHERE m.emp_codigo = CAST(? AS CHAR(3))
                  AND m.lin_codigo = CAST(? AS CHAR(3))
                  AND b.mov_flag <> 'A'
                  AND b.mov_fecemi <= GETDATE()
                GROUP BY m.emp_codigo, m.lin_codigo
            )
            SELECT
                cfg.emp_codigo,
                RTRIM(cfg.lin_codigo) AS art_codigo,
                RTRIM(cfg.lin_codigo) AS lin_codigo,
                cfg.alm_codigo,
                cfg.stock_minimo,
                cfg.disponible,
                RTRIM(l.lin_nombre) AS art_nombre,
                RTRIM(l.lin_nombre) AS categoria,
                '' AS fam_nombre,
                '' AS tfa_nombre,
                ISNULL(s.unidad_medida, '') AS unidad_medida,
                ISNULL(s.cant_articulos, 0) AS cant_articulos,
                s.stock_actual,
                cfg.id_grupo,
                g.nombre AS grupo_nombre
            FROM [{$db}].dbo.{$tabla} cfg
            LEFT JOIN [{$db}].dbo.mae_linea l
                ON l.lin_codigo = cfg.lin_codigo
            LEFT JOIN [{$db}].dbo.{$tablaGrupo} g
                ON g.id_grupo = cfg.id_grupo
            LEFT JOIN StockCalculado s
                ON s.emp_codigo = cfg.emp_codigo
                AND s.lin_codigo = cfg.lin_codigo
            WHERE cfg.emp_codigo = CAST(? AS CHAR(3))
              AND cfg.lin_codigo = CAST(? AS CHAR(3))
              AND cfg.alm_codigo = CAST(? AS CHAR(3));
        ";

        return $this->consultarFila(
            $sql,
            array_merge($filtroMov['params'], [$empresa, $linLimpio, $empresa, $linLimpio, $almacen]),
            'No se pudo consultar el registro'
        );
    }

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

        $almacenesConsulta = $this->resolverAlmacenesConsulta($almacen);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $stock = $this->expresionStock();

        $sql = "
            ;WITH StockCalculado AS
            (
                SELECT
                    m.lin_codigo,
                    {$stock} AS stock_actual,
                    COUNT(DISTINCT a.art_codigo) AS cant_articulos,
                    CASE
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) IS NULL THEN ''
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) = MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                            THEN MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                        ELSE 'MIX'
                    END AS unidad_medida
                FROM [{$db}].dbo.mae_articulo m
                INNER JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = m.emp_codigo
                    AND a.art_codigo = m.art_codigo
                INNER JOIN [{$db}].dbo.log_cabmov b
                    ON b.emp_codigo = a.emp_codigo
                    AND b.mov_id = a.mov_id
                    AND {$filtroMov['sql']}
                LEFT JOIN [{$db}].dbo.mae_cabumedida d
                    ON d.ume_codigo = m.ume_codigo
                WHERE m.emp_codigo = CAST(? AS CHAR(3))
                  AND m.lin_codigo = CAST(? AS CHAR(3))
                  AND b.mov_flag <> 'A'
                  AND b.mov_fecemi <= GETDATE()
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
            array_merge($filtroMov['params'], [$empresa, $linLimpio, $linLimpio])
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
    public function listarArticulosPorCategoria(string $empresa, string $almacen, string $linCodigo): array
    {
        $db = $this->database;
        $linLimpio = trim($linCodigo);
        if ($linLimpio === '') {
            return [];
        }

        $almacenesConsulta = $this->resolverAlmacenesConsulta($almacen);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $stock = $this->expresionStock();

        $sql = "
            SELECT
                RTRIM(a.art_codigo) AS art_codigo,
                RTRIM(b.alm_codigo) AS alm_codigo,
                RTRIM(m.art_nombre) AS art_nombre,
                ISNULL(RTRIM(d.ume_abrv), '') AS unidad_medida,
                ISNULL(RTRIM(f.fam_nombre), '') AS fam_nombre,
                ISNULL(RTRIM(tf.tfa_nombre), '') AS tfa_nombre,
                {$stock} AS stock_alm
            FROM [{$db}].dbo.log_cabmov b
            INNER JOIN [{$db}].dbo.log_detmov a
                ON a.emp_codigo = b.emp_codigo
                AND a.mov_id = b.mov_id
            INNER JOIN [{$db}].dbo.mae_articulo m
                ON m.emp_codigo = a.emp_codigo
                AND m.art_codigo = a.art_codigo
            {$this->joinsMaestro('m')}
            WHERE b.emp_codigo = CAST(? AS CHAR(3))
              AND {$filtroMov['sql']}
              AND m.lin_codigo = CAST(? AS CHAR(3))
              AND b.mov_flag <> 'A'
              AND b.mov_fecemi <= GETDATE()
            GROUP BY
                RTRIM(a.art_codigo),
                RTRIM(b.alm_codigo),
                RTRIM(m.art_nombre),
                ISNULL(RTRIM(d.ume_abrv), ''),
                ISNULL(RTRIM(f.fam_nombre), ''),
                ISNULL(RTRIM(tf.tfa_nombre), '')
            ORDER BY
                RTRIM(a.art_codigo) ASC,
                RTRIM(b.alm_codigo) ASC;
        ";

        $filas = $this->consultar(
            $sql,
            array_merge([$empresa], $filtroMov['params'], [$linLimpio]),
            'No se pudo consultar el desglose de artículos de la categoría'
        );

        $agrupado = $this->agruparDesglosePorCategoria($filas, $almacenesConsulta, $linLimpio);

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
     *     stock_por_almacen: array<string, float>,
     *     stock_actual: float
     * }>>
     */
    public function listarArticulosPorCategorias(string $empresa, string $almacen, array $linCodigos): array
    {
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
        $placeholdersCat = implode(', ', array_fill(0, count($codigosLimpios), 'CAST(? AS CHAR(3))'));

        $sql = "
            SELECT
                RTRIM(m.lin_codigo) AS lin_codigo,
                RTRIM(a.art_codigo) AS art_codigo,
                RTRIM(b.alm_codigo) AS alm_codigo,
                RTRIM(m.art_nombre) AS art_nombre,
                ISNULL(RTRIM(d.ume_abrv), '') AS unidad_medida,
                ISNULL(RTRIM(f.fam_nombre), '') AS fam_nombre,
                ISNULL(RTRIM(tf.tfa_nombre), '') AS tfa_nombre,
                {$stock} AS stock_alm
            FROM [{$db}].dbo.log_cabmov b
            INNER JOIN [{$db}].dbo.log_detmov a
                ON a.emp_codigo = b.emp_codigo
                AND a.mov_id = b.mov_id
            INNER JOIN [{$db}].dbo.mae_articulo m
                ON m.emp_codigo = a.emp_codigo
                AND m.art_codigo = a.art_codigo
            {$this->joinsMaestro('m')}
            WHERE b.emp_codigo = CAST(? AS CHAR(3))
              AND {$filtroMov['sql']}
              AND m.lin_codigo IN ({$placeholdersCat})
              AND b.mov_flag <> 'A'
              AND b.mov_fecemi <= GETDATE()
            GROUP BY
                RTRIM(m.lin_codigo),
                RTRIM(a.art_codigo),
                RTRIM(b.alm_codigo),
                RTRIM(m.art_nombre),
                ISNULL(RTRIM(d.ume_abrv), ''),
                ISNULL(RTRIM(f.fam_nombre), ''),
                ISNULL(RTRIM(tf.tfa_nombre), '')
            ORDER BY
                RTRIM(m.lin_codigo) ASC,
                RTRIM(a.art_codigo) ASC,
                RTRIM(b.alm_codigo) ASC;
        ";

        $filas = $this->consultar(
            $sql,
            array_merge([$empresa], $filtroMov['params'], $codigosLimpios),
            'No se pudo consultar el desglose de artículos de las categorías'
        );

        return $this->agruparDesglosePorCategoria($filas, $almacenesConsulta);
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
     *     stock_por_almacen: array<string, float>,
     *     stock_actual: float
     * }>>
     */
    private function agruparDesglosePorCategoria(
        array $filas,
        array $almacenesConsulta,
        string $linFallback = ''
    ): array {
        $porCategoria = [];

        foreach ($filas as $fila) {
            $linCod = trim((string) ($fila['lin_codigo'] ?? $linFallback));
            $artCod = trim((string) ($fila['art_codigo'] ?? ''));
            if ($linCod === '' || $artCod === '') {
                continue;
            }

            if (!isset($porCategoria[$linCod][$artCod])) {
                $porCategoria[$linCod][$artCod] = [
                    'art_codigo' => $artCod,
                    'art_nombre' => trim((string) ($fila['art_nombre'] ?? '')),
                    'unidad_medida' => trim((string) ($fila['unidad_medida'] ?? '')),
                    'fam_nombre' => trim((string) ($fila['fam_nombre'] ?? '')),
                    'tfa_nombre' => trim((string) ($fila['tfa_nombre'] ?? '')),
                    'stock_por_almacen' => array_fill_keys($almacenesConsulta, 0.0),
                    'stock_actual' => 0.0,
                ];
            }

            $almMov = trim((string) ($fila['alm_codigo'] ?? ''));
            $stockAlm = (float) ($fila['stock_alm'] ?? 0);
            if ($almMov !== '' && array_key_exists($almMov, $porCategoria[$linCod][$artCod]['stock_por_almacen'])) {
                $porCategoria[$linCod][$artCod]['stock_por_almacen'][$almMov] += $stockAlm;
            }
            $porCategoria[$linCod][$artCod]['stock_actual'] += $stockAlm;
        }

        $resultado = [];
        foreach ($porCategoria as $linCod => $mapaArticulos) {
            $lista = array_values($mapaArticulos);
            usort($lista, static function (array $a, array $b): int {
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

        $cte = "
            ;WITH StockCalculado AS
            (
                SELECT
                    m.lin_codigo,
                    {$stock} AS stock_actual,
                    COUNT(DISTINCT a.art_codigo) AS cant_articulos,
                    CASE
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) IS NULL THEN ''
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) = MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                            THEN MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                        ELSE 'MIX'
                    END AS unidad_medida
                FROM [{$db}].dbo.log_cabmov b
                INNER JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = b.emp_codigo
                    AND a.mov_id = b.mov_id
                INNER JOIN [{$db}].dbo.mae_articulo m
                    ON m.emp_codigo = a.emp_codigo
                    AND m.art_codigo = a.art_codigo
                LEFT JOIN [{$db}].dbo.mae_cabumedida d
                    ON d.ume_codigo = m.ume_codigo
                WHERE b.emp_codigo = CAST(? AS CHAR(3))
                  AND {$filtroMov['sql']}
                  AND b.mov_flag <> 'A'
                  AND b.mov_fecemi <= GETDATE()
                  AND m.lin_codigo IS NOT NULL
                  AND m.lin_codigo <> ''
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
            [$empresa, $almLimpio]
        );

        return [
            'cte' => $cte,
            'fromJoins' => $fromJoins,
            'params' => $params,
        ];
    }

    /**
     * Catálogo de artículos o categorías con movimientos o configuración en el almacén (o sus almacenes asociados),
     * con su stock físico consolidado y su disponibilidad actual (null si no está configurado).
     *
     * @throws RuntimeException Si la consulta falla.
     */
    public function listarCatalogo(string $empresa, string $almacen): array
    {
        if ($this->esPorCategoria($almacen)) {
            $base = $this->construirBaseCatalogoCategoria($empresa, $almacen);

            $sql = "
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
                    s.stock_actual,
                    c.disponible,
                    c.id_grupo,
                    gr.nombre AS grupo_nombre
                {$base['fromJoins']}
                WHERE (s.lin_codigo IS NOT NULL OR c.lin_codigo IS NOT NULL)
                ORDER BY l.lin_codigo ASC;
            ";

            return $this->consultar(
                $sql,
                $base['params'],
                'Error al consultar el catálogo de categorías'
            );
        }

        $base = $this->construirBaseCatalogo($empresa, $almacen);

        $sql = "
            {$base['cte']}
            SELECT
                RTRIM(m.art_codigo) AS art_codigo,
                {$this->columnasMaestro()},
                s.stock_actual,
                c.disponible
            {$base['fromJoins']}
            ORDER BY m.art_codigo ASC;
        ";

        return $this->consultar(
            $sql,
            $base['params'],
            'Error al consultar el catálogo de artículos'
        );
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

    /**
     * Disponibilidad (1/0) de la configuración de un artículo o categoría en un almacén.
     * Devuelve null si no está configurado.
     *
     * @throws RuntimeException Si la consulta falla.
     */
    public function obtenerDisponibleConfiguracion(string $empresa, string $almacen, string $articulo): ?int
    {
        if ($this->esPorCategoria($almacen)) {
            $tabla = self::TABLA_CATEGORIA;
            $condCodigo = 'RTRIM(lin_codigo) = ?';
            $codigoParam = trim($articulo);
        } else {
            $tabla = self::TABLA_ARTICULO;
            $condCodigo = 'art_codigo = ?';
            $codigoParam = $articulo;
        }

        $sql = "
            SELECT disponible
            FROM [{$this->database}].dbo.{$tabla}
            WHERE emp_codigo = ?
              AND {$condCodigo}
              AND alm_codigo = ?;
        ";

        $fila = $this->consultarFila(
            $sql,
            [$empresa, $codigoParam, $almacen],
            'No se pudo verificar el registro existente.'
        );

        return $fila === null ? null : (int) ($fila['disponible'] ?? 0);
    }

    /**
     * Inserta una nueva configuración de stock mínimo (artículo o categoría según el almacén).
     */
    public function insertarConfiguracion(
        string $empresa,
        string $articulo,
        string $almacen,
        string $stockMinimo,
        int $disponible
    ): void {
        if ($this->esPorCategoria($almacen)) {
            $tabla = self::TABLA_CATEGORIA;
            $columnaCodigo = 'lin_codigo';
            $codigoParam = trim($articulo);
        } else {
            $tabla = self::TABLA_ARTICULO;
            $columnaCodigo = 'art_codigo';
            $codigoParam = $articulo;
        }

        $sql = "
            INSERT INTO [{$this->database}].dbo.{$tabla}
            (
                emp_codigo,
                {$columnaCodigo},
                alm_codigo,
                stock_minimo,
                disponible
            )
            VALUES
            (
                ?,
                ?,
                ?,
                CAST(? AS NUMERIC(14,5)),
                ?
            );
        ";

        $this->ejecutar(
            $sql,
            [$empresa, $codigoParam, $almacen, $stockMinimo, $disponible],
            'No se pudo registrar la configuración.'
        );
    }

    /**
     * Actualiza stock mínimo y disponibilidad de una configuración existente
     * (por ejemplo, al reactivar un registro con borrado lógico).
     */
    public function actualizarStockYDisponible(
        string $empresa,
        string $articulo,
        string $almacen,
        string $stockMinimo,
        int $disponible
    ): void {
        if ($this->esPorCategoria($almacen)) {
            $tabla = self::TABLA_CATEGORIA;
            $condCodigo = 'RTRIM(lin_codigo) = ?';
            $codigoParam = trim($articulo);
            $mensajeError = 'No se pudo actualizar la configuración de la categoría.';
        } else {
            $tabla = self::TABLA_ARTICULO;
            $condCodigo = 'art_codigo = ?';
            $codigoParam = $articulo;
            $mensajeError = 'No se pudo actualizar la configuración del artículo.';
        }

        $sql = "
            UPDATE [{$this->database}].dbo.{$tabla}
            SET stock_minimo = CAST(? AS NUMERIC(14,5)),
                disponible = ?,
                fecha_actualizacion = SYSDATETIME()
            WHERE emp_codigo = ?
              AND {$condCodigo}
              AND alm_codigo = ?;
        ";

        $this->ejecutar(
            $sql,
            [$stockMinimo, $disponible, $empresa, $codigoParam, $almacen],
            $mensajeError
        );
    }

    /**
     * Actualiza una configuración desde la pantalla de edición.
     * Las banderas se conservan salvo que cambie el código de artículo o categoría.
     *
     * @throws RuntimeException Si la clave nueva ya existe o no se actualizó exactamente un registro.
     */
    public function actualizarConfiguracion(
        string $empresa,
        string $articuloOriginal,
        string $almacen,
        string $articuloNuevo,
        string $stockMinimo,
        int $disponible,
        bool $reiniciarBanderas,
        string $almacenNombre = ''
    ): void {
        $esCategoria = $this->esPorCategoria($almacen);

        if ($esCategoria) {
            $tabla = self::TABLA_CATEGORIA;
            $columnaCodigo = 'lin_codigo';
            $condCodigo = 'RTRIM(lin_codigo) = ?';
            $origParam = trim($articuloOriginal);
            $nuevoParam = trim($articuloNuevo);
        } else {
            $tabla = self::TABLA_ARTICULO;
            $columnaCodigo = 'art_codigo';
            $condCodigo = 'art_codigo = ?';
            $origParam = $articuloOriginal;
            $nuevoParam = $articuloNuevo;
        }

        $sql = "
            UPDATE [{$this->database}].dbo.{$tabla}
            SET
                {$columnaCodigo} = ?,
                stock_minimo = CAST(? AS NUMERIC(14,5)),
                disponible = ?,

                band_stock = CASE
                    WHEN ? = 1 THEN 0
                    ELSE band_stock
                END,

                band_correo = CASE
                    WHEN ? = 1 THEN 0
                    ELSE band_correo
                END,

                fecha_actualizacion = SYSDATETIME()

            WHERE emp_codigo = ?
              AND {$condCodigo}
              AND alm_codigo = ?;
        ";

        $reiniciar = $reiniciarBanderas ? 1 : 0;

        try {
            $filas = $this->ejecutar(
                $sql,
                [
                    $nuevoParam,
                    $stockMinimo,
                    $disponible,
                    $reiniciar,
                    $reiniciar,
                    $empresa,
                    $origParam,
                    $almacen
                ],
                'No se pudo actualizar la configuración.'
            );
        } catch (RuntimeException $e) {
            // Clave primaria duplicada.
            if ($e->getCode() === 2601 || $e->getCode() === 2627) {
                $entidad = $esCategoria ? 'La nueva categoría' : 'El nuevo código de artículo';
                throw new RuntimeException(
                    "{$entidad} ya tiene una configuración registrada para la empresa {$empresa} y el almacén {$almacen} ({$almacenNombre})."
                );
            }

            throw $e;
        }

        if ($filas !== 1) {
            throw new RuntimeException('No se pudo completar la actualización.');
        }
    }

    /**
     * Cambia la disponibilidad (1 = activo, 0 = inactivo / borrado lógico).
     * Conserva las banderas de stock y correo. Devuelve las filas afectadas.
     */
    public function actualizarDisponible(
        string $empresa,
        string $articulo,
        string $almacen,
        int $disponible
    ): int {
        if (!in_array($disponible, [0, 1], true)) {
            throw new RuntimeException(
                'El valor de disponible solo puede ser 0 o 1.'
            );
        }

        if ($this->esPorCategoria($almacen)) {
            $tabla = self::TABLA_CATEGORIA;
            $condCodigo = 'RTRIM(lin_codigo) = ?';
            $codigoParam = trim($articulo);
        } else {
            $tabla = self::TABLA_ARTICULO;
            $condCodigo = 'art_codigo = ?';
            $codigoParam = $articulo;
        }

        $sql = "
            UPDATE [{$this->database}].dbo.{$tabla}
            SET
                disponible = ?,
                fecha_actualizacion = SYSDATETIME()
            WHERE emp_codigo = ?
              AND {$condCodigo}
              AND alm_codigo = ?;
        ";

        return $this->ejecutar(
            $sql,
            [$disponible, $empresa, $codigoParam, $almacen],
            'No se pudo actualizar el estado del registro.'
        );
    }

    // ------------------------------------------------------------------
    // Gestión completa de Grupos de Categorías (dbo.cfg_grupo)
    // ------------------------------------------------------------------

    /**
     * Lista los grupos de un almacén (para filtros y desplegables).
     *
     * @return array<int, array{id_grupo: int, nombre: string, stock_minimo: float, disponible: int}>
     */
    public function listarGrupos(string $empresa, string $almacen): array
    {
        $tablaGrupo = self::TABLA_GRUPO;
        $sql = "
            SELECT
                id_grupo,
                RTRIM(nombre) AS nombre,
                stock_minimo,
                disponible
            FROM [{$this->database}].dbo.{$tablaGrupo}
            WHERE emp_codigo = CAST(? AS CHAR(3))
              AND alm_codigo = CAST(? AS CHAR(3))
            ORDER BY disponible DESC, nombre ASC;
        ";

        $filas = $this->consultar($sql, [$empresa, trim($almacen)], 'No se pudo consultar la lista de grupos');
        $out = [];
        foreach ($filas as $f) {
            $out[] = [
                'id_grupo' => (int) $f['id_grupo'],
                'nombre' => trim((string) ($f['nombre'] ?? '')),
                'stock_minimo' => (float) ($f['stock_minimo'] ?? 0),
                'disponible' => (int) ($f['disponible'] ?? 1),
            ];
        }
        return $out;
    }

    /**
     * Obtiene un grupo por ID junto con sus códigos de categoría asignados.
     */
    public function obtenerGrupoCompleto(string $empresa, string $almacen, int $idGrupo): ?array
    {
        if ($idGrupo <= 0) {
            return null;
        }

        $db = $this->database;
        $tablaGrupo = self::TABLA_GRUPO;
        $tablaCat = self::TABLA_CATEGORIA;
        $almLimpio = trim($almacen);

        $fila = $this->consultarFila(
            "SELECT
                id_grupo,
                emp_codigo,
                alm_codigo,
                RTRIM(nombre) AS nombre,
                stock_minimo,
                band_stock,
                band_correo,
                disponible
             FROM [{$db}].dbo.{$tablaGrupo}
             WHERE id_grupo = ?
               AND emp_codigo = CAST(? AS CHAR(3))
               AND alm_codigo = CAST(? AS CHAR(3));",
            [$idGrupo, $empresa, $almLimpio]
        );

        if ($fila === null) {
            return null;
        }

        $cats = $this->consultar(
            "SELECT
                RTRIM(cfg.lin_codigo) AS lin_codigo,
                RTRIM(l.lin_nombre) AS lin_nombre
             FROM [{$db}].dbo.{$tablaCat} cfg
             LEFT JOIN [{$db}].dbo.mae_linea l ON l.lin_codigo = cfg.lin_codigo
             WHERE cfg.emp_codigo = CAST(? AS CHAR(3))
               AND cfg.alm_codigo = CAST(? AS CHAR(3))
               AND cfg.id_grupo = ?
             ORDER BY cfg.lin_codigo ASC;",
            [$empresa, $almLimpio, $idGrupo],
            'No se pudieron consultar las categorías del grupo'
        );

        $fila['id_grupo'] = (int) $fila['id_grupo'];
        $fila['nombre'] = trim((string) ($fila['nombre'] ?? ''));
        $fila['disponible'] = (int) ($fila['disponible'] ?? 1);
        $fila['categorias'] = array_map(static fn(array $c): array => [
            'lin_codigo' => trim((string) ($c['lin_codigo'] ?? '')),
            'lin_nombre' => trim((string) ($c['lin_nombre'] ?? '')),
        ], $cats);

        return $fila;
    }

    /**
     * Lista las categorías configuradas en el almacén disponibles para asignar a un grupo
     * (las que no tienen grupo + las que ya pertenecen al grupo editado).
     */
    public function listarCategoriasDisponiblesParaGrupo(
        string $empresa,
        string $almacen,
        ?int $idGrupoEditar = null
    ): array {
        $db = $this->database;
        $tablaCat = self::TABLA_CATEGORIA;
        $almLimpio = trim($almacen);
        $cte = $this->cteStockConfiguradoCategoria($almLimpio, '', false);

        if ($idGrupoEditar !== null && $idGrupoEditar > 0) {
            $condGrupo = '(cfg.id_grupo IS NULL OR cfg.id_grupo = ?)';
            $params = array_merge($cte['params'], [$empresa, $almLimpio, $idGrupoEditar]);
        } else {
            $condGrupo = 'cfg.id_grupo IS NULL';
            $params = array_merge($cte['params'], [$empresa, $almLimpio]);
        }

        $sql = "
            {$cte['sql']}
            SELECT
                RTRIM(cfg.lin_codigo) AS lin_codigo,
                RTRIM(l.lin_nombre) AS lin_nombre,
                cfg.id_grupo,
                ISNULL(s.stock_actual, 0) AS stock_actual,
                ISNULL(s.cant_articulos, 0) AS cant_articulos,
                ISNULL(s.unidad_medida, '') AS unidad_medida
            FROM [{$db}].dbo.{$tablaCat} cfg
            INNER JOIN [{$db}].dbo.mae_linea l
                ON l.lin_codigo = cfg.lin_codigo
            LEFT JOIN StockCalculado s
                ON s.emp_codigo = cfg.emp_codigo
                AND s.lin_codigo = cfg.lin_codigo
                AND s.alm_codigo = cfg.alm_codigo
            WHERE cfg.emp_codigo = CAST(? AS CHAR(3))
              AND cfg.alm_codigo = CAST(? AS CHAR(3))
              AND {$condGrupo}
            ORDER BY
                CASE WHEN cfg.id_grupo IS NOT NULL THEN 0 ELSE 1 END ASC,
                cfg.lin_codigo ASC;
        ";

        $filas = $this->consultar($sql, $params, 'No se pudieron listar las categorías disponibles');
        $out = [];
        foreach ($filas as $f) {
            $out[] = [
                'lin_codigo' => trim((string) ($f['lin_codigo'] ?? '')),
                'lin_nombre' => trim((string) ($f['lin_nombre'] ?? '')),
                'id_grupo' => $f['id_grupo'] !== null ? (int) $f['id_grupo'] : null,
                'seleccionada' => ($idGrupoEditar !== null && $f['id_grupo'] !== null && (int) $f['id_grupo'] === $idGrupoEditar),
                'stock_actual' => (float) ($f['stock_actual'] ?? 0),
                'cant_articulos' => (int) ($f['cant_articulos'] ?? 0),
                'unidad_medida' => trim((string) ($f['unidad_medida'] ?? '')),
            ];
        }
        return $out;
    }

    /**
     * Crea un grupo en dbo.cfg_grupo con su stock mínimo y le asigna las categorías seleccionadas.
     *
     * @param string[] $linCodigos
     */
    public function crearGrupoConCategorias(
        string $empresa,
        string $almacen,
        string $nombre,
        string $stockMinimo,
        int $disponible,
        array $linCodigos
    ): array {
        $nombreLimpio = trim((string) preg_replace('/\s+/', ' ', $nombre));
        if ($nombreLimpio === '') {
            throw new RuntimeException('El nombre del grupo es obligatorio.');
        }
        if (mb_strlen($nombreLimpio, 'UTF-8') > 50) {
            throw new RuntimeException('El nombre del grupo admite máximo 50 caracteres.');
        }
        if (!preg_match('/^\d{1,9}(?:\.\d{1,5})?$/D', $stockMinimo)) {
            throw new RuntimeException('El stock mínimo debe ser positivo o cero, con máximo 5 decimales.');
        }
        if (!in_array($disponible, [0, 1], true)) {
            throw new RuntimeException('El valor de disponibilidad no es válido.');
        }

        $codigosLimpios = array_values(array_unique(array_filter(
            array_map(static fn(mixed $c): string => trim((string) $c), $linCodigos),
            static fn(string $c): bool => $c !== '' && strlen($c) <= 3
        )));

        $db = $this->database;
        $tablaGrupo = self::TABLA_GRUPO;
        $tablaCat = self::TABLA_CATEGORIA;
        $almLimpio = trim($almacen);

        if (sqlsrv_begin_transaction($this->connection) === false) {
            throw $this->crearErrorSql('No se pudo iniciar la transacción para crear el grupo');
        }

        try {
            $sqlIns = "
                INSERT INTO [{$db}].dbo.{$tablaGrupo}
                    (emp_codigo, alm_codigo, nombre, stock_minimo, disponible)
                OUTPUT INSERTED.id_grupo, RTRIM(INSERTED.nombre) AS nombre
                VALUES (CAST(? AS CHAR(3)), CAST(? AS CHAR(3)), ?, CAST(? AS NUMERIC(14,5)), ?);
            ";

            $stmt = sqlsrv_query($this->connection, $sqlIns, [$empresa, $almLimpio, $nombreLimpio, $stockMinimo, $disponible]);
            if ($stmt === false) {
                $errores = sqlsrv_errors(SQLSRV_ERR_ERRORS) ?: [];
                foreach ($errores as $err) {
                    $cod = (int) ($err['code'] ?? 0);
                    if ($cod === 2601 || $cod === 2627) {
                        throw new RuntimeException("Ya existe un grupo llamado '{$nombreLimpio}' en este almacén.");
                    }
                }
                throw $this->crearErrorSql('No se pudo crear el grupo');
            }

            $filaGrp = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
            sqlsrv_free_stmt($stmt);

            if (!is_array($filaGrp) || empty($filaGrp['id_grupo'])) {
                throw new RuntimeException('No se pudo recuperar el ID del grupo creado.');
            }

            $idGrupo = (int) $filaGrp['id_grupo'];

            if (!empty($codigosLimpios)) {
                $this->vincularCategoriasAGrupoEnTransaccion($empresa, $almLimpio, $idGrupo, $codigosLimpios);
            }

            sqlsrv_commit($this->connection);

            return [
                'id_grupo' => $idGrupo,
                'nombre' => trim((string) ($filaGrp['nombre'] ?? $nombreLimpio)),
                'cant_categorias' => count($codigosLimpios),
            ];
        } catch (\Throwable $e) {
            sqlsrv_rollback($this->connection);
            throw $e;
        }
    }

    /**
     * Actualiza nombre, stock mínimo, disponibilidad y categorías asignadas de un grupo.
     * Las categorías desmarcadas quedan con id_grupo = NULL (vuelven a ser independientes).
     *
     * @param string[] $linCodigos
     */
    public function actualizarGrupoConCategorias(
        string $empresa,
        string $almacen,
        int $idGrupo,
        string $nombre,
        string $stockMinimo,
        int $disponible,
        array $linCodigos
    ): array {
        if ($idGrupo <= 0) {
            throw new RuntimeException('Identificador de grupo no válido.');
        }
        $nombreLimpio = trim((string) preg_replace('/\s+/', ' ', $nombre));
        if ($nombreLimpio === '') {
            throw new RuntimeException('El nombre del grupo es obligatorio.');
        }
        if (mb_strlen($nombreLimpio, 'UTF-8') > 50) {
            throw new RuntimeException('El nombre del grupo admite máximo 50 caracteres.');
        }
        if (!preg_match('/^\d{1,9}(?:\.\d{1,5})?$/D', $stockMinimo)) {
            throw new RuntimeException('El stock mínimo debe ser positivo o cero, con máximo 5 decimales.');
        }
        if (!in_array($disponible, [0, 1], true)) {
            throw new RuntimeException('El valor de disponibilidad no es válido.');
        }

        $actual = $this->obtenerGrupoCompleto($empresa, $almacen, $idGrupo);
        if ($actual === null) {
            throw new RuntimeException('El grupo que intentas editar no existe.');
        }

        $codigosActuales = array_map(static fn(array $c): string => $c['lin_codigo'], $actual['categorias']);
        sort($codigosActuales);

        $codigosNuevos = array_values(array_unique(array_filter(
            array_map(static fn(mixed $c): string => trim((string) $c), $linCodigos),
            static fn(string $c): bool => $c !== '' && strlen($c) <= 3
        )));
        sort($codigosNuevos);

        $cambiaronCategorias = ($codigosActuales !== $codigosNuevos);

        $db = $this->database;
        $tablaGrupo = self::TABLA_GRUPO;
        $tablaCat = self::TABLA_CATEGORIA;
        $almLimpio = trim($almacen);

        if (sqlsrv_begin_transaction($this->connection) === false) {
            throw $this->crearErrorSql('No se pudo iniciar la transacción para actualizar el grupo');
        }

        try {
            $reiniciarBanderas = $cambiaronCategorias ? 1 : 0;
            $sqlUpdGrp = "
                UPDATE [{$db}].dbo.{$tablaGrupo}
                SET nombre = ?,
                    stock_minimo = CAST(? AS NUMERIC(14,5)),
                    disponible = ?,
                    band_stock = CASE WHEN ? = 1 THEN 0 ELSE band_stock END,
                    band_correo = CASE WHEN ? = 1 THEN 0 ELSE band_correo END,
                    fecha_actualizacion = SYSDATETIME()
                WHERE id_grupo = ?
                  AND emp_codigo = CAST(? AS CHAR(3))
                  AND alm_codigo = CAST(? AS CHAR(3));
            ";

            try {
                $this->ejecutar(
                    $sqlUpdGrp,
                    [$nombreLimpio, $stockMinimo, $disponible, $reiniciarBanderas, $reiniciarBanderas, $idGrupo, $empresa, $almLimpio],
                    'No se pudo actualizar el grupo.'
                );
            } catch (RuntimeException $e) {
                if ($e->getCode() === 2601 || $e->getCode() === 2627) {
                    throw new RuntimeException("Ya existe otro grupo llamado '{$nombreLimpio}' en este almacén.");
                }
                throw $e;
            }

            if ($cambiaronCategorias) {
                // 1. Liberar categorías que antes pertenecían a este grupo
                $this->ejecutar(
                    "UPDATE [{$db}].dbo.{$tablaCat}
                     SET id_grupo = NULL,
                         band_stock = 0,
                         band_correo = 0,
                         fecha_actualizacion = SYSDATETIME()
                     WHERE emp_codigo = CAST(? AS CHAR(3))
                       AND alm_codigo = CAST(? AS CHAR(3))
                       AND id_grupo = ?;",
                    [$empresa, $almLimpio, $idGrupo],
                    'No se pudieron desvincular las categorías anteriores del grupo.'
                );

                // 2. Asignar las categorías seleccionadas (inserta automáticamente si viene del catálogo ERP)
                if (!empty($codigosNuevos)) {
                    $this->vincularCategoriasAGrupoEnTransaccion($empresa, $almLimpio, $idGrupo, $codigosNuevos);
                }
            }

            sqlsrv_commit($this->connection);

            return [
                'id_grupo' => $idGrupo,
                'nombre' => $nombreLimpio,
                'cant_categorias' => count($codigosNuevos),
            ];
        } catch (\Throwable $e) {
            sqlsrv_rollback($this->connection);
            throw $e;
        }
    }

    /**
     * Vincula una lista de códigos de categoría a un grupo dentro de una transacción activa.
     * Si alguna categoría aún no existe en cfg_alerta_stock_categoria (agregada directo desde el catálogo),
     * valida que exista en mae_linea y la inserta automáticamente vinculada al grupo.
     *
     * @param string[] $codigos
     */
    private function vincularCategoriasAGrupoEnTransaccion(
        string $empresa,
        string $almacen,
        int $idGrupo,
        array $codigos
    ): void {
        $db = $this->database;
        $tablaCat = self::TABLA_CATEGORIA;

        foreach ($codigos as $cod) {
            $linLimpio = trim($cod);
            if ($linLimpio === '' || strlen($linLimpio) > 3) {
                continue;
            }

            $existente = $this->consultarFila(
                "SELECT id_grupo
                 FROM [{$db}].dbo.{$tablaCat}
                 WHERE emp_codigo = CAST(? AS CHAR(3))
                   AND RTRIM(lin_codigo) = ?
                   AND alm_codigo = CAST(? AS CHAR(3));",
                [$empresa, $linLimpio, $almacen]
            );

            if ($existente !== null) {
                $grpActual = $existente['id_grupo'] !== null ? (int) $existente['id_grupo'] : null;
                if ($grpActual !== null && $grpActual !== $idGrupo) {
                    throw new RuntimeException("La categoría '{$linLimpio}' ya pertenece a otro grupo.");
                }

                $this->ejecutar(
                    "UPDATE [{$db}].dbo.{$tablaCat}
                     SET id_grupo = ?,
                         disponible = 1,
                         fecha_actualizacion = SYSDATETIME()
                     WHERE emp_codigo = CAST(? AS CHAR(3))
                       AND RTRIM(lin_codigo) = ?
                       AND alm_codigo = CAST(? AS CHAR(3));",
                    [$idGrupo, $empresa, $linLimpio, $almacen],
                    "No se pudo vincular la categoría '{$linLimpio}' al grupo."
                );
            } else {
                if (!$this->existeCategoria($linLimpio)) {
                    throw new RuntimeException("La categoría '{$linLimpio}' no existe en el catálogo maestro (mae_linea).");
                }

                $this->ejecutar(
                    "INSERT INTO [{$db}].dbo.{$tablaCat}
                        (id_grupo, emp_codigo, lin_codigo, alm_codigo, stock_minimo, disponible)
                     VALUES
                        (?, CAST(? AS CHAR(3)), CAST(? AS CHAR(3)), CAST(? AS CHAR(3)), CAST(0 AS NUMERIC(14,5)), 1);",
                    [$idGrupo, $empresa, $linLimpio, $almacen],
                    "No se pudo registrar la categoría '{$linLimpio}' en el grupo."
                );
            }
        }
    }

    /**
     * Asigna rápidamente una categoría independiente a un grupo existente (o la quita si $idGrupo es null).
     */
    public function asignarCategoriaAGrupo(
        string $empresa,
        string $linCodigo,
        string $almacen,
        ?int $idGrupo
    ): array {
        $linLimpio = trim($linCodigo);
        if ($linLimpio === '' || strlen($linLimpio) > 3) {
            throw new RuntimeException('Código de categoría no válido.');
        }

        $idGrupoNuevo = ($idGrupo !== null && $idGrupo > 0) ? $idGrupo : null;
        $grupoNombre = null;

        if ($idGrupoNuevo !== null) {
            $grp = $this->obtenerGrupoCompleto($empresa, $almacen, $idGrupoNuevo);
            if ($grp === null) {
                throw new RuntimeException('El grupo seleccionado no existe.');
            }
            $grupoNombre = $grp['nombre'];
        }

        $db = $this->database;
        $tablaCat = self::TABLA_CATEGORIA;
        $tablaGrupo = self::TABLA_GRUPO;
        $almLimpio = trim($almacen);

        if (sqlsrv_begin_transaction($this->connection) === false) {
            throw $this->crearErrorSql('No se pudo iniciar la transacción');
        }

        try {
            $filas = $this->ejecutar(
                "UPDATE [{$db}].dbo.{$tablaCat}
                 SET id_grupo = ?,
                     band_stock = 0,
                     band_correo = 0,
                     fecha_actualizacion = SYSDATETIME()
                 WHERE emp_codigo = CAST(? AS CHAR(3))
                   AND RTRIM(lin_codigo) = ?
                   AND alm_codigo = CAST(? AS CHAR(3));",
                [$idGrupoNuevo, $empresa, $linLimpio, $almLimpio],
                'No se pudo actualizar el grupo de la categoría.'
            );

            if ($filas !== 1) {
                throw new RuntimeException("No se encontró la categoría '{$linLimpio}' en este almacén.");
            }

            if ($idGrupoNuevo !== null) {
                $this->ejecutar(
                    "UPDATE [{$db}].dbo.{$tablaGrupo}
                     SET band_stock = 0,
                         band_correo = 0,
                         fecha_actualizacion = SYSDATETIME()
                     WHERE id_grupo = ?
                       AND emp_codigo = CAST(? AS CHAR(3))
                       AND alm_codigo = CAST(? AS CHAR(3));",
                    [$idGrupoNuevo, $empresa, $almLimpio],
                    'No se pudieron reiniciar las banderas del grupo.'
                );
            }

            sqlsrv_commit($this->connection);
        } catch (\Throwable $e) {
            sqlsrv_rollback($this->connection);
            throw $e;
        }

        return [
            'lin_codigo' => $linLimpio,
            'id_grupo' => $idGrupoNuevo,
            'grupo_nombre' => $grupoNombre,
        ];
    }

    /**
     * Activa o desactiva un grupo en dbo.cfg_grupo.
     */
    public function actualizarDisponibleGrupo(
        string $empresa,
        string $almacen,
        int $idGrupo,
        int $disponible
    ): int {
        if (!in_array($disponible, [0, 1], true)) {
            throw new RuntimeException('El valor de disponible solo puede ser 0 o 1.');
        }

        $tablaGrupo = self::TABLA_GRUPO;
        $sql = "
            UPDATE [{$this->database}].dbo.{$tablaGrupo}
            SET disponible = ?,
                fecha_actualizacion = SYSDATETIME()
            WHERE id_grupo = ?
              AND emp_codigo = CAST(? AS CHAR(3))
              AND alm_codigo = CAST(? AS CHAR(3));
        ";

        return $this->ejecutar(
            $sql,
            [$disponible, $idGrupo, $empresa, trim($almacen)],
            'No se pudo actualizar el estado del grupo.'
        );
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