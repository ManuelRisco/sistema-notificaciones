<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Auth\Models\ErpUser;
use App\Modules\Auth\Repositories\AuthRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Valida que el usuario autenticado tenga permisos vigentes sobre el almacén activo
 * o el almacén indicado en la petición, y opcionalmente restringe a modo categoría.
 */
class EnsureAlmacenAuthorized
{
    public function __construct(private AuthRepository $authRepository)
    {
    }

    public function handle(Request $request, Closure $next, ?string $restriccion = null): Response
    {
        $user = $request->user();
        if (!$user instanceof ErpUser) {
            if ($this->esRespuestaJson($request)) {
                return response()->json([
                    'exito' => false,
                    'error' => 'Su sesión ha expirado. Inicie sesión nuevamente.',
                    'redirigir' => 'login',
                ], 401);
            }
            return redirect()->route('login');
        }

        $empCodigo = $user->emp_codigo !== '' ? $user->emp_codigo : getEmpresaDefecto();
        $almacenesAutorizados = $this->authRepository->obtenerAlmacenesAutorizadosUsuario(
            $user->usr_codigo,
            $empCodigo
        );

        if (empty($almacenesAutorizados)) {
            $mensaje = 'No tiene autorización para ingresar al módulo de almacenes. Solo el personal encargado puede acceder.';
            return $this->denegar($request, $mensaje, 'modulos');
        }

        // Resolver almacén solicitado (prioridad: body/query explícito -> sesión activa)
        $almSolicitado = $this->extraerAlmacenSolicitado($request);
        $almSesion = trim((string) $request->session()->get('almacen_activo', ''));
        $almObjetivo = $almSolicitado !== '' ? $almSolicitado : $almSesion;

        if ($almObjetivo === '') {
            if ($this->esRespuestaJson($request)) {
                return response()->json([
                    'exito' => false,
                    'error' => 'No ha seleccionado un almacén activo.',
                    'redirigir' => 'almacenes',
                ], 403);
            }
            return redirect()->route('almacenes.index');
        }

        if (!esAlmacenSoportado($almObjetivo)) {
            return $this->denegar($request, "El almacén '{$almObjetivo}' no está soportado en el sistema.", 'almacenes');
        }

        if (!in_array($almObjetivo, $almacenesAutorizados, true)) {
            return $this->denegar(
                $request,
                "No tiene autorización para acceder al almacén {$almObjetivo}. Solo el personal encargado puede ingresar.",
                'almacenes'
            );
        }

        if ($restriccion !== null && $restriccion !== '' && !esMonitoreoPorCategoria($almObjetivo)) {
            $mensajeCat = match ($restriccion) {
                'grupos' => 'La gestión de grupos solo está habilitada para el almacén de Materia Prima.',
                'pendientes' => 'La gestión de artículos por categoría solo está habilitada para el almacén de Materia Prima.',
                default => 'Esta operación solo está habilitada para almacenes configurados por categoría.',
            };
            return $this->denegar($request, $mensajeCat, 'almacenes');
        }

        // Persistir almacén activo en sesión y exponer atributos para controladores
        $request->session()->put('almacen_activo', $almObjetivo);
        $request->attributes->set('almacen', $almObjetivo);
        $request->attributes->set('empresa', $empCodigo);
        $request->attributes->set('almacenes_autorizados', $almacenesAutorizados);

        return $next($request);
    }

    private function extraerAlmacenSolicitado(Request $request): string
    {
        foreach (['almacen', 'alm_codigo', 'alm_original', 'alm'] as $clave) {
            $valor = $request->input($clave);
            if (is_string($valor) && trim($valor) !== '') {
                return trim($valor);
            }
        }
        return '';
    }

    private function esRespuestaJson(Request $request): bool
    {
        return $request->is('api/*')
            || $request->expectsJson()
            || $request->ajax()
            || $request->query('ajax') === '1';
    }

    private function denegar(Request $request, string $mensaje, string $redirigir): Response
    {
        if ($this->esRespuestaJson($request)) {
            return response()->json([
                'exito' => false,
                'error' => $mensaje,
                'redirigir' => $redirigir,
            ], 403);
        }

        return response()->view('errors.403', [
            'mensajeError' => $mensaje,
        ], 403);
    }
}
