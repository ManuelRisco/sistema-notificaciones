@extends('layouts.app', [
    'cssAdicionales' => [
        'css/auth/almacenes.css',
        'css/dark/dark-auth.css',
        'css/responsive/responsive-auth.css',
    ],
])

@section('title', 'Contabilidad - Cuentas por Pagar - Sistema de Notificaciones')

@section('content')
<main class="contenedor">
    @include('partials.encabezado_usuario', [
        'tituloEncabezado' => 'CONTABILIDAD - CUENTAS POR PAGAR',
        'usuarioEncabezado' => $usuario,
        'accionesEncabezadoHtml' => '<a href="' . h(urlPublic('modulos')) . '" class="btn btn-secundario">← Volver a módulos</a>',
    ])

    <div class="formulario almacenes-vacio">
        <h2 class="almacenes-vacio-titulo">Módulo en preparación</h2>
        <p class="almacenes-vacio-desc">
            El módulo de notificaciones de Cuentas por Pagar se anda creando.
        </p>
        <div class="almacenes-vacio-acciones">
            <a href="{{ urlPublic('modulos') }}" class="btn btn-primario">
                Volver a módulos
            </a>
        </div>
    </div>
</main>
@endsection
