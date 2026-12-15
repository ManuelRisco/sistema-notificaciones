<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Shared\Http;

use RuntimeException;

/**
 * Excepción HTTP tipada para respuestas de error consistentes en la API REST.
 */
class HttpException extends RuntimeException
{
    /** @param array<string, mixed> $extra */
    public function __construct(
        string $message,
        private int $statusCode = 400,
        private array $extra = []
    ) {
        parent::__construct($message, $statusCode);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /** @return array<string, mixed> */
    public function getExtra(): array
    {
        return $this->extra;
    }
}
