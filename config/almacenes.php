<?php

declare(strict_types=1);

/**
 * Catálogo de almacenes soportados en el Sistema de Alertas de Stock.
 */
function getAlmacenesSoportados(): array
{
    return [
        '003' => [
            'codigo' => '003',
            'almacenes_consulta' => ['003'],
            'nombre' => 'Tintas y Solventes',
            'nombre_erp' => 'ALMACEN TINTAS SOLVENTES Y ADHESIVOS'
        ],
        '001' => [
            'codigo' => '001',
            'almacenes_consulta' => ['001', '208', '209'],
            'nombre' => 'Materia Prima',
            'nombre_erp' => 'ALMACEN VERDE MP · DEPOSITO TEMPORAL CALLAO · ALMACEN NUEVO'
        ]
    ];
}

/**
 * Retorna la lista de códigos de almacén reales del ERP que deben consultarse
 * para calcular el stock del almacén lógico indicado.
 * Por ejemplo: '001' (Materia Prima) consulta ['001', '208', '209']; '003' consulta ['003'].
 *
 * @return string[]
 */
function getAlmacenesConsulta(string $almCodigo): array
{
    $codigo = trim($almCodigo);
    if ($codigo === '') {
        return [];
    }

    $alms = getAlmacenesSoportados();
    if (isset($alms[$codigo]['almacenes_consulta']) && is_array($alms[$codigo]['almacenes_consulta'])) {
        $codigos = array_values(array_unique(array_filter(
            array_map(static fn(mixed $c): string => trim((string) $c), $alms[$codigo]['almacenes_consulta']),
            static fn(string $c): bool => $c !== ''
        )));

        if (!empty($codigos)) {
            return $codigos;
        }
    }

    return [$codigo];
}

/**
 * Retorna una etiqueta legible con los códigos de almacén monitoreados (ej.: "001, 208, 209" o "003").
 */
function getEtiquetaAlmacenes(string $almCodigo): string
{
    $codigos = getAlmacenesConsulta($almCodigo);
    if (empty($codigos)) {
        return trim($almCodigo);
    }

    return implode(', ', $codigos);
}

/**
 * Indica si el almacén configurado agrupa más de un almacén físico del ERP.
 */
function esAlmacenCompuesto(string $almCodigo): bool
{
    return count(getAlmacenesConsulta($almCodigo)) > 1;
}

/**
 * Retorna el nombre amigable de un almacén dado su código.
 */
function getNombreAlmacen(string $almCodigo): string
{
    $codigo = trim($almCodigo);
    $alms = getAlmacenesSoportados();

    if (isset($alms[$codigo])) {
        return $alms[$codigo]['nombre'];
    }

    return "Almacén {$codigo}";
}

/**
 * Comprueba si un código de almacén es soportado por el sistema.
 */
function esAlmacenSoportado(string $almCodigo): bool
{
    $codigo = trim($almCodigo);
    $alms = getAlmacenesSoportados();

    return isset($alms[$codigo]);
}

/**
 * Retorna el código de empresa fijo del ERP (configuración de dominio junto al catálogo de almacenes).
 */
function getEmpresaDefecto(): string
{
    return '001';
}

