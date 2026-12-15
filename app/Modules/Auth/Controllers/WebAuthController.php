<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers;

use App\Modules\Auth\Models\ErpUser;
use App\Modules\Auth\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

/**
 * Controlador Web de autenticación, listado de módulos y selección de almacén.
 */
class WebAuthController
{
    public function __construct(private AuthService $authService)
    {
    }

    /** GET /login */
    public function showLogin(Request $request): View|RedirectResponse
    {
        if ($request->query->has('logout')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if (Auth::check()) {
            return redirect()->route('modulos');
        }

        return view('auth.login', [
            'error' => session('login_error'),
            'usuarioInput' => old('usuario', ''),
        ]);
    }

    /** POST /login */
    public function login(Request $request): JsonResponse|RedirectResponse
    {
        $esAjax = $request->ajax() || $request->expectsJson();
        $usuarioInput = trim((string) $request->input('usuario', ''));
        $claveInput = (string) $request->input('clave', '');

        try {
            if ($usuarioInput === '' || $claveInput === '') {
                throw new RuntimeException('Debe ingresar su usuario y contraseña.');
            }

            $autenticado = Auth::attempt([
                'usr_codigo' => $usuarioInput,
                'password' => $claveInput,
            ]);

            if (!$autenticado) {
                throw new RuntimeException('Usuario o contraseña incorrectos.');
            }

            $request->session()->regenerate();
            $request->session()->forget('almacen_activo');

            if ($esAjax) {
                return response()->json([
                    'exito' => true,
                    'redirigir' => 'modulos',
                ]);
            }

            return redirect()->route('modulos');
        } catch (\Throwable $e) {
            if ($esAjax) {
                return response()->json([
                    'exito' => false,
                    'error' => $e->getMessage(),
                ], 400);
            }

            return redirect()
                ->route('login')
                ->withInput(['usuario' => $usuarioInput])
                ->with('login_error', $e->getMessage());
        }
    }

    /** GET /logout */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /** GET /modulos */
    public function modulos(Request $request): View
    {
        /** @var ErpUser $user */
        $user = $request->user();
        $empCodigo = $user->emp_codigo !== '' ? $user->emp_codigo : getEmpresaDefecto();
        $modulosDisponibles = $this->authService->obtenerModulosDisponibles($user->usr_codigo, $empCodigo);

        return view('auth.modulos', [
            'usuario' => $user->toArray(),
            'modulosDisponibles' => $modulosDisponibles,
        ]);
    }

    /** GET /almacenes */
    public function almacenes(Request $request): View|RedirectResponse|Response|JsonResponse
    {
        /** @var ErpUser $user */
        $user = $request->user();
        $empCodigo = $user->emp_codigo !== '' ? $user->emp_codigo : getEmpresaDefecto();
        $almacenesAutorizados = $this->authService->obtenerAlmacenesAutorizados($user->usr_codigo, $empCodigo);

        if (empty($almacenesAutorizados)) {
            $mensajeSinPermiso = 'No tiene autorización para ingresar al módulo de almacenes. Solo el personal encargado puede acceder.';
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json([
                    'exito' => false,
                    'error' => $mensajeSinPermiso,
                    'redirigir' => 'modulos',
                ], 403);
            }
            return response()->view('errors.403', ['mensajeError' => $mensajeSinPermiso], 403);
        }

        $error = session('almacen_error');

        // Selección directa opcional por GET ?alm=XXX
        if ($request->query->has('alm')) {
            $almParam = trim((string) $request->query('alm', ''));
            if ($almParam !== '' && esAlmacenSoportado($almParam) && in_array($almParam, $almacenesAutorizados, true)) {
                $request->session()->put('almacen_activo', $almParam);
                return redirect()->route('tablero.index');
            }
            $error = "No tiene autorización para ingresar al almacén '{$almParam}'.";
        }

        return view('auth.almacenes', [
            'usuario' => $user->toArray(),
            'almacenesAutorizados' => $almacenesAutorizados,
            'todosSoportados' => getAlmacenesSoportados(),
            'error' => $error,
        ]);
    }

    /** POST /almacenes */
    public function seleccionarAlmacen(Request $request): RedirectResponse|Response
    {
        /** @var ErpUser $user */
        $user = $request->user();
        $empCodigo = $user->emp_codigo !== '' ? $user->emp_codigo : getEmpresaDefecto();
        $almacenesAutorizados = $this->authService->obtenerAlmacenesAutorizados($user->usr_codigo, $empCodigo);

        if (empty($almacenesAutorizados)) {
            return response()->view('errors.403', [
                'mensajeError' => 'No tiene autorización para ingresar al módulo de almacenes. Solo el personal encargado puede acceder.',
            ], 403);
        }

        $almSeleccionado = trim((string) $request->input('alm_codigo', ''));
        if ($almSeleccionado === '') {
            return redirect()->route('almacenes.index')->with('almacen_error', 'Debe seleccionar un almacén.');
        }

        if (!esAlmacenSoportado($almSeleccionado) || !in_array($almSeleccionado, $almacenesAutorizados, true)) {
            return redirect()
                ->route('almacenes.index')
                ->with('almacen_error', "No tiene autorización para ingresar al almacén '{$almSeleccionado}'.");
        }

        $request->session()->put('almacen_activo', $almSeleccionado);

        return redirect()->route('tablero.index');
    }
}
