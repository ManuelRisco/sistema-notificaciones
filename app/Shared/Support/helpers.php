<?php

declare(strict_types=1);

/**
 * Helpers globales de dominio (almacenes, formateo, validación y vistas) para Laravel.
 */

if (!function_exists('obtenerVariableEntorno')) {
    /**
     * Lee una variable de entorno del archivo .env.
     * - Si $recortarODefault es bool (por defecto true): lanza RuntimeException si falta o está vacía,
     *   y aplica trim() solo cuando es true (preservando espacios exactos en contraseñas si es false).
     * - Si $recortarODefault es string: devuelve ese valor por defecto cuando no existe.
     */
    function obtenerVariableEntorno(string $clave, bool|string $recortarODefault = true): string
    {
        $val = env($clave);
        if ($val === null || $val === false) {
            $val = $_ENV[$clave] ?? $_SERVER[$clave] ?? getenv($clave);
        }

        if (is_string($recortarODefault)) {
            if ($val === false || $val === null) {
                return $recortarODefault;
            }
            return trim((string) $val);
        }

        if ($val === false || $val === null) {
            throw new RuntimeException("Falta configurar la variable {$clave} en el archivo .env.");
        }

        $texto = (string) $val;
        if ($recortarODefault) {
            $texto = trim($texto);
        }

        if ($texto === '') {
            throw new RuntimeException("La variable {$clave} en el archivo .env no puede estar vacía.");
        }

        return $texto;
    }
}

if (!function_exists('validarNombreBaseDatos')) {
    function validarNombreBaseDatos(mixed $db): string
    {
        if (!is_string($db) || trim($db) === '') {
            throw new RuntimeException('Falta configurar la variable DB_DATABASE en el archivo .env.');
        }

        $limpia = trim($db);
        if (!preg_match('/\A[A-Za-z0-9_]+\z/', $limpia)) {
            throw new RuntimeException(
                "El nombre de la base de datos '{$limpia}' configurado en DB_DATABASE contiene caracteres no permitidos."
            );
        }

        return $limpia;
    }
}

if (!function_exists('getDatabaseName')) {
    function getDatabaseName(): string
    {
        return validarNombreBaseDatos((string) config('database.connections.sqlsrv.database', env('DB_DATABASE', '')));
    }
}

if (!function_exists('getAlmacenesSoportados')) {
    function getAlmacenesSoportados(): array
    {
        $cfg = config('almacenes.soportados');
        if (is_array($cfg) && !empty($cfg)) {
            return $cfg;
        }
        return [
            '003' => [
                'codigo' => '003',
                'modo_monitoreo' => 'articulo',
                'almacenes_consulta' => ['003'],
                'almacenes_nombres' => ['003' => 'Tintas, Solventes y Adhesivos'],
                'nombre' => 'Tintas y Solventes',
                'nombre_erp' => 'ALMACEN TINTAS SOLVENTES Y ADHESIVOS',
            ],
            '001' => [
                'codigo' => '001',
                'modo_monitoreo' => 'categoria',
                'almacenes_consulta' => ['001', '208', '209'],
                'almacenes_nombres' => [
                    '001' => 'Almacén Verde MP',
                    '208' => 'Depósito Temporal Callao',
                    '209' => 'Almacén Nuevo',
                ],
                'nombre' => 'Materia Prima',
                'nombre_erp' => 'ALMACEN VERDE MP | DEPOSITO TEMPORAL CALLAO | ALMACEN NUEVO',
            ],
        ];
    }
}

if (!function_exists('getModoMonitoreoAlmacen')) {
    function getModoMonitoreoAlmacen(string $almCodigo): string
    {
        $alms = getAlmacenesSoportados();
        $modo = $alms[trim($almCodigo)]['modo_monitoreo'] ?? 'articulo';
        return $modo === 'categoria' ? 'categoria' : 'articulo';
    }
}

if (!function_exists('esMonitoreoPorCategoria')) {
    function esMonitoreoPorCategoria(string $almCodigo): bool
    {
        return getModoMonitoreoAlmacen($almCodigo) === 'categoria';
    }
}

if (!function_exists('getAlmacenesConsulta')) {
    /** @return string[] */
    function getAlmacenesConsulta(string $almCodigo): array
    {
        $codigo = trim($almCodigo);
        if ($codigo === '') {
            return [];
        }

        $alms = getAlmacenesSoportados();
        if (isset($alms[$codigo]['almacenes_consulta']) && is_array($alms[$codigo]['almacenes_consulta'])) {
            $codigos = array_values(array_unique(array_filter(
                array_map(static fn(mixed $c): string => trim((string) $c), $alms[$codigo]['almacenes_consulta']),
                static fn(string $c): bool => $c !== ''
            )));
            if (!empty($codigos)) {
                return $codigos;
            }
        }

        return [$codigo];
    }
}

if (!function_exists('getEtiquetaAlmacenes')) {
    function getEtiquetaAlmacenes(string $almCodigo): string
    {
        $codigos = getAlmacenesConsulta($almCodigo);
        return !empty($codigos) ? implode(', ', $codigos) : trim($almCodigo);
    }
}

if (!function_exists('getNombresAlmacenesConsulta')) {
    /** @return array<string, string> */
    function getNombresAlmacenesConsulta(string $almCodigo): array
    {
        $codigo = trim($almCodigo);
        $alms = getAlmacenesSoportados();
        $nombresConfig = (isset($alms[$codigo]['almacenes_nombres']) && is_array($alms[$codigo]['almacenes_nombres']))
            ? $alms[$codigo]['almacenes_nombres']
            : [];

        $mapa = [];
        foreach (getAlmacenesConsulta($codigo) as $cod) {
            $nombre = isset($nombresConfig[$cod]) ? trim((string) $nombresConfig[$cod]) : '';
            $mapa[$cod] = $nombre !== '' ? $nombre : "Almacén {$cod}";
        }

        return $mapa;
    }
}

if (!function_exists('esAlmacenCompuesto')) {
    function esAlmacenCompuesto(string $almCodigo): bool
    {
        return count(getAlmacenesConsulta($almCodigo)) > 1;
    }
}

if (!function_exists('getNombreAlmacen')) {
    function getNombreAlmacen(string $almCodigo): string
    {
        $codigo = trim($almCodigo);
        $alms = getAlmacenesSoportados();
        return isset($alms[$codigo]) ? (string) $alms[$codigo]['nombre'] : "Almacén {$codigo}";
    }
}

if (!function_exists('esAlmacenSoportado')) {
    function esAlmacenSoportado(string $almCodigo): bool
    {
        return isset(getAlmacenesSoportados()[trim($almCodigo)]);
    }
}

if (!function_exists('getEmpresaDefecto')) {
    function getEmpresaDefecto(): string
    {
        return (string) config('almacenes.empresa_defecto', '001');
    }
}

if (!function_exists('h')) {
    function h(mixed $valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('prefijoPublic')) {
    function prefijoPublic(): string
    {
        $base = rtrim((string) url('/'), '/');
        $path = (string) (parse_url($base, PHP_URL_PATH) ?: '');
        return $path === '' ? '/' : rtrim($path, '/') . '/';
    }
}

if (!function_exists('urlPublic')) {
    function urlPublic(string $rutaRelativa = ''): string
    {
        $limpia = ltrim($rutaRelativa, '/');
        if ($limpia === '') {
            return prefijoPublic();
        }
        return prefijoPublic() . $limpia;
    }
}

if (!function_exists('assetUrl')) {
    function assetUrl(string $rutaRelativa): string
    {
        $rutaLimpia = ltrim($rutaRelativa, '/');
        $rutaFisica = public_path(str_replace('/', DIRECTORY_SEPARATOR, $rutaLimpia));
        $version = is_file($rutaFisica) ? (string) filemtime($rutaFisica) : (string) time();
        return urlPublic($rutaLimpia) . '?v=' . $version;
    }
}

if (!function_exists('generarTokenCsrf')) {
    function generarTokenCsrf(): string
    {
        return (string) csrf_token();
    }
}

if (!function_exists('formatearStockCantidad')) {
    function formatearStockCantidad(?float $stock, string $unidadMedida, int $decimales = 0): string
    {
        $unidad = trim($unidadMedida);
        $numero = $stock !== null
            ? number_format($stock, $decimales, '.', ',')
            : number_format(0.0, $decimales, '.', ',');

        return trim($numero . ($unidad !== '' ? ' ' . $unidad : ''));
    }
}

if (!function_exists('formatearCostoDolar')) {
    function formatearCostoDolar(?float $costo, string $vacio = '—'): string
    {
        if ($costo === null || $costo <= 0.0) {
            return $vacio;
        }
        return '$' . number_format($costo, 3, '.', ',');
    }
}

if (!function_exists('normalizarStock')) {
    function normalizarStock(mixed $valor): string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return '0';
        }
        if (is_numeric($valor)) {
            return (string) max(0, (int) round((float) $valor));
        }
        $partes = explode('.', $valor, 2);
        $entero = ltrim($partes[0], '0');
        return $entero === '' ? '0' : $entero;
    }
}

if (!function_exists('formatearStockPorAlmacenJson')) {
    function formatearStockPorAlmacenJson(
        array $art,
        array $almacenesConsulta,
        string $ume,
        bool $incluirAcumuladores = true
    ): array {
        $out = [];
        foreach ($almacenesConsulta as $codAlm) {
            $valorAlm = (float) ($art['stock_por_almacen'][$codAlm] ?? 0.0);
            $costoAlmRaw = $art['costo_dolar_por_almacen'][$codAlm] ?? null;
            $costoAlmVal = ($costoAlmRaw !== null) ? (float) $costoAlmRaw : null;
            $entrada = [
                'valor' => $valorAlm,
                'formateado' => formatearStockCantidad($valorAlm, $ume),
                'costo_dolar' => $costoAlmVal,
                'costo_dolar_formateado' => formatearCostoDolar($costoAlmVal, '-'),
            ];
            if ($incluirAcumuladores) {
                $entrada['costo_dolar_suma'] = (float) ($art['costo_dolar_suma_por_almacen'][$codAlm] ?? 0.0);
                $entrada['costo_dolar_cnt'] = (int) ($art['costo_dolar_cnt_por_almacen'][$codAlm] ?? 0);
            }
            $out[$codAlm] = $entrada;
        }
        return $out;
    }
}

if (!function_exists('decodificarSalidaProcesoAlertas')) {
    function decodificarSalidaProcesoAlertas(string $salida): ?array
    {
        $recortada = trim($salida);
        if ($recortada === '') {
            return null;
        }
        $decodificado = json_decode($recortada, true);
        if (is_array($decodificado) && array_key_exists('exito', $decodificado)) {
            return $decodificado;
        }
        foreach (array_reverse(explode("\n", $recortada)) as $linea) {
            $linea = trim($linea);
            if ($linea !== '' && str_starts_with($linea, '{')) {
                $cand = json_decode($linea, true);
                if (is_array($cand) && array_key_exists('exito', $cand)) {
                    return $cand;
                }
            }
        }
        return null;
    }
}

if (!function_exists('resolverAlmacenOperacionPost')) {
    function resolverAlmacenOperacionPost(
        ?string $almacenParam,
        string $almActivo,
        bool $esAdminGlobal,
        string $mensajeNoAutorizado
    ): string {
        $paramLimpio = ($almacenParam !== null && trim($almacenParam) !== '')
            ? trim($almacenParam)
            : null;

        if (!$esAdminGlobal) {
            if ($paramLimpio !== null && $paramLimpio !== $almActivo) {
                throw new RuntimeException($mensajeNoAutorizado);
            }
            return $almActivo;
        }

        if ($paramLimpio !== null) {
            if (!esAlmacenSoportado($paramLimpio)) {
                throw new RuntimeException('Almacén especificado no válido.');
            }
            return $paramLimpio;
        }

        return $almActivo;
    }
}

if (!function_exists('leerFiltrosYOrdenListado')) {
    /** @return array{filtros: array<string, string>, orden: string} */
    function leerFiltrosYOrdenListado(array $origen, bool $esPorCategoria, bool $filtrarPorModo = true): array
    {
        $filtroDisponible = isset($origen['disponible']) && in_array((string) $origen['disponible'], ['0', '1'], true)
            ? (string) $origen['disponible']
            : '';
        $filtroStock = isset($origen['stock']) && in_array((string) $origen['stock'], ['0', '1'], true)
            ? (string) $origen['stock']
            : '';
        $filtroCorreo = isset($origen['correo']) && in_array((string) $origen['correo'], ['0', '1'], true)
            ? (string) $origen['correo']
            : '';
        $filtroCatalogo = isset($origen['catalogo']) && $origen['catalogo'] === 'no_encontrado'
            ? 'no_encontrado'
            : '';

        $permitirCat = !$filtrarPorModo || $esPorCategoria;
        $permitirArt = !$filtrarPorModo || !$esPorCategoria;

        $filtroGrupoRaw = ($permitirCat && isset($origen['grupo'])) ? trim((string) $origen['grupo']) : '';
        $filtroGrupo = (
            in_array($filtroGrupoRaw, ['sin_grupo', 'solo_grupos'], true)
            || ($filtroGrupoRaw !== '' && ctype_digit($filtroGrupoRaw) && (int) $filtroGrupoRaw > 0)
        ) ? $filtroGrupoRaw : '';

        $filtroPendientes = ($permitirCat && isset($origen['pendientes']) && (string) $origen['pendientes'] === '1')
            ? '1'
            : '';
        $filtroCategoria = ($permitirArt && isset($origen['categoria'])) ? trim((string) $origen['categoria']) : '';
        $filtroFamilia = ($permitirArt && isset($origen['familia'])) ? trim((string) $origen['familia']) : '';
        $filtroTfa = ($permitirArt && isset($origen['tfa'])) ? trim((string) $origen['tfa']) : '';

        $ordenesValidos = $permitirCat
            ? ['stock_desc', 'stock_asc', 'minimo_desc', 'minimo_asc', 'costo_desc', 'costo_asc']
            : ['stock_desc', 'stock_asc', 'minimo_desc', 'minimo_asc'];
        $orden = isset($origen['orden']) && in_array((string) $origen['orden'], $ordenesValidos, true)
            ? (string) $origen['orden']
            : '';

        $busqueda = substr(trim((string) ($origen['q'] ?? '')), 0, 50);

        return [
            'filtros' => [
                'disponible' => $filtroDisponible,
                'catalogo' => $filtroCatalogo,
                'stock' => $filtroStock,
                'correo' => $filtroCorreo,
                'grupo' => $filtroGrupo,
                'pendientes' => $filtroPendientes,
                'categoria' => $filtroCategoria,
                'familia' => $filtroFamilia,
                'tfa' => $filtroTfa,
                'busqueda' => $busqueda,
            ],
            'orden' => $orden,
        ];
    }
}

if (!function_exists('parsearSeleccionArticulosPost')) {
    /** @return array<int, array{lin_codigo: string, art_codigo: string, estado: string}> */
    function parsearSeleccionArticulosPost(string $jsonRaw, string $linCodigo): array
    {
        $selDec = json_decode($jsonRaw, true);
        if (!is_array($selDec) || empty($selDec)) {
            return [];
        }

        $items = [];
        foreach ($selDec as $itSel) {
            if (!is_array($itSel)) {
                continue;
            }
            $codArt = trim((string) ($itSel['art_codigo'] ?? ''));
            $estArt = strtoupper(trim((string) ($itSel['estado'] ?? '')));
            if ($codArt !== '' && in_array($estArt, ['ACTIVO', 'EXCLUIDO'], true)) {
                $items[] = [
                    'lin_codigo' => $linCodigo,
                    'art_codigo' => $codArt,
                    'estado' => $estArt,
                ];
            }
        }
        return $items;
    }
}

if (!function_exists('validarCamposConfiguracionPost')) {
    function validarCamposConfiguracionPost(
        string $artCodigo,
        string $stockMinimo,
        bool $esPorCategoria,
        bool $permitirStockVacio = false
    ): void {
        if ($artCodigo === '' || (!$permitirStockVacio && $stockMinimo === '')) {
            throw new RuntimeException(
                $esPorCategoria
                    ? 'El código de categoría y el stock mínimo son obligatorios.'
                    : 'El código de artículo y el stock mínimo son obligatorios.'
            );
        }

        $maxLen = $esPorCategoria ? 3 : 30;
        if (strlen($artCodigo) > $maxLen) {
            throw new RuntimeException(
                $esPorCategoria
                    ? 'El código de categoría admite máximo 3 caracteres.'
                    : 'El código del artículo admite máximo 30 caracteres.'
            );
        }

        if (!$permitirStockVacio && !preg_match('/^\d{1,9}$/D', $stockMinimo)) {
            throw new RuntimeException('El stock mínimo debe ser un número entero positivo o cero.');
        }
    }
}

if (!function_exists('aplicarModoOscuro')) {
    function aplicarModoOscuro(): bool
    {
        return isset($_COOKIE['dark_mode']) && $_COOKIE['dark_mode'] === 'true';
    }
}

if (!function_exists('usuarioEsAdministradorGlobal')) {
    function usuarioEsAdministradorGlobal(mixed $usuario = null): bool
    {
        if ($usuario === null) {
            $usuario = auth()->user();
        }
        if ($usuario === null) {
            return false;
        }
        $arr = is_array($usuario) ? $usuario : (method_exists($usuario, 'toArray') ? $usuario->toArray() : []);
        $usrCodigo = strtoupper(trim((string) ($arr['usr_codigo'] ?? '')));
        $pusCodigo = strtoupper(trim((string) ($arr['pus_codigo'] ?? '')));
        return $usrCodigo === 'ADMINISTRA' || in_array($pusCodigo, ['SISTEMAS', 'ADMINISTRACION'], true);
    }
}
