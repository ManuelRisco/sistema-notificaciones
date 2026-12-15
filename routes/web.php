<?php

declare(strict_types=1);

use App\Modules\Almacenes\Controllers\TableroController;
use App\Modules\Auth\Controllers\WebAuthController;
use App\Modules\Contabilidad\CuentasPorPagar\Controllers\CuentasPorPagarController;
use Illuminate\Support\Facades\Route;

// Rutas públicas de autenticación
Route::get('/login', [WebAuthController::class, 'showLogin'])->name('login');
Route::post('/login', [WebAuthController::class, 'login'])->name('login.post');
Route::get('/logout', [WebAuthController::class, 'logout'])->name('logout');

// Rutas protegidas por sesión ERP
Route::middleware('auth')->group(function () {
    Route::get('/modulos', [WebAuthController::class, 'modulos'])->name('modulos');
    Route::get('/almacenes', [WebAuthController::class, 'almacenes'])->name('almacenes.index');
    Route::post('/almacenes', [WebAuthController::class, 'seleccionarAlmacen'])->name('almacenes.seleccionar');

    // Módulo de Contabilidad — Cuentas por Pagar
    Route::get('/contabilidad', [CuentasPorPagarController::class, 'index'])->name('contabilidad.index');

    // Tablero principal (requiere almacén autorizado y activo)
    Route::get('/', [TableroController::class, 'index'])
        ->middleware('almacen')
        ->name('tablero.index');
});
