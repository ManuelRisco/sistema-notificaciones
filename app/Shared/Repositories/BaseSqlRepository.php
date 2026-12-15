<?php

declare(strict_types=1);

namespace App\Shared\Repositories;

use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Repositorio base para consultas SQL Server parametrizadas mediante PDO (pdo_sqlsrv) en Laravel.
 * Centraliza el nombre validado de la BD activa, consultas, escritura y transacciones.
 */
abstract class BaseSqlRepository
{
    protected string $database;
    protected string $connectionName;

    public function __construct(?string $database = null, string $connectionName = 'sqlsrv')
    {
        $this->connectionName = $connectionName;
        $dbName = ($database !== null && trim($database) !== '')
            ? $database
            : (string) config("database.connections.{$connectionName}.database", env('DB_DATABASE', ''));

        $this->database = $this->validarDatabase($dbName);
    }

    protected function validarDatabase(string $db): string
    {
        $cleaned = trim($db);
        if ($cleaned === '' || !preg_match('/\A[A-Za-z0-9_]+\z/', $cleaned)) {
            throw new RuntimeException("El nombre de la base de datos '{$cleaned}' no es válido.");
        }
        return $cleaned;
    }

    protected function pdo(): PDO
    {
        return DB::connection($this->connectionName)->getPdo();
    }

    protected function prepararYEjecutar(string $sql, array $params): PDOStatement
    {
        $stmt = $this->pdo()->prepare($sql);
        $indice = 1;
        foreach (array_values($params) as $valor) {
            if (is_int($valor)) {
                $tipo = PDO::PARAM_INT;
            } elseif (is_bool($valor)) {
                $tipo = PDO::PARAM_BOOL;
            } elseif ($valor === null) {
                $tipo = PDO::PARAM_NULL;
            } else {
                $tipo = PDO::PARAM_STR;
            }
            $stmt->bindValue($indice, $valor, $tipo);
            $indice++;
        }
        $stmt->execute();
        return $stmt;
    }

    /**
     * Ejecuta un SELECT parametrizado y devuelve todas las filas como arreglos asociativos.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function consultar(string $sql, array $params = [], string $mensajeError = 'Error al consultar la base de datos.'): array
    {
        try {
            $stmt = $this->prepararYEjecutar($sql, $params);
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return is_array($filas) ? $filas : [];
        } catch (PDOException $e) {
            throw $this->envolverErrorPdo($mensajeError, $e);
        }
    }

    /**
     * Ejecuta un SELECT y devuelve únicamente la primera fila o null.
     *
     * @return ?array<string, mixed>
     */
    protected function consultarFila(string $sql, array $params = [], ?string $mensajeError = null): ?array
    {
        try {
            $stmt = $this->prepararYEjecutar($sql, $params);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return is_array($fila) ? $fila : null;
        } catch (PDOException $e) {
            if ($mensajeError !== null) {
                throw $this->envolverErrorPdo($mensajeError, $e);
            }
            return null;
        }
    }

    /**
     * Ejecuta un INSERT/UPDATE/DELETE parametrizado y devuelve el número de filas afectadas.
     */
    protected function ejecutar(
        string $sql,
        array $params = [],
        string $mensajeError = 'No se pudo completar la operación en base de datos.',
        bool $detallarSql = false
    ): int {
        try {
            $stmt = $this->prepararYEjecutar($sql, $params);
            $afectadas = $stmt->rowCount();
            $stmt->closeCursor();
            return $afectadas;
        } catch (PDOException $e) {
            throw $this->envolverErrorPdo($mensajeError, $e, $detallarSql);
        }
    }

    /**
     * Ejecuta un INSERT/UPDATE con cláusula OUTPUT y devuelve la primera fila retornada.
     *
     * @return ?array<string, mixed>
     */
    protected function ejecutarConFila(
        string $sql,
        array $params = [],
        string $mensajeError = 'No se pudo completar la operación en base de datos.'
    ): ?array {
        try {
            $stmt = $this->prepararYEjecutar($sql, $params);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
            return is_array($fila) ? $fila : null;
        } catch (PDOException $e) {
            throw $this->envolverErrorPdo($mensajeError, $e);
        }
    }

    /**
     * Ejecuta un callback dentro de una transacción PDO con rollback automático ante error.
     */
    protected function transaccion(callable $fn): mixed
    {
        $pdo = $this->pdo();
        $iniciadaAqui = !$pdo->inTransaction();
        if ($iniciadaAqui && !$pdo->beginTransaction()) {
            throw new RuntimeException('No se pudo iniciar la transacción en SQL Server.');
        }

        try {
            $resultado = $fn();
            if ($iniciadaAqui && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return $resultado;
        } catch (Throwable $e) {
            if ($iniciadaAqui && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    protected function envolverErrorPdo(string $mensaje, PDOException $e, bool $detallarSql = true): RuntimeException
    {
        $codigoSql = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : (int) $e->getCode();
        $detalle = trim((string) ($e->errorInfo[2] ?? $e->getMessage()));
        return new RuntimeException(
            ($detallarSql && $detalle !== '') ? "{$mensaje}: {$detalle}" : $mensaje,
            $codigoSql,
            $e
        );
    }
}
