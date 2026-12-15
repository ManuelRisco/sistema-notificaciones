<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Shared\Http;

/**
 * Representación normalizada de una petición HTTP (GET, POST, PUT, PATCH, DELETE)
 * con soporte para query params, JSON, FormData, x-www-form-urlencoded y parámetros de ruta.
 */
class Request
{
    private string $method;
    private string $path;

    /** @var array<string, mixed> */
    private array $query;

    /** @var array<string, mixed> */
    private array $body;

    /** @var array<string, string> */
    private array $headers;

    /** @var array<string, string> */
    private array $routeParams = [];

    /** @var array<string, mixed> */
    private array $attributes = [];

    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     */
    public function __construct(
        string $method,
        string $path,
        array $query = [],
        array $body = [],
        array $headers = []
    ) {
        $this->method = strtoupper(trim($method));
        $this->path = '/' . trim($path, '/');
        if ($this->path === '') {
            $this->path = '/';
        }
        $this->query = $query;
        $this->body = $body;

        $normHeaders = [];
        foreach ($headers as $k => $v) {
            $normHeaders[strtolower((string) $k)] = trim((string) $v);
        }
        $this->headers = $normHeaders;
    }

    /**
     * Construye el objeto Request a partir de las superglobales de PHP.
     */
    public static function fromGlobals(string $basePrefix = '/api'): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $val) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $val;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = strtolower(str_replace('_', '-', $key));
                $headers[$name] = (string) $val;
            }
        }

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $contentType = strtolower($headers['content-type'] ?? '');
        $body = [];

        if (str_contains($contentType, 'application/json')) {
            $raw = (string) file_get_contents('php://input');
            if (trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $body = $decoded;
                }
            }
        } elseif ($method === 'POST') {
            $body = $_POST;
        } elseif (in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
            $raw = (string) file_get_contents('php://input');
            if (trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $body = $decoded;
                } else {
                    parse_str($raw, $parsed);
                    if (is_array($parsed)) {
                        $body = $parsed;
                    }
                }
            }
        }

        // Soporte opcional para sobrescribir método (ej. formularios HTML con _method o header X-HTTP-Method-Override)
        if ($method === 'POST') {
            $override = strtoupper(trim((string) ($headers['x-http-method-override'] ?? $body['_method'] ?? '')));
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }

        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $rawPath = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $rawPath = rawurldecode($rawPath);

        $prefixNorm = '/' . trim($basePrefix, '/');
        $posApi = stripos($rawPath, $prefixNorm . '/');
        if ($posApi !== false) {
            $relativePath = substr($rawPath, $posApi + strlen($prefixNorm));
        } elseif (str_ends_with(strtolower($rawPath), strtolower($prefixNorm))) {
            $relativePath = '/';
        } else {
            $relativePath = $rawPath;
        }

        // Quitar /index.php si acceden explícitamente por public/api/index.php/...
        if (str_starts_with(strtolower($relativePath), '/index.php')) {
            $relativePath = substr($relativePath, 10) ?: '/';
        }

        return new self($method, $relativePath, $_GET, $body, $headers);
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function allQuery(): array
    {
        return $this->query;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->body)) {
            return $this->body[$key];
        }
        return $this->query[$key] ?? $default;
    }

    public function body(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function allBody(): array
    {
        return $this->body;
    }

    public function header(string $name, string $default = ''): string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** @param array<string, string> $params */
    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function param(string $name, string $default = ''): string
    {
        return $this->routeParams[$name] ?? $default;
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function getAttribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }
}
