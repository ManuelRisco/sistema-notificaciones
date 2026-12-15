<?php

declare(strict_types=1);

namespace App\Modules\Contabilidad\CuentasPorPagar\Controllers;

use App\Modules\Auth\Models\ErpUser;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Controlador Web inicial del módulo de Contabilidad — Cuentas por Pagar.
 */
class CuentasPorPagarController
{
    /** GET /contabilidad */
    public function index(Request $request): View
    {
        /** @var ErpUser $user */
        $user = $request->user();

        return view('contabilidad.index', [
            'usuario' => $user->toArray(),
        ]);
    }
}
