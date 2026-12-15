<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Repository\Traits;

use RuntimeException;

/**
 * Lectura, creación, edición y cambio de disponibilidad de configuraciones de stock mínimo.
 */
trait StockConfigCrudTrait
{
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
        $tablaCatArt = self::TABLA_CAT_ARTICULO;
        $linLimpio = trim($linCodigo);
        $almacenesConsulta = $this->resolverAlmacenesConsulta($almacen);
        $filtroMov = $this->construirCondicionAlmacenes('b.alm_codigo', $almacenesConsulta);
        $stock = $this->expresionStock();

        $joinControl = '';
        $paramsControl = [];
        if ($this->tieneTablaCategoriaArticulo()) {
            $joinControl = "
                INNER JOIN [{$db}].dbo.{$tablaCatArt} ca
                    ON ca.emp_codigo = m.emp_codigo
                    AND ca.lin_codigo = m.lin_codigo
                    AND ca.alm_codigo = CAST(? AS CHAR(3))
                    AND ca.art_codigo = m.art_codigo
                    AND ca.estado = 'ACTIVO'";
            $paramsControl = [$almacen];
        }

        $countArtExpr = $this->tieneTablaCategoriaArticulo()
            ? 'COUNT(DISTINCT m.art_codigo)'
            : 'COUNT(DISTINCT CASE WHEN b.mov_id IS NOT NULL THEN m.art_codigo END)';

        $sql = "
            ;WITH StockCalculado AS
            (
                SELECT
                    m.emp_codigo,
                    m.lin_codigo,
                    ISNULL({$stock}, 0) AS stock_actual,
                    {$countArtExpr} AS cant_articulos,
                    CASE
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) IS NULL THEN ''
                        WHEN MIN(NULLIF(RTRIM(d.ume_abrv), '')) = MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                            THEN MAX(NULLIF(RTRIM(d.ume_abrv), ''))
                        ELSE 'MIX'
                    END AS unidad_medida
                FROM [{$db}].dbo.mae_articulo m
                {$joinControl}
                LEFT JOIN [{$db}].dbo.log_detmov a
                    ON a.emp_codigo = m.emp_codigo
                    AND a.art_codigo = m.art_codigo
                LEFT JOIN [{$db}].dbo.log_cabmov b
                    ON b.emp_codigo = a.emp_codigo
                    AND b.mov_id = a.mov_id
                    AND {$filtroMov['sql']}
                    AND b.mov_flag <> 'A'
                    AND b.mov_fecemi <= GETDATE()
                LEFT JOIN [{$db}].dbo.mae_cabumedida d
                    ON d.ume_codigo = m.ume_codigo
                WHERE m.emp_codigo = CAST(? AS CHAR(3))
                  AND m.lin_codigo = CAST(? AS CHAR(3))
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
            array_merge($paramsControl, $filtroMov['params'], [$empresa, $linLimpio, $empresa, $linLimpio, $almacen]),
            'No se pudo consultar el registro'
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

        if ($this->esPorCategoria($almacen)) {
            $this->sembrarArticulosInicialesCategoria($empresa, $almacen, $codigoParam);
        }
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

        if ($disponible === 1 && $this->esPorCategoria($almacen)) {
            $this->sembrarArticulosInicialesCategoria($empresa, $almacen, $codigoParam);
        }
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

        if ($esCategoria && $origParam !== $nuevoParam) {
            $this->sembrarArticulosInicialesCategoria($empresa, $almacen, $nuevoParam);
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
}
