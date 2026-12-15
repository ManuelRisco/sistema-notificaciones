<?php

declare(strict_types=1);

namespace App\Modules\Auth\Providers;

use App\Modules\Auth\Models\ErpUser;
use App\Modules\Auth\Repositories\AuthRepository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;

/**
 * Proveedor de autenticación personalizado para Laravel contra dbo.adm_usuario (CP1252).
 */
class ErpUserProvider implements UserProvider
{
    public function __construct(private AuthRepository $repository)
    {
    }

    public function retrieveById($identifier): ?Authenticatable
    {
        $codigo = strtoupper(trim((string) $identifier));
        if ($codigo === '') {
            return null;
        }

        $fila = $this->repository->buscarUsuarioPorCodigo($codigo, false);
        if ($fila === null || (int) ($fila['usr_status'] ?? 0) !== 1) {
            return null;
        }

        $empCodigo = trim((string) ($fila['emp_codigo'] ?? getEmpresaDefecto()));
        $almacenes = $this->repository->obtenerAlmacenesAutorizadosUsuario($codigo, $empCodigo);

        return ErpUser::fromErpRow($fila, $almacenes);
    }

    public function retrieveByToken($identifier, $token): ?Authenticatable
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, $token): void
    {
        // No aplica para adm_usuario.
    }

    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        $codigo = strtoupper(trim((string) ($credentials['usr_codigo'] ?? $credentials['usuario'] ?? '')));
        if ($codigo === '') {
            return null;
        }

        $fila = $this->repository->buscarUsuarioPorCodigo($codigo, true);
        if ($fila === null || (int) ($fila['usr_status'] ?? 0) !== 1) {
            return null;
        }

        $empCodigo = trim((string) ($fila['emp_codigo'] ?? getEmpresaDefecto()));
        $almacenes = $this->repository->obtenerAlmacenesAutorizadosUsuario($codigo, $empCodigo);

        return ErpUser::fromErpRow($fila, $almacenes);
    }

    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        $plain = (string) ($credentials['password'] ?? $credentials['clave'] ?? '');
        if ($plain === '') {
            return false;
        }

        return AuthRepository::verifyPassword($plain, $user->getAuthPassword());
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void
    {
        // Las contraseñas pertenecen al ERP y nunca deben re-hashearse desde este sistema.
    }
}
