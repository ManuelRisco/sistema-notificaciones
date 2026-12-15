# Sistema de Notificaciones de Stock (Laravel 12)

Aplicación web, API REST y proceso CLI en **Laravel 12 (PHP 8.2+)** conectado a **SQL Server (`pdo_sqlsrv`)** para monitorear existencias físicas frente a umbrales de stock mínimo, enviar alertas automáticas por correo electrónico y exportar reportes a Excel.

## Funcionalidades principales

- **Acceso, módulos y seguridad de rutas (Laravel Auth ERP)**:
  - Proveedor de autenticación personalizado (`ErpUserProvider` + `ErpUser`) validado contra el ERP (`adm_usuario` con `usr_codigo` y `usr_clave` en CP1252), redirigiendo a **Listado de Módulos** (`/modulos`).
  - La tarjeta **Lista de Almacenes** (`/almacenes`) solo se muestra si el usuario tiene almacenes autorizados en `log_almusr` (Materia Prima `001` y/o Tintas y Solventes `003`).
  - Todas las rutas web y la API REST (`/api/*` con verbos `GET`, `POST`, `PUT`, `PATCH`) validan sesión, permisos de almacén en tiempo real (`EnsureAlmacenAuthorized`) y token CSRF; los accesos sin permiso responden **HTTP 403** y las rutas inexistentes devuelven **404** (Blade o JSON en API/AJAX).
- **Monitoreo por almacén y modo de evaluación**:
  - **Tintas y Solventes (`003`)**: seguimiento por artículo individual.
  - **Materia Prima (`001`)**: seguimiento consolidado de almacenes (`001`, `208`, `209`) por categoría (`mae_linea`) y grupos de categorías, con cálculo de **Prom. Costo (USD)** y detección/revisión de artículos nuevos.
- **Alertas automáticas por correo**: envío vía SMTP con PHPMailer, control de banderas (`band_stock`, `band_correo`) para evitar duplicados, candado de concurrencia (`flock`), avisos de artículos nuevos pendientes (mostrando `-` cuando el stock es `0`) y comando nativo `php artisan alertas:procesar`.
- **Tablero web Blade y modales integrados**: URLs limpias (`/`, `/login`, `/modulos`, `/almacenes`, `/logout`), búsqueda, filtros y paginación AJAX en BD, modo claro/oscuro, vista de tabla en escritorio separada de la vista responsiva en tarjetas expandibles (con menú de 3 puntos y filtros móviles), y flujo completo en modales (crear/editar configuraciones, grupos, catálogo paginado, desgloses con `Solo con stock` activado por defecto y revisión de pendientes).
- **Exportación a Excel (`.xlsx`)**: reportes con formato usando PhpSpreadsheet; en Materia Prima incluye hoja resumen (`Art. con stock` y `Art. sin stock`) más las hojas **`Detalle (Con stock)`**, **`Detalle (Todos)`** y **`Artículos Pendientes`**.

## Requisitos y configuración de `php.ini`

- **PHP 8.2+** con **Composer**
- **SQL Server** + Driver ODBC de Microsoft para SQL Server
- **Servidor web Apache** (XAMPP / IIS) apuntando a `public/` con `mod_rewrite` habilitado

### Extensiones que deben estar activadas en `php.ini`

En `C:\xampp\php\php.ini` (en XAMPP), asegúrate de quitar el `;` al inicio de estas líneas (y reiniciar Apache tras guardar):

```ini
extension=pdo_sqlsrv      ; Conexión PDO a SQL Server (requerida por Laravel 12)
extension=gd              ; Requerida por PhpSpreadsheet para exportar Excel (.xlsx)
extension=zip             ; Requerida por PhpSpreadsheet y Composer (paquetes .xlsx/.zip)
extension=mbstring        ; Manejo de texto UTF-8 (tildes, eñes, nombres de artículos)
extension=openssl         ; Conexiones seguras SMTP/TLS (PHPMailer), cifrado Laravel y HTTPS
extension=curl            ; Descarga de dependencias en Composer
extension=fileinfo        ; Detección de tipos de archivo en PhpSpreadsheet y Laravel
```

Verifica desde terminal que quedaron activas con:

```bash
php -m
```

## Estructura del proyecto

```text
sistema-notificaciones/
├── app/
│   ├── Console/Commands/
│   │   └── ProcesarAlertasStockCommand.php            # Comando Artisan `alertas:procesar`
│   ├── Http/Middleware/
│   │   └── EnsureAlmacenAuthorized.php                # Validación en tiempo real contra log_almusr y modo categoría
│   ├── Providers/
│   │   └── AppServiceProvider.php                     # Registro del proveedor de autenticación `erp`
│   ├── Shared/
│   │   ├── Repositories/
│   │   │   └── BaseSqlRepository.php                  # Consultas SQL Server parametrizadas vía PDO (pdo_sqlsrv) y transacciones
│   │   └── Support/
│   │       └── helpers.php                            # Helpers de dominio, almacenes, formato, URLs, filtros y validaciones
│   └── Modules/
│       ├── Auth/
│       │   ├── Controllers/
│       │   │   ├── WebAuthController.php              # /login, /logout, /modulos, /almacenes
│       │   │   └── ApiAuthController.php              # GET /api/auth/me y GET /api/auth/modulos
│       │   ├── Models/ErpUser.php                     # Authenticatable sobre adm_usuario (sin Eloquent)
│       │   ├── Providers/ErpUserProvider.php          # UserProvider personalizado (clave CP1252)
│       │   ├── Services/AuthService.php               # Resolución de almacenes autorizados y módulos
│       │   └── Repositories/AuthRepository.php        # Consultas SQL a adm_usuario y log_almusr
│       ├── Almacenes/
│       │   ├── Controllers/
│       │   │   ├── TableroController.php              # GET / (Blade + ?ajax=1 JSON)
│       │   │   ├── ConfiguracionController.php        # GET/POST/PUT/PATCH /api/almacenes/configuraciones
│       │   │   ├── CatalogoController.php             # GET /api/almacenes/catalogo y desgloses
│       │   │   ├── GrupoController.php                # GET/POST/PUT/PATCH /api/almacenes/grupos
│       │   │   ├── CategoriaArticuloController.php    # GET/PATCH/PUT /api/almacenes/pendientes
│       │   │   └── OperacionController.php            # POST alertas/ejecutar y reportes/excel
│       │   ├── Services/
│       │   │   ├── ConfiguracionService.php           # Reglas de negocio CRUD de configuraciones
│       │   │   ├── CatalogoService.php                # Catálogo maestro y desglose por categoría o grupo
│       │   │   ├── GrupoService.php                   # Reglas de grupos de categorías (Materia Prima)
│       │   │   ├── CategoriaArticuloService.php       # Gestión de artículos pendientes y selección
│       │   │   ├── AlertaRunnerService.php            # Mutex flock, ejecución de alertas y logs jerárquicos
│       │   │   ├── OperacionAlmacenService.php        # Revisión manual y exportación Excel
│       │   │   ├── StockAlertService.php              # Evaluación de umbrales y banderas
│       │   │   ├── StockNotificationService.php       # Orquestación de notificaciones agrupadas
│       │   │   ├── EmailService.php                   # Envío SMTP con PHPMailer
│       │   │   └── ExcelExportService.php             # Generación de reportes .xlsx (PhpSpreadsheet)
│       │   ├── Templates/EmailTemplateBuilder.php     # Plantillas HTML y texto plano de correos
│       │   ├── View/
│       │   │   ├── componentes_index.php              # Tabla de escritorio, badges, filtros y paginación
│       │   │   └── tarjetas_index.php                 # Barra de filtros móviles y tarjetas expandibles
│       │   └── Repositories/
│       │       ├── StockRepository.php                # Repositorio principal de stock (PDO)
│       │       └── Traits/                            # 7 traits SQL especializados (CTEs, listado, catálogo, CRUD, grupos, pendientes, alertas)
│       └── Contabilidad/                              # Paquete base preparado para el próximo módulo
│           └── CuentasPorPagar/
│               ├── Controllers/
│               ├── Services/
│               └── Repositories/
├── bin/
│   ├── procesar_alertas.php                           # Wrapper CLI retrocompatible (delega en `alertas:procesar`)
│   └── ejecutar_alertas.bat                           # Lanzador para el Programador de Tareas de Windows
├── bootstrap/app.php                                  # Configuración de rutas, middlewares y respuestas JSON API
├── config/
│   ├── almacenes.php                                  # Catálogo de almacenes y modos de monitoreo
│   ├── auth.php                                       # Guard de sesión + provider `erp`
│   └── database.php                                   # Conexión por defecto `sqlsrv` (PDO)
├── resources/views/
│   ├── layouts/app.blade.php                          # Layout base HTML (CSS, JS, modo oscuro, CSRF)
│   ├── partials/                                      # Encabezado corporativo, KPIs resumen, botón modo oscuro
│   ├── auth/                                          # login.blade.php, modulos.blade.php, almacenes.blade.php
│   ├── almacenes/index.blade.php                      # Tablero principal de monitoreo
│   └── errors/                                        # 403.blade.php y 404.blade.php personalizados
├── routes/
│   ├── web.php                                        # Rutas web (/login, /logout, /modulos, /almacenes, /)
│   ├── api.php                                        # API REST completa (/api/auth/*, /api/almacenes/*)
│   └── console.php                                    # Programación Laravel Schedule (`alertas:procesar`)
└── public/
    ├── .htaccess                                      # Front Controller de Laravel (`/sistema-notificaciones/`)
    ├── index.php                                      # Punto de entrada oficial de Laravel 12
    ├── css/                                           # Hojas de estilo modulares (core, auth, index, dark, responsive)
    ├── js/                                            # Scripts modulares (core, auth, index, vendor)
    └── img/                                           # Logos corporativos e íconos
```

## Instalación y despliegue

1. Clonar el repositorio e instalar dependencias:

   ```bash
   composer install
   ```

   En servidor de producción:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

2. Copiar `.env.example` a `.env`, completar credenciales de SQL Server y SMTP, y generar la clave de aplicación de Laravel:

   ```bash
   php artisan key:generate
   ```

   > **Importante sobre la BD del ERP:** Mantener `SESSION_DRIVER=file`, `CACHE_STORE=file` y `QUEUE_CONNECTION=sync` en `.env`. **No ejecutar `php artisan migrate`** contra la base de datos del ERP (`ERPTECNOFILM`), ya que el sistema consume directamente las tablas existentes mediante PDO.

3. En producción, cachear configuración y vistas tras cada despliegue (`git pull`):

   ```bash
   php artisan config:cache
   php artisan view:cache
   php artisan event:cache
   ```

   > **Nota sobre subcarpeta (`/sistema-notificaciones/`):** No ejecutar `php artisan route:cache` ni `php artisan optimize` cuando el proyecto se sirve bajo un alias de subcarpeta en Apache, ya que el caché de rutas compiladas recorta la barra final y puede producir `405 Method Not Allowed` en la raíz `/`. Si se ejecutó por error, limpiarlo con `php artisan route:clear`.

4. Apuntar Apache a `public/` (con `mod_rewrite` habilitado) e ingresar desde el navegador.

## Ejecución del proceso de alertas

```bash
# Comando nativo de Laravel Artisan (todos los almacenes)
php artisan alertas:procesar

# Simulación (sin modificar BD ni enviar correos)
php artisan alertas:procesar --simular

# Solo un almacén específico en formato JSON
php artisan alertas:procesar --almacen=001 --json

# Wrapper retrocompatible (usado por bin/ejecutar_alertas.bat)
php bin/procesar_alertas.php
```

Los registros diarios se guardan automáticamente en `logs/<base_de_datos>/<almacen>/<YYYY-MM>/procesamiento_<YYYY-MM-DD>.log`.
