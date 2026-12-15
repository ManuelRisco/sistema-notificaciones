<?php

declare(strict_types=1);

/**
 * Wrapper CLI retrocompatible para las tareas programadas de Windows (.bat).
 * Delega la ejecución al comando Artisan `php artisan alertas:procesar`.
 */

use Illuminate\Contracts\Console\Kernel;

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

$parametros = [];
foreach (array_slice($argv ?? [], 1) as $arg) {
    if ($arg === '--simular') {
        $parametros['--simular'] = true;
    } elseif ($arg === '--detalle') {
        $parametros['--detalle'] = true;
    } elseif ($arg === '--json') {
        $parametros['--json'] = true;
    } elseif (str_starts_with($arg, '--almacen=')) {
        $parametros['--almacen'] = substr($arg, 10);
    }
}

$status = $kernel->call('alertas:procesar', $parametros);
echo $kernel->output();
exit($status);
