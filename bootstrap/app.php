<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureAlmacenAuthorized;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'almacen' => EnsureAlmacenAuthorized::class,
        ]);

        // Preservar la cookie dark_mode escrita desde JavaScript sin encriptar
        $middleware->encryptCookies(except: [
            'dark_mode',
        ]);

        // Las rutas /api/* devuelven 401 JSON (sin redirección HTML a /login)
        $middleware->redirectGuestsTo(static function (Request $request): ?string {
            if ($request->is('api/*') || $request->expectsJson() || $request->ajax()) {
                return null;
            }
            return route('login');
        });

        // Habilitar sesión Laravel sobre /api/* (CSRF se valida después de auth en routes/api.php)
        $middleware->api(prepend: [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $esApiOJson = static fn (Request $request): bool => $request->is('api/*')
            || $request->expectsJson()
            || $request->ajax()
            || $request->query('ajax') === '1';

        $exceptions->shouldRenderJsonWhen(static fn (Request $request, Throwable $e): bool => $esApiOJson($request));

        $exceptions->render(static function (AuthenticationException $e, Request $request) use ($esApiOJson) {
            if ($esApiOJson($request)) {
                return response()->json([
                    'exito' => false,
                    'error' => 'Su sesión ha expirado. Inicie sesión nuevamente.',
                    'redirigir' => 'login',
                ], 401);
            }
            return redirect()->route('login');
        });

        $exceptions->render(static function (TokenMismatchException $e, Request $request) use ($esApiOJson) {
            if ($esApiOJson($request)) {
                return response()->json([
                    'exito' => false,
                    'error' => 'Token de seguridad inválido o expirado. Recargue la página e intente nuevamente.',
                ], 403);
            }
            return null;
        });

        $exceptions->render(static function (MethodNotAllowedHttpException $e, Request $request) use ($esApiOJson) {
            if ($esApiOJson($request)) {
                return response()->json([
                    'exito' => false,
                    'error' => 'Método HTTP no permitido para esta ruta.',
                ], 405);
            }
            return null;
        });

        $exceptions->render(static function (NotFoundHttpException $e, Request $request) use ($esApiOJson) {
            if ($esApiOJson($request)) {
                return response()->json([
                    'exito' => false,
                    'error' => 'Recurso API no encontrado.',
                ], 404);
            }
            return null;
        });

        $exceptions->render(static function (HttpExceptionInterface $e, Request $request) use ($esApiOJson) {
            if ($esApiOJson($request)) {
                $status = $e->getStatusCode();
                return response()->json([
                    'exito' => false,
                    'error' => $e->getMessage() !== '' ? $e->getMessage() : "Error HTTP {$status}.",
                ], $status);
            }
            return null;
        });

        $exceptions->render(static function (RuntimeException $e, Request $request) use ($esApiOJson) {
            if ($esApiOJson($request)) {
                return response()->json([
                    'exito' => false,
                    'error' => $e->getMessage(),
                ], 400);
            }
            return null;
        });

        $exceptions->render(static function (Throwable $e, Request $request) use ($esApiOJson) {
            if ($esApiOJson($request)) {
                return response()->json([
                    'exito' => false,
                    'error' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor.',
                ], 500);
            }
            return null;
        });
    })->create();
