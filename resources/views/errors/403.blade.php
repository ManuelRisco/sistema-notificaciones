@php
    $darkMode = aplicarModoOscuro();
    $mensajeMostrar = $mensajeError
        ?? (isset($exception) && $exception->getMessage() !== '' ? $exception->getMessage() : 'No tiene autorización para acceder a este recurso.');
@endphp
<!DOCTYPE html>
<html lang="es" class="{{ $darkMode ? 'dark-mode' : '' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso Denegado - Tecnofilm</title>
    <link rel="stylesheet" href="{{ assetUrl('css/core/estilos.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/dark/dark-base.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/responsive/responsive-base.css') }}">
</head>
<body class="error-autorizacion-body">
    <div class="error-autorizacion-card">
        <div class="error-autorizacion-icono" aria-hidden="true">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line>
            </svg>
        </div>
        <h2 class="error-autorizacion-titulo">Acceso No Autorizado</h2>
        <p class="error-autorizacion-desc">
            {{ $mensajeMostrar }}
        </p>
        <div class="error-autorizacion-acciones">
            <a href="{{ urlPublic('modulos') }}" class="btn btn-primario">
                Ir a Listado de Módulos
            </a>
            <a href="{{ urlPublic('logout') }}" class="btn btn-secundario">
                Cerrar Sesión
            </a>
        </div>
    </div>
</body>
</html>
