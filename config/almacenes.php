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
            'modo_monitoreo' => 'articulo',
            'almacenes_consulta' => ['003'],
            'almacenes_nombres' => [
                '003' => 'Tintas, Solventes y Adhesivos',
            ],
            'nombre' => 'Tintas y Solventes',
            'nombre_erp' => 'ALMACEN TINTAS SOLVENTES Y ADHESIVOS'
        ],
        '001' => [
            'codigo' => '001',
            'modo_monitoreo' => 'categoria',
            'almacenes_consulta' => ['001', '208', '209'],
            'almacenes_nombres' => [
                '001' => 'Almacén Verde MP',
                '208' => 'Depósito Temporal Callao',
                '209' => 'Almacén Nuevo',
            ],
            'nombre' => 'Materia Prima',
            'nombre_erp' => 'ALMACEN VERDE MP | DEPOSITO TEMPORAL CALLAO | ALMACEN NUEVO'
        ]
    ];
}

/**
 * Retorna el modo de monitoreo configurado para un almacén ('articulo' o 'categoria').
 */
function getModoMonitoreoAlmacen(string $almCodigo): string
{
    $codigo = trim($almCodigo);
    $alms = getAlmacenesSoportados();
    $modo = $alms[$codigo]['modo_monitoreo'] ?? 'articulo';

    return $modo === 'categoria' ? 'categoria' : 'articulo';
}

/**
 * Indica si el almacén monitorea el stock agrupado por categoría (mae_linea).
 */
function esMonitoreoPorCategoria(string $almCodigo): bool
{
    return getModoMonitoreoAlmacen($almCodigo) === 'categoria';
}

/**
 * Retorna la lista de códigos de almacén soportados que operan bajo un modo dado ('articulo' o 'categoria').
 *
 * @return string[]
 */
function getAlmacenesPorModo(string $modo): array
{
    $modoNormalizado = $modo === 'categoria' ? 'categoria' : 'articulo';
    $resultado = [];

    foreach (getAlmacenesSoportados() as $codigo => $info) {
        if (getModoMonitoreoAlmacen((string) $codigo) === $modoNormalizado) {
            $resultado[] = (string) $codigo;
        }
    }

    return $resultado;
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
 * Retorna un mapa código => nombre descriptivo de cada almacén físico consultado.
 *
 * @return array<string, string>
 */
function getNombresAlmacenesConsulta(string $almCodigo): array
{
    $codigo = trim($almCodigo);
    $alms = getAlmacenesSoportados();
    $nombresConfig = (isset($alms[$codigo]['almacenes_nombres']) && is_array($alms[$codigo]['almacenes_nombres']))
        ? $alms[$codigo]['almacenes_nombres']
        : [];

    $mapa = [];
    foreach (getAlmacenesConsulta($codigo) as $cod) {
        $nombre = isset($nombresConfig[$cod]) ? trim((string) $nombresConfig[$cod]) : '';
        $mapa[$cod] = $nombre !== '' ? $nombre : "Almacén {$cod}";
    }

    return $mapa;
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

