<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Repositories\AuthRepository;

/**
 * Servicio de autenticación y resolución de módulos habilitados por usuario.
 */
class AuthService
{
    public function __construct(private AuthRepository $repository)
    {
    }

    /**
     * Devuelve los códigos de almacén soportados que el usuario tiene autorizados.
     *
     * @return string[]
     */
    public function obtenerAlmacenesAutorizados(string $usrCodigo, string $empCodigo): array
    {
        return $this->repository->obtenerAlmacenesAutorizadosUsuario($usrCodigo, $empCodigo);
    }

    /**
     * Construye el listado de módulos habilitados para el usuario autenticado.
     *
     * @return array<int, array{codigo: string, titulo: string, subtitulo: string, descripcion: string, ruta: string, url: string, texto_boton: string, almacenes?: array}>
     */
    public function obtenerModulosDisponibles(string $usrCodigo, string $empCodigo): array
    {
        $almacenesAutorizados = $this->obtenerAlmacenesAutorizados($usrCodigo, $empCodigo);
        $soportados = function_exists('getAlmacenesSoportados') ? getAlmacenesSoportados() : [];
        $modulos = [];

        if (!empty($almacenesAutorizados)) {
            $almacenesDetalle = [];
            $nombres = [];
            foreach ($almacenesAutorizados as $codAlm) {
                if (isset($soportados[$codAlm])) {
                    $nombres[] = (string) $soportados[$codAlm]['nombre'];
                    $almacenesDetalle[] = [
                        'codigo' => $codAlm,
                        'nombre' => (string) $soportados[$codAlm]['nombre'],
                        'nombre_erp' => (string) ($soportados[$codAlm]['nombre_erp'] ?? ''),
                        'modo_monitoreo' => (string) ($soportados[$codAlm]['modo_monitoreo'] ?? 'articulo'),
                    ];
                }
            }

            $modulos[] = [
                'codigo' => 'almacenes',
                'titulo' => 'Almacenes',
                'subtitulo' => !empty($nombres) ? implode(' | ', $nombres) : 'Almacenes autorizados',
                'descripcion' => 'Configuración de stock mínimo para la notificación por correo.',
                'ruta' => 'almacenes',
                'url' => urlPublic('almacenes'),
                'texto_boton' => 'Ingresar',
                'almacenes' => $almacenesDetalle,
            ];
        }

        $modulos[] = [
            'codigo' => 'contabilidad',
            'titulo' => 'Contabilidad',
            'subtitulo' => 'Cuentas por Pagar',
            'descripcion' => 'Notificación por correo de vencimientos y seguimiento de cuentas por pagar.',
            'ruta' => 'contabilidad',
            'url' => urlPublic('contabilidad'),
            'texto_boton' => 'Ingresar',
        ];

        return $modulos;
    }
}
