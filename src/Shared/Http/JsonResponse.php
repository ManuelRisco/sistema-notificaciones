<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Shared\Http;

/**
 * Emisor centralizado de respuestas JSON y descargas binarias para la API REST.
 */
class JsonResponse
{
    /** @param array<string, mixed> $payload */
    public static function send(array $payload, int $statusCode = 200): void
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    /** @param array<string, mixed> $data */
    public static function ok(array $data = [], int $statusCode = 200): void
    {
        self::send(array_merge(['exito' => true], $data), $statusCode);
    }

    /** @param array<string, mixed> $extra */
    public static function error(string $message, int $statusCode = 400, array $extra = []): void
    {
        self::send(array_merge(['exito' => false, 'error' => $message], $extra), $statusCode);
    }

    public static function download(string $content, string $filename, string $contentType): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: ' . $contentType);
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($content));
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }
        echo $content;
    }
}
