@extends('layouts.app', [
    'cssAdicionales' => [
        'css/index/index.css',
        'css/dark/dark-index.css',
        'css/responsive/responsive-index.css',
    ],
])

@section('title', 'Almacén ' . $nombreAlmacen . ' - Alertas de Stock')

@section('content')
@php
    ob_start();
@endphp
    <a href="{{ urlPublic('almacenes') }}" class="btn btn-secundario" title="Cambiar de almacén">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
            <polyline points="9 22 9 12 15 12 15 22"></polyline>
        </svg>
        Cambiar Almacén
    </a>
    <form action="{{ urlPublic('api/almacenes/alertas/ejecutar') }}" method="POST" class="form-ejecutar-manual" title="revisar stock manualmente">
        @csrf
        <input type="hidden" name="csrf_token" value="{{ csrf_token() }}">
        <input type="hidden" name="almacen" value="{{ $almActivo }}">
        <button type="submit" class="btn btn-ejecutar">
            Revisar Stock
        </button>
    </form>
    @if ($esPorCategoria)
        <button type="button" id="btn-crear-grupo" class="btn btn-grupo-header" title="Crear un nuevo grupo de categorías">
            + Crear grupo
        </button>
    @endif
    <button type="button" id="btn-nuevo-registro" class="btn btn-primario" title="Crear nuevo registro">
        + Nuevo registro
    </button>
@php
    $accionesEncabezadoHtml = ob_get_clean();
    $mostrarListado = ($error === null || !empty($registros) || $hayFiltrosActivos);
@endphp

<main class="contenedor">
    @include('partials.encabezado_usuario', [
        'tituloEncabezado' => 'ALMACÉN - ' . strtoupper($nombreAlmacen),
        'usuarioEncabezado' => $usuario,
        'accionesEncabezadoHtml' => $accionesEncabezadoHtml,
    ])

    @if ($mostrarListado)
        @include('partials.tarjetas_resumen', [
            'totales' => $totales,
            'esPorCategoria' => $esPorCategoria,
            'pendientesInfo' => $pendientesInfo,
        ])
    @endif

    <div id="panel-tabla-index" class="panel-tabla-index">
        <div class="busqueda-contenedor">
            <form action="{{ urlPublic('') }}" method="GET" class="busqueda-form">
                @if ($filtroDisponible !== '')
                    <input type="hidden" name="disponible" value="{{ $filtroDisponible }}">
                @endif
                @if ($filtroStock !== '')
                    <input type="hidden" name="stock" value="{{ $filtroStock }}">
                @endif
                @if ($filtroCorreo !== '')
                    <input type="hidden" name="correo" value="{{ $filtroCorreo }}">
                @endif
                @if ($filtroCatalogo !== '')
                    <input type="hidden" name="catalogo" value="{{ $filtroCatalogo }}">
                @endif
                @if ($esPorCategoria && $filtroGrupo !== '')
                    <input type="hidden" name="grupo" value="{{ $filtroGrupo }}">
                @endif
                @if ($esPorCategoria && $filtroPendientes !== '')
                    <input type="hidden" name="pendientes" value="{{ $filtroPendientes }}">
                @endif
                @if (!$esPorCategoria && $filtroCategoria !== '')
                    <input type="hidden" name="categoria" value="{{ $filtroCategoria }}">
                @endif
                @if (!$esPorCategoria && $filtroFamilia !== '')
                    <input type="hidden" name="familia" value="{{ $filtroFamilia }}">
                @endif
                @if (!$esPorCategoria && $filtroTfa !== '')
                    <input type="hidden" name="tfa" value="{{ $filtroTfa }}">
                @endif
                @if ($orden !== '')
                    <input type="hidden" name="orden" value="{{ $orden }}">
                @endif
                <input type="hidden" name="por_pagina" id="hidden-por-pagina" value="{{ (int) $porPagina }}">

                <div class="busqueda-campo busqueda-campo-texto">
                    <label for="articulo">
                        {{ $esPorCategoria ? 'Buscar grupo o categoría por código o nombre' : 'Buscar artículo por código o nombre' }}
                    </label>
                    <input
                        type="search"
                        id="articulo"
                        name="q"
                        maxlength="50"
                        value="{{ $busqueda }}"
                        placeholder="{{ $esPorCategoria ? 'USO PESADO | 044 | MB COLORES' : '020100427 | ROJO BANDERA 409' }}"
                        autocomplete="off"
                    >
                </div>
                <div class="busqueda-acciones">
                    <a
                        href="{{ urlPublic('') }}"
                        id="btn-limpiar-filtros"
                        class="btn btn-secundario"
                        style="{{ $hayFiltrosActivos ? '' : 'display: none;' }}"
                    >
                        Limpiar filtros
                    </a>
                    @if ($mostrarListado)
                        <button
                            type="button"
                            id="btn-exportar-excel"
                            class="btn btn-excel"
                            data-csrf="{{ csrf_token() }}"
                            data-almacen="{{ $almActivo }}"
                            title="Revisar stock del almacén y exportar todos los registros filtrados a Excel"
                            aria-label="Exportar tabla a Excel"
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <path d="M12 18v-6"></path>
                                <path d="M9 15l3 3 3-3"></path>
                            </svg>
                            Exportar Excel
                        </button>
                        <button
                            type="button"
                            id="btn-pantalla-completa"
                            class="btn btn-secundario btn-accion-icono btn-pantalla-completa"
                            aria-pressed="false"
                            title="Ver tabla en pantalla completa"
                            aria-label="Ver tabla en pantalla completa"
                        >
                            <svg class="icono-expandir" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="15 3 21 3 21 9"></polyline>
                                <polyline points="9 21 3 21 3 15"></polyline>
                                <line x1="21" y1="3" x2="14" y2="10"></line>
                                <line x1="3" y1="21" x2="10" y2="14"></line>
                            </svg>
                            <svg class="icono-contraer" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="4 14 10 14 10 20"></polyline>
                                <polyline points="20 10 14 10 14 4"></polyline>
                                <line x1="14" y1="10" x2="21" y2="3"></line>
                                <line x1="3" y1="21" x2="10" y2="14"></line>
                            </svg>
                        </button>
                    @endif
                </div>
            </form>

            @php
                $definicionesFiltrosMovil = [];
                $opcionesFiltroGrupo = [];
                $opcionesFiltroCategoria = [];
                $opcionesFiltroFamilia = [];
                $opcionesFiltroTfa = [];
                $opcionesFiltroStock = [];
                $opcionesFiltroCorreo = [];
                $opcionesFiltroEstado = [];

                if ($mostrarListado) {
                    if ($esPorCategoria) {
                        $opcionesFiltroGrupo = [
                            ['href' => $urlConFiltros(['grupo' => '', 'pagina' => '']), 'seleccionada' => ($filtroGrupo === ''), 'texto' => 'Todos'],
                            ['href' => $urlConFiltros(['grupo' => ($filtroGrupo === 'solo_grupos' ? '' : 'solo_grupos'), 'pagina' => '']), 'seleccionada' => ($filtroGrupo === 'solo_grupos'), 'texto' => 'Solo grupos'],
                            ['href' => $urlConFiltros(['grupo' => ($filtroGrupo === 'sin_grupo' ? '' : 'sin_grupo'), 'pagina' => '']), 'seleccionada' => ($filtroGrupo === 'sin_grupo'), 'texto' => 'No aplica'],
                        ];
                        foreach ($listaGrupos as $grpItem) {
                            $idGrpStr = (string) $grpItem['id_grupo'];
                            $opcionesFiltroGrupo[] = [
                                'href' => $urlConFiltros(['grupo' => ($filtroGrupo === $idGrpStr ? '' : $idGrpStr), 'pagina' => '']),
                                'seleccionada' => ($filtroGrupo === $idGrpStr),
                                'texto' => $grpItem['nombre'],
                                'title' => $grpItem['nombre'],
                            ];
                        }
                        $definicionesFiltrosMovil[] = [
                            'titulo' => 'Grupo',
                            'menuId' => 'menu-filtro-grupo',
                            'activo' => ($filtroGrupo !== ''),
                            'title' => 'Filtrar por Grupo',
                            'opciones' => $opcionesFiltroGrupo,
                        ];
                    } else {
                        $construirOpcionesClasificacion = static function (string $claveParam, string $valorActivo, array $lista) use ($urlConFiltros): array {
                            $opciones = [[
                                'href' => $urlConFiltros([$claveParam => '', 'pagina' => '']),
                                'seleccionada' => ($valorActivo === ''),
                                'texto' => 'Todas las opciones',
                            ]];
                            foreach ($lista as $item) {
                                $opciones[] = [
                                    'href' => $urlConFiltros([$claveParam => ($valorActivo === $item ? '' : $item), 'pagina' => '']),
                                    'seleccionada' => ($valorActivo === $item),
                                    'texto' => $item,
                                    'title' => $item,
                                ];
                            }
                            return $opciones;
                        };

                        $opcionesFiltroCategoria = $construirOpcionesClasificacion('categoria', $filtroCategoria, $opcionesCategoria);
                        $opcionesFiltroFamilia = $construirOpcionesClasificacion('familia', $filtroFamilia, $opcionesFamilia);
                        $opcionesFiltroTfa = $construirOpcionesClasificacion('tfa', $filtroTfa, $opcionesTfa);

                        $definicionesFiltrosMovil[] = ['titulo' => 'Categoría', 'menuId' => 'menu-filtro-categoria', 'activo' => ($filtroCategoria !== ''), 'title' => 'Filtrar por Categoría', 'opciones' => $opcionesFiltroCategoria];
                        $definicionesFiltrosMovil[] = ['titulo' => 'Familia', 'menuId' => 'menu-filtro-familia', 'activo' => ($filtroFamilia !== ''), 'title' => 'Filtrar por Familia', 'opciones' => $opcionesFiltroFamilia];
                        $definicionesFiltrosMovil[] = ['titulo' => 'Tipo familia', 'menuId' => 'menu-filtro-tfa', 'activo' => ($filtroTfa !== ''), 'title' => 'Filtrar por Tipo familia', 'opciones' => $opcionesFiltroTfa];
                    }

                    $definicionesFiltrosMovil[] = [
                        'titulo' => 'Stock físico',
                        'menuId' => 'menu-filtro-stock-fisico',
                        'activo' => in_array($orden, ['stock_desc', 'stock_asc'], true),
                        'title' => 'Ordenar por Stock físico',
                        'opciones' => construirOpcionesOrdenNumerico($orden, 'stock_desc', 'stock_asc', $urlConFiltros),
                    ];
                    $definicionesFiltrosMovil[] = [
                        'titulo' => 'Stock mínimo',
                        'menuId' => 'menu-filtro-stock-minimo',
                        'activo' => in_array($orden, ['minimo_desc', 'minimo_asc'], true),
                        'title' => 'Ordenar por Stock mínimo',
                        'opciones' => construirOpcionesOrdenNumerico($orden, 'minimo_desc', 'minimo_asc', $urlConFiltros),
                    ];
                    if ($esPorCategoria) {
                        $definicionesFiltrosMovil[] = [
                            'titulo' => 'Prom. Costo',
                            'menuId' => 'menu-filtro-costo-dolar',
                            'activo' => in_array($orden, ['costo_desc', 'costo_asc'], true),
                            'title' => 'Ordenar por Prom. Costo',
                            'opciones' => construirOpcionesOrdenNumerico($orden, 'costo_desc', 'costo_asc', $urlConFiltros),
                        ];
                    }

                    $opcionesFiltroStock = [
                        ['href' => $urlConFiltros(['stock' => '', 'catalogo' => '', 'pagina' => '']), 'seleccionada' => ($filtroStock === '' && $filtroCatalogo === ''), 'texto' => 'Todas las opciones'],
                        ['href' => $urlConFiltros(['stock' => '0', 'catalogo' => '', 'pagina' => '']), 'seleccionada' => ($filtroStock === '0'), 'texto' => 'Con Stock'],
                        ['href' => $urlConFiltros(['stock' => '1', 'catalogo' => '', 'pagina' => '']), 'seleccionada' => ($filtroStock === '1'), 'texto' => 'Sin Stock'],
                    ];
                    if ($totales['no_encontrados'] > 0) {
                        $opcionesFiltroStock[] = [
                            'href' => $urlConFiltros(['catalogo' => 'no_encontrado', 'stock' => '', 'correo' => '', 'pagina' => '']),
                            'seleccionada' => ($filtroCatalogo === 'no_encontrado'),
                            'texto' => 'No encontrado en catálogo',
                        ];
                    }
                    $definicionesFiltrosMovil[] = [
                        'titulo' => 'Band. stock',
                        'menuId' => 'menu-filtro-stock',
                        'activo' => ($filtroStock !== '' || $filtroCatalogo === 'no_encontrado'),
                        'title' => 'Filtrar por Stock',
                        'opciones' => $opcionesFiltroStock,
                    ];

                    $opcionesFiltroCorreo = [
                        ['href' => $urlConFiltros(['correo' => '', 'catalogo' => '', 'pagina' => '']), 'seleccionada' => ($filtroCorreo === ''), 'texto' => 'Todas las opciones'],
                        ['href' => $urlConFiltros(['correo' => '1', 'catalogo' => '', 'pagina' => '']), 'seleccionada' => ($filtroCorreo === '1'), 'texto' => 'Correo enviado'],
                        ['href' => $urlConFiltros(['correo' => '0', 'catalogo' => '', 'pagina' => '']), 'seleccionada' => ($filtroCorreo === '0'), 'texto' => 'Correo no enviado'],
                    ];
                    $definicionesFiltrosMovil[] = [
                        'titulo' => 'Band. correo',
                        'menuId' => 'menu-filtro-correo',
                        'activo' => ($filtroCorreo !== ''),
                        'title' => 'Filtrar por Correo',
                        'opciones' => $opcionesFiltroCorreo,
                    ];

                    $opcionesFiltroEstado = [
                        ['href' => $urlConFiltros(['disponible' => '', 'pagina' => '']), 'seleccionada' => ($filtroDisponible === ''), 'texto' => 'Todas las opciones'],
                        ['href' => $urlConFiltros(['disponible' => '1', 'pagina' => '']), 'seleccionada' => ($filtroDisponible === '1'), 'texto' => 'Disponible'],
                        ['href' => $urlConFiltros(['disponible' => '0', 'pagina' => '']), 'seleccionada' => ($filtroDisponible === '0'), 'texto' => 'No disponible'],
                    ];
                    $definicionesFiltrosMovil[] = [
                        'titulo' => 'Estado',
                        'menuId' => 'menu-filtro-estado',
                        'activo' => ($filtroDisponible !== ''),
                        'title' => 'Filtrar por Estado',
                        'opciones' => $opcionesFiltroEstado,
                    ];

                    renderBarraFiltrosMovil($definicionesFiltrosMovil);
                }
            @endphp

            <p id="busqueda-resultados" class="busqueda-resultados" style="{{ $hayFiltrosActivos ? '' : 'display: none;' }}">
                @php renderResumenFiltrosIndex($hayFiltrosActivos, $busqueda, $totalRegistrosFiltrados); @endphp
            </p>
        </div>

        @if ($mostrarListado)
            <div class="tabla-contenedor">
                <table class="{{ $esPorCategoria ? 'tabla-modo-categoria' : '' }}">
                    <thead>
                    <tr>
                        @if ($esPorCategoria)
                            @php renderThFiltro('Grupo', 'menu-filtro-grupo', $filtroGrupo !== '', 'Filtrar por Grupo', $opcionesFiltroGrupo); @endphp
                        @endif
                        <th>{{ $esPorCategoria ? 'Categoría' : 'Artículo' }}</th>
                        @if ($esPorCategoria)
                            <th>Artículos</th>
                        @else
                            @php
                                renderThFiltro('Categoría', 'menu-filtro-categoria', $filtroCategoria !== '', 'Filtrar por Categoría', $opcionesFiltroCategoria);
                                renderThFiltro('Familia', 'menu-filtro-familia', $filtroFamilia !== '', 'Filtrar por Familia', $opcionesFiltroFamilia);
                                renderThFiltro('Tipo familia', 'menu-filtro-tfa', $filtroTfa !== '', 'Filtrar por Tipo familia', $opcionesFiltroTfa);
                            @endphp
                        @endif

                        @php
                            renderThOrdenNumerico('Stock físico', 'menu-filtro-stock-fisico', $orden, 'stock_desc', 'stock_asc', $urlConFiltros);
                            renderThOrdenNumerico('Stock mínimo', 'menu-filtro-stock-minimo', $orden, 'minimo_desc', 'minimo_asc', $urlConFiltros);
                            if ($esPorCategoria) {
                                renderThOrdenNumerico('Prom. Costo', 'menu-filtro-costo-dolar', $orden, 'costo_desc', 'costo_asc', $urlConFiltros);
                            }
                            renderThFiltro('Band. stock', 'menu-filtro-stock', ($filtroStock !== '' || $filtroCatalogo === 'no_encontrado'), 'Filtrar por Stock', $opcionesFiltroStock);
                            renderThFiltro('Band. correo', 'menu-filtro-correo', $filtroCorreo !== '', 'Filtrar por Correo', $opcionesFiltroCorreo);
                            renderThFiltro('Estado', 'menu-filtro-estado', $filtroDisponible !== '', 'Filtrar por Estado', $opcionesFiltroEstado);
                        @endphp

                        <th>Acciones</th>
                    </tr>
                    </thead>
                    <tbody id="tabla-configuraciones-body">
                    @php renderFilasTablaConfiguracion($registros, $hayFiltrosActivos, $esPorCategoria, $listaGrupos, $pendientesInfo); @endphp
                    </tbody>
                </table>
            </div>

            <div id="tarjetas-index-movil" class="tarjetas-index-movil" aria-label="Listado de registros">
                @php renderTarjetasMovilConfiguracion($registros, $hayFiltrosActivos, $esPorCategoria, $listaGrupos, $pendientesInfo); @endphp
            </div>

            <div id="paginacion-index">
                @php renderPaginacionIndex($paginaActual, $totalPaginas, $totalRegistrosFiltrados, $porPagina, $urlPagina); @endphp
            </div>
        @endif
    </div>
</main>
@endsection

@push('scripts')
@if ($esPorCategoria)
<script src="{{ assetUrl('js/index/index-grupos.js') }}"></script>
<script src="{{ assetUrl('js/index/index-desglose.js') }}"></script>
@endif
<script src="{{ assetUrl('js/index/index-config-modal.js') }}"></script>
<script src="{{ assetUrl('js/index/index.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    iniciarIndex({
        mensajeExito: @json($mensajeExito),
        mensajeAdvertencia: @json($mensajeAdvertencia),
        error: @json($error),
        hayFiltrosActivos: @json($hayFiltrosActivos),
        totalRegistros: {{ (int) $totalRegistrosFiltrados }},
        pagina: {{ (int) $paginaActual }},
        porPagina: {{ (int) $porPagina }},
        busqueda: @json($busqueda),
        esPorCategoria: @json($esPorCategoria),
        almCodigo: @json($almActivo),
        csrfToken: @json(csrf_token())
    });
});
</script>
@endpush
