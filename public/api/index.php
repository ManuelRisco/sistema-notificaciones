<?php

declare(strict_types=1);

use Manue\SistemaNotificaciones\Modules\Almacenes\Controller\CatalogoController;
use Manue\SistemaNotificaciones\Modules\Almacenes\Controller\CategoriaArticuloController;
use Manue\SistemaNotificaciones\Modules\Almacenes\Controller\ConfiguracionController;
use Manue\SistemaNotificaciones\Modules\Almacenes\Controller\GrupoController;
use Manue\SistemaNotificaciones\Modules\Almacenes\Controller\OperacionController;
use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\StockRepository;
use Manue\SistemaNotificaciones\Modules\Almacenes\Service\CatalogoService;
use Manue\SistemaNotificaciones\Modules\Almacenes\Service\CategoriaArticuloService;
use Manue\SistemaNotificaciones\Modules\Almacenes\Service\ConfiguracionService;
use Manue\SistemaNotificaciones\Modules\Almacenes\Service\GrupoService;
use Manue\SistemaNotificaciones\Modules\Almacenes\Service\OperacionAlmacenService;
use Manue\SistemaNotificaciones\Modules\Auth\Controller\AuthController;
use Manue\SistemaNotificaciones\Modules\Auth\Repository\AuthRepository;
use Manue\SistemaNotificaciones\Modules\Auth\Service\AuthService;
use Manue\SistemaNotificaciones\Shared\Http\Request;
use Manue\SistemaNotificaciones\Shared\Http\Router;
use Manue\SistemaNotificaciones\Shared\Middleware\AlmacenMiddleware;
use Manue\SistemaNotificaciones\Shared\Middleware\AuthMiddleware;
use Manue\SistemaNotificaciones\Shared\Middleware\CsrfMiddleware;

// Permitir que el Router y AuthMiddleware devuelvan 401/403/404/405 en JSON sin redirección HTML
const PAGINA_PUBLICA = true;

require_once dirname(__DIR__) . '/core/seguridad.php';

$raizProyecto = dirname(__DIR__, 2);
$conexion = null;

$obtenerConexion = static function () use (&$conexion): mixed {
    if ($conexion === null || $conexion === false) {
        $conexion = getSqlServerConn();
    }
    return $conexion;
};

$obtenerStockRepo = static fn(): StockRepository => new StockRepository($obtenerConexion());
$obtenerAuthRepo = static fn(): AuthRepository => new AuthRepository($obtenerConexion(), getDatabaseName());

// Middlewares reutilizables
$mwAuth = new AuthMiddleware();
$mwCsrf = new CsrfMiddleware();
$mwAlm = new AlmacenMiddleware(false);
$mwAlmCatGrupo = new AlmacenMiddleware(true, 'La gestión de grupos solo está habilitada para el almacén de Materia Prima.');
$mwAlmCatArt = new AlmacenMiddleware(true, 'La gestión de artículos por categoría solo está habilitada para el almacén de Materia Prima.');

$soloAuth = [$mwAuth];
$lecturaAlm = [$mwAuth, $mwAlm];
$escrituraAlm = [$mwAuth, $mwCsrf, $mwAlm];
$lecturaGrupo = [$mwAuth, $mwAlmCatGrupo];
$escrituraGrupo = [$mwAuth, $mwCsrf, $mwAlmCatGrupo];
$lecturaPendientes = [$mwAuth, $mwAlmCatArt];
$escrituraPendientes = [$mwAuth, $mwCsrf, $mwAlmCatArt];

$router = new Router();

// =========================================================================
// MÓDULO AUTH
// =========================================================================
$router->get('/auth/me', static fn(Request $req) => (new AuthController(new AuthService($obtenerAuthRepo())))->me($req), $soloAuth);
$router->get('/auth/modulos', static fn(Request $req) => (new AuthController(new AuthService($obtenerAuthRepo())))->modulos($req), $soloAuth);

// =========================================================================
// MÓDULO ALMACENES — CONFIGURACIONES (GET, POST, PUT, PATCH)
// =========================================================================
$router->get('/almacenes/configuraciones', static fn(Request $req) => (new ConfiguracionController(new ConfiguracionService($obtenerStockRepo())))->listar($req), $lecturaAlm);
$router->get('/almacenes/configuraciones/modal', static fn(Request $req) => (new ConfiguracionController(new ConfiguracionService($obtenerStockRepo())))->datosModal($req), $lecturaAlm);
$router->post('/almacenes/configuraciones', static fn(Request $req) => (new ConfiguracionController(new ConfiguracionService($obtenerStockRepo())))->crear($req), $escrituraAlm);
$router->put('/almacenes/configuraciones/{codigo}', static fn(Request $req) => (new ConfiguracionController(new ConfiguracionService($obtenerStockRepo())))->actualizar($req), $escrituraAlm);
$router->patch('/almacenes/configuraciones/estado', static fn(Request $req) => (new ConfiguracionController(new ConfiguracionService($obtenerStockRepo())))->cambiarEstado($req), $escrituraAlm);

// =========================================================================
// MÓDULO ALMACENES — CATÁLOGO Y DESGLOSES (GET)
// =========================================================================
$router->get('/almacenes/catalogo', static fn(Request $req) => (new CatalogoController(new CatalogoService($obtenerStockRepo())))->listar($req), $lecturaAlm);
$router->get('/almacenes/catalogo/desglose/categoria/{codigo}', static fn(Request $req) => (new CatalogoController(new CatalogoService($obtenerStockRepo())))->desgloseCategoria($req), $lecturaAlm);
$router->get('/almacenes/catalogo/desglose/grupo/{id}', static fn(Request $req) => (new CatalogoController(new CatalogoService($obtenerStockRepo())))->desgloseGrupo($req), $lecturaAlm);
$router->get('/almacenes/catalogo/item/{codigo}', static fn(Request $req) => (new CatalogoController(new CatalogoService($obtenerStockRepo())))->consultarItem($req), $lecturaAlm);

// =========================================================================
// MÓDULO ALMACENES — GRUPOS DE CATEGORÍAS (GET, POST, PUT, PATCH)
// =========================================================================
$router->get('/almacenes/grupos/modal', static fn(Request $req) => (new GrupoController(new GrupoService($obtenerStockRepo())))->datosModal($req), $lecturaGrupo);
$router->post('/almacenes/grupos', static fn(Request $req) => (new GrupoController(new GrupoService($obtenerStockRepo())))->crear($req), $escrituraGrupo);
$router->put('/almacenes/grupos/{id}', static fn(Request $req) => (new GrupoController(new GrupoService($obtenerStockRepo())))->actualizar($req), $escrituraGrupo);
$router->patch('/almacenes/grupos/asignacion', static fn(Request $req) => (new GrupoController(new GrupoService($obtenerStockRepo())))->asignarCategoria($req), $escrituraGrupo);

// =========================================================================
// MÓDULO ALMACENES — ARTÍCULOS NUEVOS / PENDIENTES (GET, PATCH, PUT)
// =========================================================================
$router->get('/almacenes/pendientes', static fn(Request $req) => (new CategoriaArticuloController(new CategoriaArticuloService($obtenerStockRepo())))->listarPendientes($req), $lecturaPendientes);
$router->patch('/almacenes/pendientes/estado', static fn(Request $req) => (new CategoriaArticuloController(new CategoriaArticuloService($obtenerStockRepo())))->cambiarEstadoUno($req), $escrituraPendientes);
$router->patch('/almacenes/pendientes/estado-lote', static fn(Request $req) => (new CategoriaArticuloController(new CategoriaArticuloService($obtenerStockRepo())))->cambiarEstadoLote($req), $escrituraPendientes);
$router->put('/almacenes/pendientes/seleccion', static fn(Request $req) => (new CategoriaArticuloController(new CategoriaArticuloService($obtenerStockRepo())))->guardarSeleccion($req), $escrituraPendientes);

// =========================================================================
// MÓDULO ALMACENES — OPERACIONES (POST)
// =========================================================================
$router->post('/almacenes/alertas/ejecutar', static fn(Request $req) => (new OperacionController(new OperacionAlmacenService($raizProyecto)))->ejecutarAlertas($req), $escrituraAlm);
$router->post('/almacenes/reportes/excel', static fn(Request $req) => (new OperacionController(new OperacionAlmacenService($raizProyecto)))->exportarExcel($req), $escrituraAlm);

try {
    $router->handle(Request::fromGlobals('/api'));
} finally {
    if ($conexion !== null && $conexion !== false) {
        sqlsrv_close($conexion);
    }
}
