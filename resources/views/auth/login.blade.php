@php
    $darkMode = aplicarModoOscuro();
@endphp
<!DOCTYPE html>
<html lang="es" class="{{ $darkMode ? 'dark-mode' : '' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Iniciar Sesión - Sistema de Alertas de Stock</title>
    <script>window.APP_BASE_URL = @json(prefijoPublic());</script>
    <script src="{{ assetUrl('js/core/comun.js') }}"></script>
    <link rel="stylesheet" href="{{ assetUrl('css/core/estilos.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/auth/login.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/dark/dark-base.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/dark/dark-auth.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/responsive/responsive-base.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/responsive/responsive-auth.css') }}">
</head>
<body>
<div class="login-wrapper">
    <div class="login-card">
        <div class="login-top-bar">
            @include('partials.boton_modo_oscuro')
        </div>

        <div class="login-header">
            <img src="{{ assetUrl('img/tecnofilm.png') }}" alt="tecnofilm" class="login-logo logo-claro">
            <img src="{{ assetUrl('img/tecnofilm_dark.png') }}" alt="tecnofilm" class="login-logo logo-oscuro">
            <h1>Sistema de Notificaciones</h1>
            <p>Login de Acceso</p>
        </div>

        <div id="mensaje-error" class="alerta-login alerta-login-error" style="{{ !empty($error) ? '' : 'display: none;' }}">
            <span id="mensaje-error-texto">{{ $error ?? '' }}</span>
            <button type="button" class="alerta-login-cerrar" onclick="cerrarAlerta(this.parentElement)" title="Cerrar">&times;</button>
        </div>

        <form id="form-login" method="POST" action="{{ urlPublic('login') }}" class="login-form" autocomplete="off">
            @csrf
            <input type="hidden" name="csrf_token" value="{{ csrf_token() }}">

            <div class="campo">
                <label for="usuario">Usuario</label>
                <input
                    type="text"
                    id="usuario"
                    name="usuario"
                    value="{{ $usuarioInput ?? '' }}"
                    required
                    autofocus
                    placeholder="FRISCO"
                >
            </div>

            <div class="campo">
                <label for="clave">Contraseña</label>
                <div class="password-container">
                    <input
                        type="password"
                        id="clave"
                        name="clave"
                        required
                        placeholder="••••••••"
                    >
                    <button
                        type="button"
                        id="btn-toggle-clave"
                        class="btn-toggle-pass"
                        title="Mostrar u ocultar contraseña"
                        aria-label="Mostrar contraseña"
                        aria-pressed="false"
                        tabindex="-1"
                    >
                        <svg class="icono-clave-ver" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                        <svg class="icono-clave-ocultar" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                            <line x1="1" y1="1" x2="23" y2="23"></line>
                        </svg>
                    </button>
                </div>
            </div>

            <button
                type="submit"
                id="btn-submit"
                class="btn btn-primario btn-login-submit"
            >
                <span id="btn-texto">Ingresar</span>
            </button>
        </form>
    </div>
</div>

<script src="{{ assetUrl('js/auth/login.js') }}"></script>
</body>
</html>
