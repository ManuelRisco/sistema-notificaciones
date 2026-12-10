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

- PHP **8.2+** con extensión `sqlsrv` (`ext-sqlsrv`)
- SQL Server (driver ODBC para PHP)
- Composer
- Servidor web Apache (XAMPP / IIS) para el panel `public/`

## Estructura del proyecto

```text
sistema-notificaciones/
├── bin/
│   ├── procesar_alertas.php      # Proceso CLI (cron / Programador de tareas)
│   └── ejecutar_alertas.bat      # Lanzador para Windows Task Scheduler
├── config/
│   ├── almacenes.php             # Catálogo de almacenes y modos de monitoreo
│   ├── bootstrap.php             # Autoload PSR-4 y carga de .env
│   └── database.php              # Conexión SQL Server (sqlsrv)
├── public/
│   ├── index.php                 # Tablero principal
│   ├── core/                     # Seguridad, CSRF y autenticación (protegido)
│   ├── auth/                     # Login, logout y selección de almacén
│   ├── stock/                    # Formularios crear / editar
│   ├── api/                      # Endpoints JSON y descarga de Excel
│   ├── includes/                 # Parciales HTML reutilizables (protegido)
│   ├── css/                      # Hojas de estilo modulares
│   │   ├── core/                 # estilos.css y modales.css (base modo claro)
│   │   ├── auth/                 # login.css y almacenes.css
│   │   ├── index/                # index.css
│   │   └── dark/                 # Modo oscuro independiente (dark-base, dark-modales, dark-auth, dark-index)
│   ├── img/                      # Logotipos (modo claro y oscuro)
│   └── js/                       # Scripts modulares por vista
│       ├── core/                 # comun.js y desglose.js (utilidades compartidas)
│       ├── auth/                 # login.js
│       ├── stock/                # catalogo-modal.js y formulario-articulo.js
│       ├── index/                # index.js, index-grupos.js e index-desglose.js
│       └── vendor/               # sweetalert2.all.min.js
└── src/                          # Backend modular en capas
    ├── Shared/Repository/        # BaseSqlRepository
    ├── Auth/Repository/          # AuthRepository
    ├── Stock/                    # StockRepository (+ Traits) y Services
    ├── Email/                    # EmailService y EmailTemplateBuilder
    └── Excel/Service/            # ExcelExportService (PhpSpreadsheet)
```

## Instalación

1. Clonar el repositorio e instalar dependencias:

   ```bash
   composer install
   ```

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
