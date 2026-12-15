<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Almacenes\Services\AlertaRunnerService;
use Illuminate\Console\Command;
use Throwable;

class ProcesarAlertasStockCommand extends Command
{
    protected $signature = 'alertas:procesar
        {--simular : Modo simulación (no modifica SQL Server ni envía correos)}
        {--detalle : Muestra el desglose completo aunque no existan alertas}
        {--almacen= : Código de almacén específico a procesar (ej. 001 o 003)}
        {--json : Imprime el resumen estructurado en formato JSON}';

    protected $description = 'Evalúa niveles de stock mínimo, detecta artículos nuevos y despacha alertas por correo';

    public function handle(AlertaRunnerService $runner): int
    {
        $modoSimulacion = (bool) $this->option('simular');
        $mostrarDetalle = (bool) $this->option('detalle');
        $formatoJson = (bool) $this->option('json');
        $almacen = $this->option('almacen');
        $almacenFiltro = is_string($almacen) && trim($almacen) !== '' ? trim($almacen) : null;

        try {
            $resultado = $runner->ejecutar($modoSimulacion, $almacenFiltro, $mostrarDetalle);

            if ($resultado['en_curso']) {
                if ($formatoJson) {
                    $this->line((string) json_encode([
                        'exito' => true,
                        'en_curso' => true,
                    ], JSON_UNESCAPED_UNICODE));
                } else {
                    $this->line((string) $resultado['aviso_concurrencia']);
                }
                return self::SUCCESS;
            }

            if ($formatoJson) {
                $this->line((string) json_encode([
                    'exito' => true,
                    'en_curso' => false,
                    'correos_enviados' => $resultado['correos_enviados'],
                    'correos_fallidos' => $resultado['correos_fallidos'],
                    'errores_actualizacion_banderas' => $resultado['errores_actualizacion_banderas'],
                    'articulos_nuevos_pendientes' => $resultado['articulos_nuevos_pendientes'],
                    'articulos_nuevos_notificados' => $resultado['articulos_nuevos_notificados'],
                ], JSON_UNESCAPED_UNICODE));
            } else {
                foreach ($resultado['salidas_formateadas'] as $bloque) {
                    $this->line($bloque);
                }
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $fechaHora = date('d/m/Y H:i:s');
            $this->error("[{$fechaHora}] ERROR CRITICO: {$e->getMessage()}");
            return self::FAILURE;
        }
    }
}
