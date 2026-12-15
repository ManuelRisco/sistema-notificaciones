@extends('layouts.app', [
    'cssAdicionales' => [
        'css/auth/almacenes.css',
        'css/dark/dark-auth.css',
        'css/responsive/responsive-auth.css',
    ],
])

@section('title', 'Lista de Almacenes - Sistema de Alertas de Stock')

@section('content')
<main class="contenedor">
    @include('partials.encabezado_usuario', [
        'tituloEncabezado' => 'LISTA DE ALMACENES',
        'usuarioEncabezado' => $usuario,
        'accionesEncabezadoHtml' => '<a href="' . h(urlPublic('modulos')) . '" class="btn btn-secundario">← Volver a módulos</a>',
    ])

    @if (!empty($almacenesAutorizados))
        <div class="almacenes-grid">
            @foreach ($almacenesAutorizados as $almCodigo)
                @php
                    $info = $todosSoportados[$almCodigo] ?? null;
                @endphp
                @if ($info)
                    <form method="POST" action="{{ urlPublic('almacenes') }}" class="form-tarjeta-almacen">
                        @csrf
                        <input type="hidden" name="csrf_token" value="{{ csrf_token() }}">
                        <input type="hidden" name="alm_codigo" value="{{ $almCodigo }}">

                        <div class="tarjeta-almacen">
                            <div>
                                <h2 class="tarjeta-almacen-titulo">
                                    {{ $info['nombre'] }}
                                </h2>
                                <div class="tarjeta-almacen-erp">
                                    {{ $info['nombre_erp'] }}
                                </div>
                            </div>

                            <div class="tarjeta-almacen-acciones">
                                <button type="submit" class="btn btn-primario">
                                    Ingresar
                                </button>
                            </div>
                        </div>
                    </form>
                @endif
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
            <h2 class="almacenes-vacio-titulo">Sin almacenes asignados</h2>
            <p class="almacenes-vacio-desc">
                No tiene autorización para ingresar a ningún almacén registrado en el sistema. Comuníquese con el administrador para solicitar asignación en el sistema.
            </p>
            <div class="almacenes-vacio-acciones">
                <a href="{{ urlPublic('modulos') }}" class="btn btn-primario">
                    Volver a módulos
                </a>
                <a href="{{ urlPublic('logout') }}" class="btn btn-secundario">
                    Cerrar Sesión
                </a>
            </div>
        </div>
    @endif
</main>
@endsection

@push('scripts')
@if (!empty($error))
<script>
document.addEventListener('DOMContentLoaded', function() {
    swalEntendido('error', 'Atención', @json($error));
});
</script>
@endif
@endpush
