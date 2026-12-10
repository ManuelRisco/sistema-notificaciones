<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\Email\Service\EmailService;

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

try {
    $emailService = new EmailService();

    $almacenesSoportados = function_exists('getAlmacenesSoportados') ? getAlmacenesSoportados() : [];
    $almCodigoDefecto = !empty($almacenesSoportados) ? (string) array_key_first($almacenesSoportados) : '';

    // Permite pasar el código de almacén por argumento (ej: php probar_correo.php 001) o usar el primero de la configuración
    $almCodigo = isset($argv[1]) && trim((string)$argv[1]) !== '' ? trim((string)$argv[1]) : $almCodigoDefecto;

    if ($almCodigo === '') {
        throw new RuntimeException('No hay almacenes configurados en config/almacenes.php');
    }

    $nombreAlmacen = function_exists('getNombreAlmacen') ? getNombreAlmacen($almCodigo) : "Almacén {$almCodigo}";

    $esPorCategoria = function_exists('esMonitoreoPorCategoria') && esMonitoreoPorCategoria($almCodigo);

    // Artículo o categoría simulada en alerta para la prueba
    $articulo = [
        'art_codigo'    => $esPorCategoria ? '999' : 'PRUEBA-TEST',
        'descripcion'   => $esPorCategoria
            ? "CATEGORÍA DE PRUEBA ({$nombreAlmacen})"
            : "ARTÍCULO DE PRUEBA ({$nombreAlmacen})",
        'alm_codigo'    => $almCodigo,
        'modo_monitoreo' => $esPorCategoria ? 'categoria' : 'articulo',
        'unidad_medida' => 'KG',
        'categoria'     => 'PRUEBA',
        'fam_nombre'    => 'FAMILIA TEST',
        'tfa_nombre'    => 'TIPO TEST',
        'stock_actual'  => 10,
        'stock_minimo'  => 25,
    ];

    if ($esPorCategoria) {
        $almacenesConsulta = function_exists('getAlmacenesConsulta') ? getAlmacenesConsulta($almCodigo) : [$almCodigo];
        $stockEjemplo1 = array_fill_keys($almacenesConsulta, 0.0);
        $stockEjemplo2 = array_fill_keys($almacenesConsulta, 0.0);
        if (!empty($almacenesConsulta)) {
            $stockEjemplo1[$almacenesConsulta[0]] = 6.0;
            $ultimoAlm = $almacenesConsulta[count($almacenesConsulta) - 1];
            $stockEjemplo2[$ultimoAlm] = 4.0;
        }

        $articulo['cant_articulos'] = 2;
        $articulo['articulos_desglose'] = [
            [
                'art_codigo'        => 'TEST-ART-001',
                'art_nombre'        => 'ARTÍCULO DE PRUEBA 1 (DESGLOSE)',
                'unidad_medida'     => 'KG',
                'stock_por_almacen' => $stockEjemplo1,
                'stock_actual'      => 6.0,
            ],
            [
                'art_codigo'        => 'TEST-ART-002',
                'art_nombre'        => 'ARTÍCULO DE PRUEBA 2 (DESGLOSE)',
                'unidad_medida'     => 'KG',
                'stock_por_almacen' => $stockEjemplo2,
                'stock_actual'      => 4.0,
            ],
        ];
    }

    $destinatarios = $emailService->obtenerDestinatariosPorAlmacen($almCodigo);

    echo "Almacén evaluado: [{$almCodigo}] {$nombreAlmacen}\n";
    echo "Destinatarios detectados en .env (SISTEMAS_MAIL_DESTINO_{$almCodigo}):\n";
    foreach ($destinatarios as $correo) {
        echo "  - [{$correo}]\n";
    }
    echo "Total: " . count($destinatarios) . " destinatario(s)\n";
    echo "----------------------------------------\n";
    echo "Iniciando envío de correo de prueba...\n";

    $emailService->enviarAlertasPorAlmacen($almCodigo, [$articulo], $destinatarios);

    echo "========================================\n";
    echo "¡CORREO ENVIADO CORRECTAMENTE A TODOS LOS DESTINATARIOS!\n";
    echo "========================================\n";

} catch (Throwable $e) {
    fwrite(
        STDERR,
        "ERROR: " . $e->getMessage() . PHP_EOL
    );
    exit(1);
}
