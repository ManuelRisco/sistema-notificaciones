# Sistema de Notificaciones de Stock

Aplicación web y proceso CLI en **PHP 8.2+** conectado a **SQL Server** para monitorear existencias físicas frente a umbrales de stock mínimo, enviar alertas automáticas por correo electrónico y exportar reportes a Excel.

## Funcionalidades principales

- **Monitoreo por almacén y modo de evaluación:**
  - **Tintas y Solventes (`003`)**: seguimiento por artículo individual.
  - **Materia Prima (`001`)**: seguimiento consolidado de almacenes (`001`, `208`, `209`) por categoría (`mae_linea`) y grupos de categorías, con cálculo de **Prom. Costo (USD)** y detección/revisión de artículos nuevos.
- **Alertas automáticas por correo**: envío vía SMTP con PHPMailer, control de banderas (`band_stock`, `band_correo`) para evitar duplicados y bloqueo de concurrencia (`flock`).
- **Tablero web**: autenticación con permisos de almacén del ERP, búsqueda, filtros y paginación en BD, modo claro/oscuro, gestión de grupos y revisión manual.
- **Exportación a Excel (`.xlsx`)**: generación de reportes con formato y desglose usando PhpSpreadsheet.

## Requisitos

- PHP **8.2+** con extensiones habilitadas: `sqlsrv` (`ext-sqlsrv`), `zip`, `gd`, `mbstring` y `xml` (requeridas para SQL Server y PhpSpreadsheet)
- SQL Server (driver ODBC para PHP)
- Composer
- Servidor web Apache (XAMPP / IIS) para el panel `public/`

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
│   ├── .htaccess                              # URLs limpias (/login, /logout, /almacenes, /) y protección interna
│   ├── index.php                              # Tablero principal (incluye modales de crear/editar)
│   ├── core/                                  # Seguridad y middleware web (protegido con .htaccess)
│   │   ├── .htaccess
│   │   ├── seguridad.php                      # Sesión, CSRF, rutas/assets y helpers de filtros
│   │   └── autenticacion.php                  # Login y permisos por almacén
│   ├── auth/                                  # Flujo de acceso y selección de almacén
│   │   ├── login.php
│   │   ├── logout.php
│   │   └── seleccionar_almacen.php
│   ├── api/                                   # Endpoints JSON / POST y descarga Excel
│   │   ├── cambiar_estado.php
│   │   ├── consultar_articulo.php
│   │   ├── ejecutar_manual.php
│   │   ├── exportar_excel.php
│   │   ├── gestionar_articulos_categoria.php
│   │   ├── gestionar_configuracion.php
│   │   └── gestionar_grupos.php
│   ├── includes/                              # Parciales HTML compartidos (protegido con .htaccess)
│   │   ├── .htaccess
│   │   ├── componentes_index.php
│   │   ├── encabezado_usuario.php
│   │   ├── error_autorizacion.php
│   │   ├── layout_head.php
│   │   └── tarjetas_resumen.php
│   ├── css/                                   # Hojas de estilo modulares
│   │   ├── core/
│   │   │   ├── estilos.css                    # Variables, tipografía, encabezado, botones y formularios
│   │   │   └── modales.css                    # SweetAlert2, catálogo, desgloses y pendientes
│   │   ├── auth/
│   │   │   ├── login.css
│   │   │   └── almacenes.css
│   │   ├── index/
│   │   │   └── index.css                      # Tablero principal, tabla y modales de grupo
│   │   ├── dark/                              # Modo oscuro
│   │   │   ├── dark-base.css
│   │   │   ├── dark-modales.css
│   │   │   ├── dark-auth.css
│   │   │   └── dark-index.css
│   │   └── responsive/                        # Media queries
│   │       ├── responsive-base.css
│   │       ├── responsive-auth.css
│   │       └── responsive-index.css
│   ├── img/                                   # Recursos gráficos
│   │   ├── tecnofilm.png
│   │   ├── tecnofilm_dark.png
│   │   └── repetir.png
│   └── js/                                    # Scripts modulares por vista
│       ├── core/
│       │   ├── comun.js                       # appUrl, modo oscuro, fetchJson, SweetAlert y formateo
│       │   └── desglose.js                    # Componente reutilizable de desglose de artículos
│       ├── auth/
│       │   └── login.js
│       ├── index/
│       │   ├── index.js
│       │   ├── index-config-modal.js          # Modal unificado de crear y editar configuraciones
│       │   ├── index-grupos.js
│       │   └── index-desglose.js
│       └── vendor/
│           └── sweetalert2.all.min.js
└── src/                                       # Backend modular en capas
    ├── Shared/
    │   └── Repository/
    │       └── BaseSqlRepository.php          # Helpers base de consultas SQL Server
    ├── Auth/
    │   └── Repository/
    │       └── AuthRepository.php             # Usuarios, contraseñas y permisos de almacén
    ├── Stock/
    │   ├── Repository/
    │   │   ├── StockRepository.php            # Repositorio principal de stock
    │   │   └── Traits/
    │   │       ├── StockSqlBaseTrait.php      # CTEs base de stock real y Prom. Costo
    │   │       ├── StockListadoTrait.php      # Listado, totales y paginación del tablero
    │   │       ├── StockCatalogoTrait.php     # Búsqueda en catálogo maestro y clasificación
    │   │       ├── StockConfigCrudTrait.php   # Crear, editar y activar/desactivar registros
    │   │       ├── StockGrupoTrait.php        # CRUD y asignación de grupos de categorías
    │   │       ├── StockCategoriaArticuloTrait.php  # Control y revisión de artículos por categoría
    │   │       └── StockAlertaTrait.php       # Consultas y actualización de banderas de alerta
    │   └── Service/
    │       ├── StockAlertService.php          # Evaluación de alertas y umbrales de stock mínimo
    │       └── StockNotificationService.php   # Orquestación de alertas y envío de correos
    ├── Email/
    │   ├── Service/
    │   │   └── EmailService.php               # Envío SMTP con PHPMailer
    │   └── Template/
    │       └── EmailTemplateBuilder.php       # Plantillas HTML y texto plano de alertas
    └── Excel/
        └── Service/
            └── ExcelExportService.php         # Generación de reportes .xlsx (PhpSpreadsheet)
```

## Instalación

1. Clonar el repositorio e instalar todas las dependencias definidas en `composer.json` y `composer.lock`:

   ```bash
   composer install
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

3. Apuntar el servidor web a `public/` e ingresar desde el navegador.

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
