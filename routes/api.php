<?php

declare(strict_types=1);

use App\Modules\Almacenes\Controllers\CatalogoController;
use App\Modules\Almacenes\Controllers\CategoriaArticuloController;
use App\Modules\Almacenes\Controllers\ConfiguracionController;
use App\Modules\Almacenes\Controllers\GrupoController;
use App\Modules\Almacenes\Controllers\OperacionController;
use App\Modules\Auth\Controllers\ApiAuthController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', ValidateCsrfToken::class])->group(function () {
    // =========================================================================
    // MÓDULO AUTH
    // =========================================================================
    Route::prefix('auth')->group(function () {
        Route::get('/me', [ApiAuthController::class, 'me']);
        Route::get('/modulos', [ApiAuthController::class, 'modulos']);
    });

    // =========================================================================
    // MÓDULO ALMACENES (requiere permiso vigente en el almacén activo)
    // =========================================================================
    Route::prefix('almacenes')->middleware('almacen')->group(function () {
        // Configuraciones de stock mínimo
        Route::get('/configuraciones', [ConfiguracionController::class, 'listar']);
        Route::get('/configuraciones/modal', [ConfiguracionController::class, 'datosModal']);
        Route::post('/configuraciones', [ConfiguracionController::class, 'crear']);
        Route::put('/configuraciones/{codigo}', [ConfiguracionController::class, 'actualizar']);
        Route::patch('/configuraciones/estado', [ConfiguracionController::class, 'cambiarEstado']);

        // Catálogo maestro y desgloses
        Route::get('/catalogo', [CatalogoController::class, 'listar']);
        Route::get('/catalogo/desglose/categoria/{codigo}', [CatalogoController::class, 'desgloseCategoria']);
        Route::get('/catalogo/desglose/grupo/{id}', [CatalogoController::class, 'desgloseGrupo']);
        Route::get('/catalogo/item/{codigo}', [CatalogoController::class, 'consultarItem']);

        // Operaciones (revisión manual de alertas y exportación Excel)
        Route::post('/alertas/ejecutar', [OperacionController::class, 'ejecutarAlertas']);
        Route::post('/reportes/excel', [OperacionController::class, 'exportarExcel']);

        // Grupos de categorías (solo almacenes en modo categoría — Materia Prima)
        Route::prefix('grupos')->middleware('almacen:grupos')->group(function () {
            Route::get('/modal', [GrupoController::class, 'datosModal']);
            Route::post('/', [GrupoController::class, 'crear']);
            Route::put('/{id}', [GrupoController::class, 'actualizar']);
            Route::patch('/asignacion', [GrupoController::class, 'asignarCategoria']);
        });

        // Artículos nuevos / pendientes de revisión (solo modo categoría)
        Route::prefix('pendientes')->middleware('almacen:pendientes')->group(function () {
            Route::get('/', [CategoriaArticuloController::class, 'listarPendientes']);
            Route::patch('/estado', [CategoriaArticuloController::class, 'cambiarEstadoUno']);
            Route::patch('/estado-lote', [CategoriaArticuloController::class, 'cambiarEstadoLote']);
            Route::put('/seleccion', [CategoriaArticuloController::class, 'guardarSeleccion']);
        });
    });
});
