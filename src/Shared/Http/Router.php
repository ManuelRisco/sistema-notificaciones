<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Shared\Http;

use Throwable;

/**
 * Router REST ligero con soporte de verbos HTTP (GET, POST, PUT, PATCH, DELETE),
 * parámetros de ruta ({codigo}, {id}) y cadena de middlewares por ruta.
 */
class Router
{
    /**
     * @var array<int, array{
     *     method: string,
     *     pattern: string,
     *     regex: string,
     *     paramNames: string[],
     *     handler: callable,
     *     middlewares: array<int, callable>
     * }>
     */
    private array $routes = [];

    /** @param array<int, callable> $middlewares */
    public function get(string $pattern, callable $handler, array $middlewares = []): self
    {
        return $this->add('GET', $pattern, $handler, $middlewares);
    }

    /** @param array<int, callable> $middlewares */
    public function post(string $pattern, callable $handler, array $middlewares = []): self
    {
        return $this->add('POST', $pattern, $handler, $middlewares);
    }

    /** @param array<int, callable> $middlewares */
    public function put(string $pattern, callable $handler, array $middlewares = []): self
    {
        return $this->add('PUT', $pattern, $handler, $middlewares);
    }

    /** @param array<int, callable> $middlewares */
    public function patch(string $pattern, callable $handler, array $middlewares = []): self
    {
        return $this->add('PATCH', $pattern, $handler, $middlewares);
    }

    /** @param array<int, callable> $middlewares */
    public function delete(string $pattern, callable $handler, array $middlewares = []): self
    {
        return $this->add('DELETE', $pattern, $handler, $middlewares);
    }

    /** @param array<int, callable> $middlewares */
    public function add(string $method, string $pattern, callable $handler, array $middlewares = []): self
    {
        $normPattern = '/' . trim($pattern, '/');
        if ($normPattern === '') {
            $normPattern = '/';
        }

        $paramNames = [];
        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $m) use (&$paramNames): string {
                $paramNames[] = $m[1];
                return '([^/]+)';
            },
            $normPattern
        );

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normPattern,
            'regex' => '#^' . $regex . '$#',
            'paramNames' => $paramNames,
            'handler' => $handler,
            'middlewares' => $middlewares,
        ];

        return $this;
    }

    /**
     * Despacha la petición contra la ruta coincidente y ejecuta sus middlewares.
     */
    public function dispatch(Request $request): mixed
    {
        $path = $request->getPath();
        $method = $request->getMethod();
        $metodosPermitidos = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            if ($route['method'] !== $method) {
                $metodosPermitidos[] = $route['method'];
                continue;
            }

            $params = [];
            foreach ($route['paramNames'] as $idx => $name) {
                $params[$name] = rawurldecode($matches[$idx + 1] ?? '');
            }
            $request->setRouteParams($params);

            $next = static fn(Request $req): mixed => ($route['handler'])($req);
            foreach (array_reverse($route['middlewares']) as $mw) {
                $siguiente = $next;
                $next = static fn(Request $req): mixed => $mw($req, $siguiente);
            }

            return $next($request);
        }

        if (!empty($metodosPermitidos)) {
            $permitidos = implode(', ', array_unique($metodosPermitidos));
            if (!headers_sent()) {
                header('Allow: ' . $permitidos);
            }
            throw new HttpException("Método HTTP {$method} no permitido para esta ruta.", 405);
        }

        throw new HttpException('Endpoint no encontrado.', 404);
    }

    /**
     * Ejecuta dispatch() y convierte excepciones o arreglos retornados en respuestas JSON estándar.
     */
    public function handle(Request $request): void
    {
        try {
            $resultado = $this->dispatch($request);
            if (is_array($resultado)) {
                JsonResponse::send($resultado, 200);
            }
        } catch (HttpException $e) {
            JsonResponse::error($e->getMessage(), $e->getStatusCode(), $e->getExtra());
        } catch (Throwable $e) {
            JsonResponse::error($e->getMessage(), 400);
        }
    }
}
