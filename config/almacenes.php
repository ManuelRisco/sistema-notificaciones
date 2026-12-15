<?php

declare(strict_types=1);

return [
    'empresa_defecto' => env('ERP_EMPRESA_DEFECTO', '001'),

    'soportados' => [
        '003' => [
            'codigo' => '003',
            'modo_monitoreo' => 'articulo',
            'almacenes_consulta' => ['003'],
            'almacenes_nombres' => [
                '003' => 'Tintas, Solventes y Adhesivos',
            ],
            'nombre' => 'Tintas y Solventes',
            'nombre_erp' => 'ALMACEN TINTAS SOLVENTES Y ADHESIVOS',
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
            'nombre_erp' => 'ALMACEN VERDE MP | DEPOSITO TEMPORAL CALLAO | ALMACEN NUEVO',
        ],
    ],
];
