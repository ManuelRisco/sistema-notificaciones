# Sistema de Notificaciones de Stock

Aplicación web y proceso CLI en **PHP 8.2+** conectado a **SQL Server** para monitorear existencias físicas frente a umbrales de stock mínimo, enviar alertas automáticas por correo electrónico y exportar reportes a Excel.

## Funcionalidades principales

- **Acceso, módulos y seguridad de rutas**:
  - Inicio de sesión validado contra el ERP (`adm_usuario` con `usr_codigo` y `usr_clave`), redirigiendo a la pantalla **Listado de Módulos** (`/modulos`).
  - La tarjeta **Lista de Almacenes** (`/almacenes`) solo se muestra si el usuario tiene almacenes autorizados en `log_almusr` (Materia Prima `001` y/o Tintas y Solventes `003`).
  - Todas las vistas y endpoints `/api/*.php` validan sesión, permisos de almacén en tiempo real y token CSRF (`POST`); las rutas internas (`core/`, `includes/`) y accesos sin permiso responden **HTTP 403**, y cualquier ruta inexistente muestra la página personalizada **404** (HTML o JSON en AJAX).
- **Monitoreo por almacén y modo de evaluación:**
  - **Tintas y Solventes (`003`)**: seguimiento por artículo individual.
  - **Materia Prima (`001`)**: seguimiento consolidado de almacenes (`001`, `208`, `209`) por categoría (`mae_linea`) y grupos de categorías, con cálculo de **Prom. Costo (USD)** y detección/revisión de artículos nuevos.
- **Alertas automáticas por correo**: envío vía SMTP con PHPMailer, control de banderas (`band_stock`, `band_correo`) para evitar duplicados, bloqueo de concurrencia (`flock`) y avisos de artículos nuevos pendientes (mostrando `-` cuando el stock es `0`).
- **Tablero web y modales integrados**: URLs limpias (`/`, `/login`, `/modulos`, `/almacenes`, `/logout`), búsqueda, filtros y paginación AJAX en BD, modo claro/oscuro, vista de tabla en escritorio separada de la vista responsiva en tarjetas expandibles (con menú de 3 puntos y filtros móviles en tablet/celular), y flujo completo en modales sobre `index.php` (crear/editar configuraciones, grupos, catálogo paginado, desgloses con `Solo con stock` activado por defecto y revisión de pendientes).
- **Exportación a Excel (`.xlsx`)**: reportes con formato usando PhpSpreadsheet; en Materia Prima incluye hoja resumen (`Art. con stock` y `Art. sin stock`) más las hojas **`Detalle (Con stock)`**, **`Detalle (Todos)`** y **`Artículos Pendientes`**.

## Requisitos y configuración de `php.ini`

- **PHP 8.2+** con **Composer**
- **SQL Server** + Driver ODBC de Microsoft para SQL Server
- **Servidor web Apache** (XAMPP / IIS) apuntando a `public/` con `mod_rewrite` habilitado

### Extensiones que deben estar activadas en `php.ini`

En `C:\xampp\php\php.ini` (en XAMPP), asegúrate de quitar el `;` al inicio de estas líneas (y reiniciar Apache tras guardar):

```ini
extension=sqlsrv          ; Conexión a SQL Server (driver Microsoft SQLSRV)
extension=gd              ; Requerida por PhpSpreadsheet para exportar Excel (.xlsx)
extension=zip             ; Requerida por PhpSpreadsheet y Composer (paquetes .xlsx/.zip)
extension=mbstring        ; Manejo de texto UTF-8 (tildes, eñes, nombres de artículos)
extension=openssl         ; Conexiones seguras SMTP/TLS (PHPMailer) y Composer/HTTPS
extension=curl            ; Descarga de dependencias en Composer
extension=fileinfo        ; Detección de tipos de archivo en PhpSpreadsheet
```

Puedes verificar desde terminal que quedaron activas con:

```bash
php -m
```

## Estructura del proyecto

```text
sistema-notificaciones/
├── bin/
│   ├── procesar_alertas.php                   # Proceso CLI (Programador de tareas)
│   └── ejecutar_alertas.bat                   # Lanzador para Windows Task
├── config/
│   ├── almacenes.php                          # Catálogo de almacenes y modos de monitoreo
│   ├── bootstrap.php                          # Autoload PSR-4 y carga de .env
│   └── database.php                           # Conexión SQL Server (sqlsrv)
├── public/
│   ├── .htaccess                              # URLs limpias (/login, /logout, /modulos, /almacenes, /), 404 y bloqueo interno
│   ├── index.php                              # Tablero principal (incluye modales de crear/editar)
│   ├── core/                                  # Seguridad y middleware web (protegido con .htaccess)
│   │   ├── .htaccess
│   │   ├── seguridad.php                      # Sesión, CSRF, rutas/assets y helpers de filtros
│   │   └── autenticacion.php                  # Login ERP, permisos en tiempo real (log_almusr) y protección 403 HTML/JSON
│   ├── auth/                                  # Flujo de acceso, módulos, selección de almacén y 404
│   │   ├── login.php                          # Inicio de sesión (GET/POST + respuesta JSON AJAX → /modulos)
│   │   ├── logout.php                         # Cierre de sesión y limpieza de cookie/sesión
│   │   ├── modulos.php                        # Listado de módulos habilitados según permisos del usuario
│   │   ├── seleccionar_almacen.php            # Selector de almacenes autorizados (protegido con 403 si no tiene permisos)
│   │   └── error_404.php                      # Página personalizada 404 (HTML con modo claro/oscuro o JSON en AJAX)
│   ├── api/                                   # Front Controller REST (GET, POST, PUT, PATCH)
│   │   └── index.php                          # Router centralizado, middlewares (Auth, CSRF, Almacén) y despacho a Controllers
│   ├── includes/                              # Parciales HTML compartidos (protegido con .htaccess)
│   │   ├── .htaccess                          # Bloquea acceso HTTP directo a parciales PHP
│   │   ├── componentes_index.php              # Helpers compartidos, tabla de escritorio (filas/filtros) y paginación
│   │   ├── tarjetas_index.php                 # Vista móvil/tablet: barra de filtros y tarjetas expandibles del tablero
│   │   ├── encabezado_usuario.php             # Barra superior con BD activa, usuario, salir y modo oscuro
│   │   ├── error_autorizacion.php             # Pantalla 403 para almacenes o rutas no autorizadas
│   │   ├── layout_head.php                    # Cabecera HTML común (meta tags, CSS y scripts base)
│   │   └── tarjetas_resumen.php               # Tarjetas KPI de resumen y acceso a artículos nuevos por revisar
│   ├── css/                                   # Hojas de estilo modulares
│   │   ├── core/
│   │   │   ├── estilos.css                    # Variables, tipografía, encabezado, botones, formularios y pantallas 403/404
│   │   │   ├── modales.css                    # SweetAlert2 (flex adaptable al viewport), catálogo, desgloses y pendientes
│   │   │   └── tarjetas.css                   # Filtros móviles, tarjetas expandibles y menú 3 puntos (index y modales)
│   │   ├── auth/
│   │   │   ├── login.css                      # Diseño de tarjeta y formulario de inicio de sesión
│   │   │   └── almacenes.css                  # Grilla y tarjetas del listado de módulos y selector de almacenes
│   │   ├── index/
│   │   │   └── index.css                      # Tablero principal (escritorio), tabla, filtros, KPIs y modales de grupo
│   │   ├── dark/                              # Modo oscuro (reglas separadas por vista)
│   │   │   ├── dark-base.css                  # Variables oscuras, layout general y controles base
│   │   │   ├── dark-modales.css               # Tema oscuro de SweetAlert2, catálogos y desgloses
│   │   │   ├── dark-tarjetas.css              # Tema oscuro de tarjetas expandibles y filtros móviles
│   │   │   ├── dark-auth.css                  # Tema oscuro de login, módulos y selector de almacenes
│   │   │   └── dark-index.css                 # Tema oscuro del tablero principal, tabla y grupos
│   │   └── responsive/                        # Media queries (tablet, móvil y pantallas de poca altura)
│   │       ├── responsive-base.css            # Adaptación general, encabezado, altura de modales y tarjetas en modales
│   │       ├── responsive-auth.css            # Adaptación de login, módulos y tarjetas de almacenes
│   │       └── responsive-index.css           # Adaptación de KPIs, barra de búsqueda y paso de tabla a tarjetas
│   ├── img/                                   # Recursos gráficos
│   │   ├── tecnofilm.png                      # Logo corporativo (modo claro)
│   │   ├── tecnofilm_dark.png                 # Logo corporativo (modo oscuro)
│   │   └── repetir.png                        # Ícono de recarga manual en el tablero
│   └── js/                                    # Scripts modulares por vista
│       ├── core/
│       │   ├── comun.js                       # appUrl, modo oscuro, fetchJson, SweetAlert, formateo y catálogo paginado compartido
│       │   ├── desglose.js                    # Desglose tabular reutilizable por categoría (Solo con stock y acumuladores)
│       │   └── tarjetas.js                    # Construcción de tarjetas expandibles y eventos (3 puntos, desplegable y Escape)
│       ├── auth/
│       │   └── login.js                       # Validación y envío AJAX de inicio de sesión
│       ├── index/
│       │   ├── index.js                       # Tablero principal, filtros, paginación AJAX, exportación y pantalla completa
│       │   ├── index-config-modal.js          # Modal unificado de crear y editar configuraciones con catálogo embebido
│       │   ├── index-grupos.js                # Modal de crear/editar grupos con catálogo embebido y selección de artículos
│       │   └── index-desglose.js              # Modales de desglose de grupo, pendientes (interactivo/info) y menú de grupos
│       └── vendor/
│           └── sweetalert2.all.min.js
└── src/                                       # Backend modular en capas (Controller / Service / Repository)
    ├── Shared/
    │   ├── Http/
    │   │   ├── HttpException.php              # Excepciones HTTP tipadas (400, 401, 403, 404, 405, 500)
    │   │   ├── JsonResponse.php               # Respuestas JSON uniformes y descargas binarias
    │   │   ├── Request.php                    # Normalización de GET, POST, PUT, PATCH, DELETE (JSON/Form/params)
    │   │   └── Router.php                     # Enrutador REST por verbo HTTP con parámetros y middlewares
    │   ├── Middleware/
    │   │   ├── AuthMiddleware.php             # Validación de sesión activa (401 JSON)
    │   │   ├── CsrfMiddleware.php             # Validación CSRF vía X-CSRF-Token o body (403 JSON)
    │   │   └── AlmacenMiddleware.php          # Validación de permisos por almacén en log_almusr (403 JSON)
    │   └── Repository/
    │       └── BaseSqlRepository.php          # Helpers base de consultas SQL Server
    └── Modules/
        ├── Auth/
        │   ├── Controller/
        │   │   └── AuthController.php         # GET /api/auth/me y GET /api/auth/modulos
        │   ├── Service/
        │   │   └── AuthService.php            # Resolución de almacenes autorizados y módulos disponibles
        │   └── Repository/
        │       └── AuthRepository.php         # Usuarios, contraseñas y permisos de almacén (adm_usuario / log_almusr)
        ├── Almacenes/
        │   ├── Controller/
        │   │   ├── ConfiguracionController.php      # GET/POST/PUT/PATCH /api/almacenes/configuraciones
        │   │   ├── CatalogoController.php           # GET /api/almacenes/catalogo y desgloses
        │   │   ├── GrupoController.php              # GET/POST/PUT/PATCH /api/almacenes/grupos
        │   │   ├── CategoriaArticuloController.php  # GET/PATCH/PUT /api/almacenes/pendientes
        │   │   └── OperacionController.php          # POST alertas/ejecutar y reportes/excel
        │   ├── Service/
        │   │   ├── ConfiguracionService.php         # Reglas de negocio CRUD de configuraciones y cambio de estado
        │   │   ├── CatalogoService.php              # Catálogo maestro y desglose por categoría o grupo
        │   │   ├── GrupoService.php                 # Reglas de grupos de categorías (Materia Prima)
        │   │   ├── CategoriaArticuloService.php     # Gestión de artículos pendientes y selección por categoría
        │   │   ├── OperacionAlmacenService.php      # Ejecución manual de alertas y generación de Excel
        │   │   ├── StockAlertService.php            # Evaluación de alertas y umbrales de stock mínimo
        │   │   ├── StockNotificationService.php     # Orquestación de alertas y envío de correos
        │   │   ├── EmailService.php                 # Envío SMTP con PHPMailer
        │   │   └── ExcelExportService.php           # Generación de reportes .xlsx (PhpSpreadsheet)
        │   ├── Template/
        │   │   └── EmailTemplateBuilder.php         # Plantillas HTML y texto plano de alertas y pendientes
        │   └── Repository/
        │       ├── StockRepository.php              # Repositorio principal de stock
        │       └── Traits/
        │           ├── StockSqlBaseTrait.php        # CTEs base de stock real y Prom. Costo
        │           ├── StockListadoTrait.php        # Listado, totales y paginación del tablero
        │           ├── StockCatalogoTrait.php       # Búsqueda en catálogo maestro y clasificación
        │           ├── StockConfigCrudTrait.php     # Crear, editar y activar/desactivar registros
        │           ├── StockGrupoTrait.php          # CRUD y asignación de grupos de categorías
        │           ├── StockCategoriaArticuloTrait.php  # Control y revisión de artículos por categoría
        │           └── StockAlertaTrait.php         # Consultas y actualización de banderas de alerta
        └── Contabilidad/                            # Paquete base preparado para el próximo módulo
            └── CuentasPorPagar/
                ├── Controller/
                ├── Service/
                └── Repository/
```

## Instalación

1. Clonar el repositorio e instalar todas las dependencias definidas en `composer.json` y `composer.lock`:

   ```bash
   composer install
   ```

   En servidor de producción se recomienda:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

   > **Dependencias de Composer utilizadas** (en caso de instalarlas manualmente desde cero):
   >
   > ```bash
   > composer init
   > composer require phpmailer/phpmailer
   > composer require vlucas/phpdotenv
   > composer require phpoffice/phpspreadsheet
   > ```
   >
   > Si se agregan o mueven clases dentro de `src/`, regenerar el autoload PSR-4 con:
   >
   > ```bash
   > composer dump-autoload
   > ```

2. Copiar `.env.example` a `.env` en la raíz del proyecto y completar las credenciales:

   ```env
   APP_TIMEZONE="America/Lima"
   AUTH_SECRET="clave-secreta-de-al-menos-32-caracteres"

   DB_SERVER="SERVIDOR_SQL"
   DB_DATABASE="NOMBRE_BD"
   DB_USERNAME="usuario"
   DB_PASSWORD="password"

   SISTEMAS_MAIL_HOST="smtp.ejemplo.com"
   SISTEMAS_MAIL_PORT="587"
   SISTEMAS_MAIL_USERNAME="notificaciones@ejemplo.com"
   SISTEMAS_MAIL_PASSWORD="password-smtp"
   SISTEMAS_MAIL_FROM="notificaciones@ejemplo.com"
   SISTEMAS_MAIL_FROM_NAME="Alertas de Stock"
   SISTEMAS_MAIL_DESTINO_001="correo1@ejemplo.com,correo2@ejemplo.com"
   SISTEMAS_MAIL_DESTINO_003="correo3@ejemplo.com"
   ```

3. Apuntar el servidor web a `public/` (con `mod_rewrite` habilitado en Apache para las URLs limpias definidas en `public/.htaccess`) e ingresar desde el navegador.

## Ejecución del proceso de alertas

```bash
# Todos los almacenes configurados
php bin/procesar_alertas.php

# Solo un almacén específico
php bin/procesar_alertas.php --almacen=001

# Salida en formato JSON
php bin/procesar_alertas.php --json --almacen=003
```

En Windows se puede programar la ejecución periódica con el Programador de Tareas usando `bin/ejecutar_alertas.bat`. Los registros se guardan automáticamente en `logs/<base_de_datos>/<almacen>/<YYYY-MM>/`.
