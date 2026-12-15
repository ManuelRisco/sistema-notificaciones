<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Controllers;

use App\Modules\Almacenes\Repositories\StockRepository;
use App\Modules\Auth\Models\ErpUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Controlador Web del tablero principal de monitoreo de stock (`GET /`).
 * Atiende tanto la carga inicial Blade como las recargas parciales `?ajax=1`.
 */
class TableroController
{
    public function __construct(private StockRepository $repositorio)
    {
    }

    /** GET / */
    public function index(Request $request): View|JsonResponse
    {
        /** @var ErpUser $user */
        $user = $request->user();
        $almActivo = (string) $request->attributes->get('almacen');
        $empCodigo = (string) $request->attributes->get('empresa', getEmpresaDefecto());
        $esPorCategoria = esMonitoreoPorCategoria($almActivo);
        $queryParams = $request->query();

        $consultaListado = leerFiltrosYOrdenListado($queryParams, $esPorCategoria, true);
        $filtrosListado = $consultaListado['filtros'];
        $orden = $consultaListado['orden'];

        $pagina = max(1, (int) ($queryParams['pagina'] ?? 1));
        $porPaginaRaw = (int) ($queryParams['por_pagina'] ?? 10);
        $porPagina = in_array($porPaginaRaw, [10, 15, 25, 50], true) ? $porPaginaRaw : 10;
        $esAjax = ((string) ($queryParams['ajax'] ?? '') === '1');

        $registros = [];
        $totalRegistrosFiltrados = 0;
        $paginaActual = 1;
        $totalPaginas = 1;
        $error = null;
        $opcionesCategoria = [];
        $opcionesFamilia = [];
        $opcionesTfa = [];
        $listaGrupos = [];
        $pendientesInfo = [
            'total' => 0,
            'por_categoria' => [],
            'por_grupo' => [],
            'detalle' => [],
        ];
        $totales = [
            'total' => 0,
            'disponibles' => 0,
            'no_disponibles' => 0,
            'con_stock' => 0,
            'sin_stock' => 0,
            'correo_enviado' => 0,
            'correo_no_enviado' => 0,
            'no_encontrados' => 0,
        ];

        try {
            if ($esPorCategoria && !$esAjax && $this->repositorio->tieneTablaCategoriaArticulo()) {
                $this->repositorio->detectarArticulosNuevosCategoria($almActivo, true);
            }

            $totales = $this->repositorio->obtenerTotalesConfiguracion($almActivo);
            $resultadoPaginado = $this->repositorio->listarConfiguracionPaginada(
                $almActivo,
                $filtrosListado,
                $orden,
                $pagina,
                $porPagina
            );

            $registros = $resultadoPaginado['items'];
            $totalRegistrosFiltrados = $resultadoPaginado['total'];
            $paginaActual = $resultadoPaginado['pagina'];
            $porPagina = $resultadoPaginado['por_pagina'];
            $totalPaginas = $resultadoPaginado['total_paginas'];

            if ($esPorCategoria) {
                $listaGrupos = $this->repositorio->listarGrupos($empCodigo, $almActivo);
                $pendientesInfo = $this->repositorio->contarPendientesPorEntidad($almActivo);
            }

            if (!$esAjax && !$esPorCategoria) {
                $opcionesDetalle = $this->repositorio->obtenerOpcionesClasificacion($almActivo);
                $opcionesCategoria = $opcionesDetalle['categorias'];
                $opcionesFamilia = $opcionesDetalle['familias'];
                $opcionesTfa = $opcionesDetalle['tipos_familia'];
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        $urlConFiltros = static function (array $cambios = []) use ($queryParams): string {
            $parametros = $queryParams;
            unset($parametros['ok'], $parametros['error'], $parametros['ajax']);

            foreach ($cambios as $clave => $valor) {
                if ($valor === null || $valor === '') {
                    unset($parametros[$clave]);
                } else {
                    $parametros[$clave] = (string) $valor;
                }
            }

            $query = http_build_query($parametros);
            return urlPublic('') . ($query !== '' ? '?' . $query : '');
        };

        $hayFiltrosActivos = (
            $filtrosListado['disponible'] !== '' ||
            $filtrosListado['stock'] !== '' ||
            $filtrosListado['correo'] !== '' ||
            $filtrosListado['catalogo'] !== '' ||
            $filtrosListado['grupo'] !== '' ||
            $filtrosListado['pendientes'] !== '' ||
            $filtrosListado['categoria'] !== '' ||
            $filtrosListado['familia'] !== '' ||
            $filtrosListado['tfa'] !== '' ||
            $orden !== '' ||
            $filtrosListado['busqueda'] !== ''
        );

        $urlPagina = static fn(int $p): string => $urlConFiltros(['pagina' => $p > 1 ? (string) $p : '']);

        if ($esAjax) {
            if ($error !== null) {
                return response()->json([
                    'exito' => false,
                    'error' => $error,
                ], 500);
            }

            ob_start();
            renderFilasTablaConfiguracion($registros, $hayFiltrosActivos, $esPorCategoria, $listaGrupos, $pendientesInfo);
            $tbodyHtml = (string) ob_get_clean();

            ob_start();
            renderTarjetasMovilConfiguracion($registros, $hayFiltrosActivos, $esPorCategoria, $listaGrupos, $pendientesInfo);
            $tarjetasHtml = (string) ob_get_clean();

            ob_start();
            renderPaginacionIndex($paginaActual, $totalPaginas, $totalRegistrosFiltrados, $porPagina, $urlPagina);
            $paginacionHtml = (string) ob_get_clean();

            ob_start();
            renderResumenFiltrosIndex($hayFiltrosActivos, $filtrosListado['busqueda'], $totalRegistrosFiltrados);
            $resumenHtml = trim((string) ob_get_clean());

            return response()->json([
                'exito' => true,
                'tbody_html' => $tbodyHtml,
                'tarjetas_html' => $tarjetasHtml,
                'paginacion_html' => $paginacionHtml,
                'resumen_html' => $resumenHtml,
                'hay_filtros_activos' => $hayFiltrosActivos,
                'total_registros' => $totalRegistrosFiltrados,
                'pagina' => $paginaActual,
                'por_pagina' => $porPagina,
                'total_paginas' => $totalPaginas,
                'pendientes_info' => $pendientesInfo,
                'filtro_pendientes' => ($filtrosListado['pendientes'] === '1'),
                'totales' => $totales,
            ]);
        }

        // Mensajes flash / query opcionales
        $mensajeExito = null;
        $mensajeAdvertencia = null;
        $ok = (string) ($queryParams['ok'] ?? '');
        $artParam = trim((string) ($queryParams['art'] ?? ''));
        $nomParam = trim((string) ($queryParams['nom'] ?? ''));

        $detalleArticuloParam = '';
        $etiquetaParaObjeto = $esPorCategoria ? 'para la categoría' : 'para el artículo';
        if ($artParam !== '') {
            $detalleArticuloParam = ' ' . $etiquetaParaObjeto . ' <strong>' . h($artParam) . '</strong>';
            if ($nomParam !== '') {
                $detalleArticuloParam .= '<br><span class="articulo-nombre-secundario">' . h($nomParam) . '</span>';
            }
        }

        if ($ok === 'ejecutado') {
            $detalleEjecucion = (string) $request->session()->pull('flash_ejecucion', '');
            $tipoEjecucion = (string) $request->session()->pull('flash_ejecucion_tipo', 'success');
            if ($tipoEjecucion === 'warning') {
                $mensajeAdvertencia = $detalleEjecucion !== ''
                    ? $detalleEjecucion
                    : 'El stock se revisó, pero ocurrió un problema al enviar el correo de notificación.';
            } else {
                $mensajeExito = $detalleEjecucion !== '' ? $detalleEjecucion : 'Stock revisado correctamente.';
            }
        } elseif ($ok === 'creado') {
            $mensajeExito = 'Configuración de stock' . $detalleArticuloParam . ' registrada exitosamente.';
        } elseif ($ok === 'editado') {
            $mensajeExito = 'Configuración de stock' . $detalleArticuloParam . ' actualizada exitosamente.';
        } elseif ($ok === 'eliminado') {
            $mensajeExito = 'Configuración de stock' . $detalleArticuloParam . ' desactivada exitosamente.';
        } elseif ($ok === 'reactivado') {
            $mensajeExito = 'Configuración de stock' . $detalleArticuloParam . ' reactivada exitosamente.';
        }

        $flashError = $request->session()->pull('flash_error');
        if (is_string($flashError) && $flashError !== '') {
            $error = $flashError;
        }

        return view('almacenes.index', [
            'usuario' => $user->toArray(),
            'almActivo' => $almActivo,
            'nombreAlmacen' => getNombreAlmacen($almActivo),
            'esPorCategoria' => $esPorCategoria,
            'registros' => $registros,
            'totalRegistrosFiltrados' => $totalRegistrosFiltrados,
            'paginaActual' => $paginaActual,
            'porPagina' => $porPagina,
            'totalPaginas' => $totalPaginas,
            'error' => $error,
            'mensajeExito' => $mensajeExito,
            'mensajeAdvertencia' => $mensajeAdvertencia,
            'totales' => $totales,
            'pendientesInfo' => $pendientesInfo,
            'listaGrupos' => $listaGrupos,
            'opcionesCategoria' => $opcionesCategoria,
            'opcionesFamilia' => $opcionesFamilia,
            'opcionesTfa' => $opcionesTfa,
            'filtroDisponible' => $filtrosListado['disponible'],
            'filtroStock' => $filtrosListado['stock'],
            'filtroCorreo' => $filtrosListado['correo'],
            'filtroCatalogo' => $filtrosListado['catalogo'],
            'filtroGrupo' => $filtrosListado['grupo'],
            'filtroPendientes' => $filtrosListado['pendientes'],
            'filtroCategoria' => $filtrosListado['categoria'],
            'filtroFamilia' => $filtrosListado['familia'],
            'filtroTfa' => $filtrosListado['tfa'],
            'orden' => $orden,
            'busqueda' => $filtrosListado['busqueda'],
            'hayFiltrosActivos' => $hayFiltrosActivos,
            'urlConFiltros' => $urlConFiltros,
            'urlPagina' => $urlPagina,
        ]);
    }
}
