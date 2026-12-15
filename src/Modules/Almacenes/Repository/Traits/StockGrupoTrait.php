<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits;

use RuntimeException;

/**
 * Gestión CRUD completa de grupos de categorías (dbo.cfg_grupo) y vinculación de categorías.
 */
trait StockGrupoTrait
{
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
        $cte = $this->cteStockConfiguradoCategoria($almLimpio);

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
        ['nombre' => $nombreLimpio, 'codigos' => $codigosLimpios] = $this->validarYNormalizarDatosGrupo(
            $nombre,
            $stockMinimo,
            $disponible,
            $linCodigos
        );

        $db = $this->database;
        $tablaGrupo = self::TABLA_GRUPO;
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
        ['nombre' => $nombreLimpio, 'codigos' => $codigosNuevos] = $this->validarYNormalizarDatosGrupo(
            $nombre,
            $stockMinimo,
            $disponible,
            $linCodigos
        );

        $actual = $this->obtenerGrupoCompleto($empresa, $almacen, $idGrupo);
        if ($actual === null) {
            throw new RuntimeException('El grupo que intentas editar no existe.');
        }

        $codigosActuales = array_map(static fn(array $c): string => $c['lin_codigo'], $actual['categorias']);
        sort($codigosActuales);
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

                $this->sembrarArticulosInicialesCategoria($empresa, $almacen, $linLimpio);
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
     * Valida nombre, stock mínimo, disponibilidad y normaliza la lista de categorías de un grupo.
     *
     * @param string[] $linCodigos
     * @return array{nombre: string, codigos: string[]}
     */
    private function validarYNormalizarDatosGrupo(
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
        if (!preg_match('/^\d{1,9}$/D', $stockMinimo)) {
            throw new RuntimeException('El stock mínimo debe ser un número entero positivo o cero.');
        }
        if (!in_array($disponible, [0, 1], true)) {
            throw new RuntimeException('El valor de disponibilidad no es válido.');
        }

        $codigosLimpios = array_values(array_unique(array_filter(
            array_map(static fn(mixed $c): string => trim((string) $c), $linCodigos),
            static fn(string $c): bool => $c !== '' && strlen($c) <= 3
        )));

        return [
            'nombre' => $nombreLimpio,
            'codigos' => $codigosLimpios,
        ];
    }
}
