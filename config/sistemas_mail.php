<?php

declare(strict_types=1);

$almacenesConfig = require __DIR__ . '/almacenes.php';
$destinos = [];
foreach (array_keys($almacenesConfig['soportados'] ?? []) as $codAlm) {
    $destinos[(string) $codAlm] = env('SISTEMAS_MAIL_DESTINO_' . $codAlm, '');
}

return [
    'host' => env('SISTEMAS_MAIL_HOST', ''),
    'port' => env('SISTEMAS_MAIL_PORT', 587),
    'username' => env('SISTEMAS_MAIL_USERNAME', ''),
    'password' => env('SISTEMAS_MAIL_PASSWORD', ''),
    'from' => env('SISTEMAS_MAIL_FROM', ''),
    'from_name' => env('SISTEMAS_MAIL_FROM_NAME', ''),
    'destinos' => $destinos,
];
