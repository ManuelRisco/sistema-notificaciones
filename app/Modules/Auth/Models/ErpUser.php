<?php

declare(strict_types=1);

namespace App\Modules\Auth\Models;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Usuario autenticado contra dbo.adm_usuario del ERPTECNOFILM.
 * No extiende Eloquent para evitar acoplarse a migraciones o tablas de Laravel en el ERP.
 */
class ErpUser implements Authenticatable
{
    /**
     * @param string[] $almacenes
     */
    public function __construct(
        public readonly string $emp_codigo,
        public readonly string $usr_codigo,
        public readonly string $usr_nombre,
        public readonly string $pus_codigo,
        public readonly int $usr_status = 1,
        private readonly string $usr_clave = '',
        public readonly array $almacenes = []
    ) {
    }

    /**
     * @param array<string, mixed> $fila
     * @param string[] $almacenes
     */
    public static function fromErpRow(array $fila, array $almacenes = []): self
    {
        return new self(
            emp_codigo: trim((string) ($fila['emp_codigo'] ?? getEmpresaDefecto())),
            usr_codigo: strtoupper(trim((string) ($fila['usr_codigo'] ?? ''))),
            usr_nombre: trim((string) ($fila['usr_nombre'] ?? '')),
            pus_codigo: trim((string) ($fila['pus_codigo'] ?? '')),
            usr_status: (int) ($fila['usr_status'] ?? 0),
            usr_clave: (string) ($fila['usr_clave'] ?? ''),
            almacenes: $almacenes
        );
    }

    /**
     * Convierte el usuario al arreglo asociativo usado por helpers y vistas.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'emp_codigo' => $this->emp_codigo,
            'usr_codigo' => $this->usr_codigo,
            'usr_nombre' => $this->usr_nombre,
            'pus_codigo' => $this->pus_codigo,
            'usr_status' => $this->usr_status,
            'almacenes' => $this->almacenes,
        ];
    }

    public function esAdministradorGlobal(): bool
    {
        return usuarioEsAdministradorGlobal($this->toArray());
    }

    public function getAuthIdentifierName(): string
    {
        return 'usr_codigo';
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->usr_codigo;
    }

    public function getAuthPasswordName(): string
    {
        return 'usr_clave';
    }

    public function getAuthPassword(): string
    {
        return $this->usr_clave;
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void
    {
        // El ERP no utiliza remember_token en adm_usuario.
    }

    public function getRememberTokenName(): string
    {
        return '';
    }
}
