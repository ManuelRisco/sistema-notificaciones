@php
    $nombreBD = $nombreBD ?? getDatabaseName();
    $paramsToggleDark = request()->query();
    $paramsToggleDark['toggle_dark_mode'] = 1;
    $urlToggleDark = '?' . http_build_query($paramsToggleDark);
@endphp
<header class="encabezado">
    <div class="encabezado-info">
        <h1>{{ $tituloEncabezado }}</h1>
    </div>

    <div class="encabezado-derecha">
        <div class="encabezado-usuario-barra">
            @if (!empty($usuarioEncabezado))
                <div class="encabezado-base-datos">
                    <span>BD:</span> {{ $nombreBD }}
                </div>
                <div class="usuario-sesion-pill" title="Usuario: {{ $usuarioEncabezado['usr_codigo'] ?? '' }} | Rol: {{ $usuarioEncabezado['pus_codigo'] ?? '' }}">
                    <span>USUARIO:</span>
                    <strong>
                        <span class="usuario-sesion-nombre">{{ !empty($usuarioEncabezado['usr_nombre']) ? $usuarioEncabezado['usr_nombre'] : ($usuarioEncabezado['usr_codigo'] ?? '') }}</span>
                    </strong>
                </div>
                <a href="{{ urlPublic('logout') }}" class="btn btn-logout" title="Cerrar sesión">
                    Cerrar sesión
                </a>
            @endif
            @include('partials.boton_modo_oscuro', ['href' => $urlToggleDark])
        </div>

        @if (!empty($accionesEncabezadoHtml))
            <div class="encabezado-acciones">
                {!! $accionesEncabezadoHtml !!}
            </div>
        @endif
    </div>
</header>
