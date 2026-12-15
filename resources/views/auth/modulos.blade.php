@extends('layouts.app', [
    'cssAdicionales' => [
        'css/auth/almacenes.css',
        'css/dark/dark-auth.css',
        'css/responsive/responsive-auth.css',
    ],
])

@section('title', 'Listado de Módulos - Sistema de Alertas de Stock')

@section('content')
<main class="contenedor">
    @include('partials.encabezado_usuario', [
        'tituloEncabezado' => 'LISTADO DE MÓDULOS',
        'usuarioEncabezado' => $usuario,
        'accionesEncabezadoHtml' => '',
    ])

    @if (!empty($modulosDisponibles))
        <div class="almacenes-grid modulos-grid">
            @foreach ($modulosDisponibles as $modulo)
                <div class="tarjeta-almacen">
                    <div>
                        <h2 class="tarjeta-almacen-titulo">
                            {{ $modulo['titulo'] }}
                        </h2>
                        <div class="tarjeta-almacen-erp">
                            {{ $modulo['subtitulo'] }}
                        </div>
                        @if (!empty($modulo['descripcion']))
                            <p class="tarjeta-modulo-desc">
                                {{ $modulo['descripcion'] }}
                            </p>
                        @endif
                    </div>

                    <div class="tarjeta-almacen-acciones">
                        <a href="{{ $modulo['url'] }}" class="btn btn-primario">
                            {{ $modulo['texto_boton'] }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="formulario almacenes-vacio">
            <div class="almacenes-vacio-icono" aria-hidden="true">
                <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                    <line x1="12" y1="9" x2="12" y2="13"></line>
                    <line x1="12" y1="17" x2="12.01" y2="17"></line>
                </svg>
            </div>
            <h2 class="almacenes-vacio-titulo">Sin módulos disponibles</h2>
            <p class="almacenes-vacio-desc">
                Tu usuario no cuenta con permisos asignados para los módulos disponibles en el sistema. Comunícate con el administrador para solicitar acceso.
            </p>
            <a href="{{ urlPublic('logout') }}" class="btn btn-secundario">
                Cerrar Sesión
            </a>
        </div>
    @endif
</main>
@endsection
