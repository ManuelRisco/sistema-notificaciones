@php
    $darkMode = aplicarModoOscuro();
    $cssAdicionales = $cssAdicionales ?? [];
    $jsHeadAdicionales = $jsHeadAdicionales ?? [];
@endphp
<!DOCTYPE html>
<html lang="es" class="{{ $darkMode ? 'dark-mode' : '' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sistema de Alertas de Stock')</title>
    <script>window.APP_BASE_URL = @json(prefijoPublic());</script>
    <script src="{{ assetUrl('js/core/comun.js') }}"></script>
    <script src="{{ assetUrl('js/core/desglose.js') }}"></script>
    <script src="{{ assetUrl('js/core/tarjetas.js') }}"></script>
    <link rel="stylesheet" href="{{ assetUrl('css/core/estilos.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/core/modales.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/core/tarjetas.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/dark/dark-base.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/dark/dark-modales.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/dark/dark-tarjetas.css') }}">
    <link rel="stylesheet" href="{{ assetUrl('css/responsive/responsive-base.css') }}">
    @foreach ($cssAdicionales as $cssRel)
        <link rel="stylesheet" href="{{ assetUrl($cssRel) }}">
    @endforeach
    <script src="{{ assetUrl('js/vendor/sweetalert2.all.min.js') }}"></script>
    @foreach ($jsHeadAdicionales as $jsRel)
        <script src="{{ assetUrl($jsRel) }}"></script>
    @endforeach
    @stack('head')
</head>
<body>
@yield('content')
@stack('scripts')
</body>
</html>
