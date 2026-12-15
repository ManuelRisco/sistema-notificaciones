<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/seguridad.php';

// Comprobar que el usuario tenga sesión activa
requerirAutenticacion();

$usuario = obtenerUsuarioAutenticado();
$usrCodigo = (string) ($usuario['usr_codigo'] ?? '');
$empCodigo = (string) ($usuario['emp_codigo'] ?? getEmpresaDefecto());

// Obtener almacenes autorizados para determinar si el módulo Lista de Almacenes es visible
$almacenesAutorizados = obtenerAlmacenesAutorizadosUsuario($usrCodigo, $empCodigo);
$todosSoportados = getAlmacenesSoportados();
$nombreBD = getDatabaseName();

$modulosDisponibles = [];

if (!empty($almacenesAutorizados)) {
    $nombresAlmacenes = [];
    foreach ($almacenesAutorizados as $codAlm) {
        if (isset($todosSoportados[$codAlm]['nombre'])) {
            $nombresAlmacenes[] = (string) $todosSoportados[$codAlm]['nombre'];
        }
    }

    $modulosDisponibles[] = [
        'titulo' => 'Almacenes',
        'subtitulo' => !empty($nombresAlmacenes) ? implode(' | ', $nombresAlmacenes) : 'Almacenes autorizados',
        'descripcion' => 'Configuración de stock mínimo para la notificación por correo.',
        'url' => urlPublic('almacenes'),
        'texto_boton' => 'Ingresar',
    ];
}

$tituloPagina = 'Listado de Módulos - Sistema de Alertas de Stock';
$cssAdicionales = [
    'css/auth/almacenes.css',
    'css/dark/dark-auth.css',
    'css/responsive/responsive-auth.css',
];
require dirname(__DIR__) . '/includes/layout_head.php';
?>
<main class="contenedor">
    <?php
    $tituloEncabezado = 'LISTADO DE MÓDULOS';
    $usuarioEncabezado = $usuario;
    $accionesEncabezadoHtml = '';
    require dirname(__DIR__) . '/includes/encabezado_usuario.php';
    ?>

    <?php if (!empty($modulosDisponibles)): ?>
        <div class="almacenes-grid modulos-grid">
            <?php foreach ($modulosDisponibles as $modulo): ?>
                <div class="tarjeta-almacen">
                    <div>
                        <h2 class="tarjeta-almacen-titulo">
                            <?= h($modulo['titulo']) ?>
                        </h2>
                        <div class="tarjeta-almacen-erp">
                            <?= h($modulo['subtitulo']) ?>
                        </div>
                        <?php if (!empty($modulo['descripcion'])): ?>
                            <p class="tarjeta-modulo-desc">
                                <?= h($modulo['descripcion']) ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="tarjeta-almacen-acciones">
                        <a href="<?= h($modulo['url']) ?>" class="btn btn-primario">
                            <?= h($modulo['texto_boton']) ?>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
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
            <a href="<?= h(urlPublic('logout')) ?>" class="btn btn-secundario">
                Cerrar Sesión
            </a>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
