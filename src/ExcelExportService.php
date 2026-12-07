<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones;

use DateTimeImmutable;
use DateTimeInterface;
use RuntimeException;
use ZipArchive;

/**
 * Genera archivos Excel nativos (.xlsx / OpenXML SpreadsheetML) sin dependencias externas
 * usando ZipArchive de PHP, con estilos, formatos numéricos, filtros automáticos y
 * cabecera de metadatos (almacén y fecha/hora de exportación).
 */
class ExcelExportService
{
    /** @var array<string, int> Mapa texto => índice en sharedStrings.xml */
    private array $sharedMap = [];

    /** @var string[] Lista ordenada de cadenas únicas */
    private array $sharedList = [];

    /** Total de referencias a sharedStrings */
    private int $sharedTotalRefs = 0;

    /**
     * Genera el contenido binario de un archivo .xlsx con la tabla de monitoreo de stock.
     *
     * @param array<int, array<string, mixed>> $registros Filas devueltas por StockRepository::listarConfiguracion().
     * @param array<string, mixed>             $contexto  Metadatos del reporte:
     *                                                    - alm_codigo (string)
     *                                                    - alm_nombre (string)
     *                                                    - almacenes_consulta (string[])
     *                                                    - base_datos (string)
     *                                                    - usuario (string)
     *                                                    - fecha_exportacion (string, ej. '25/11/2026 14:05:32')
     *
     * @throws RuntimeException Si falla la generación del paquete .xlsx.
     */
    public function generarReporteStock(array $registros, array $contexto): string
    {
        if (empty($registros)) {
            throw new RuntimeException('La tabla está vacía. No hay registros para exportar a Excel.');
        }

        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException(
                'La extensión ZIP de PHP no está habilitada. Es necesaria para generar archivos Excel (.xlsx).'
            );
        }

        $this->sharedMap = [];
        $this->sharedList = [];
        $this->sharedTotalRefs = 0;

        $almCodigo = trim((string) ($contexto['alm_codigo'] ?? ''));
        $almNombre = trim((string) ($contexto['alm_nombre'] ?? 'Almacén'));
        $almacenesConsulta = is_array($contexto['almacenes_consulta'] ?? null)
            ? array_values(array_filter(array_map('strval', $contexto['almacenes_consulta']), static fn(string $v): bool => trim($v) !== ''))
            : ($almCodigo !== '' ? [$almCodigo] : []);
        $almacenesNombres = is_array($contexto['almacenes_nombres'] ?? null)
            ? $contexto['almacenes_nombres']
            : [];
        $modoMonitoreo = trim((string) ($contexto['modo_monitoreo'] ?? 'articulo'));
        $esPorCategoria = ($modoMonitoreo === 'categoria');
        $desglosePorCategoria = is_array($contexto['desglose_por_categoria'] ?? null)
            ? $contexto['desglose_por_categoria']
            : [];
        $articulosPendientes = is_array($contexto['articulos_pendientes'] ?? null)
            ? array_values($contexto['articulos_pendientes'])
            : [];
        $baseDatos = trim((string) ($contexto['base_datos'] ?? ''));
        $usuario = trim((string) ($contexto['usuario'] ?? ''));
        $fechaExportacion = trim((string) ($contexto['fecha_exportacion'] ?? date('d/m/Y H:i:s')));

        $textoAlmacen = $almCodigo !== '' ? "{$almCodigo} - {$almNombre}" : $almNombre;
        if (count($almacenesConsulta) > 1) {
            $etiquetasAlm = array_map(static function (string $cod) use ($almacenesNombres): string {
                $nom = isset($almacenesNombres[$cod]) ? trim((string) $almacenesNombres[$cod]) : '';
                return $nom !== '' ? "{$nom} ({$cod})" : $cod;
            }, $almacenesConsulta);
            $textoAlmacen .= ' (Almacenes monitoreados: ' . implode(', ', $etiquetasAlm) . ')';
        }

        $textoOrigen = implode('  |  ', array_filter([
            $baseDatos !== '' ? "BD: {$baseDatos}" : '',
            $usuario !== '' ? "Usuario: {$usuario}" : '',
        ]));
        if ($textoOrigen === '') {
            $textoOrigen = 'Sistema de Alertas de Stock';
        }

        if ($esPorCategoria) {
            $encabezados = [
                'Grupo',
                'Categoría(s)',
                'Cant. Artículos',
                'Stock físico',
                'Stock mínimo',
                'Unidad',
                'Prom. Costo',
                'Band. stock',
                'Band. correo',
                'Estado',
            ];
            $anchosMin = [1 => 22, 2 => 40, 3 => 16, 4 => 18, 5 => 18, 6 => 10, 7 => 16, 8 => 17, 9 => 20, 10 => 15];
            $anchosMax = [1 => 34, 2 => 64, 3 => 20, 4 => 24, 5 => 24, 6 => 14, 7 => 20, 8 => 24, 9 => 24, 10 => 18];
        } else {
            $encabezados = [
                'Código',
                'Artículo',
                'Categoría',
                'Familia',
                'Tipo familia',
                'Stock físico',
                'Stock mínimo',
                'Unidad',
                'Prom. Costo',
                'Band. stock',
                'Band. correo',
                'Estado',
            ];
            $anchosMin = [1 => 16, 2 => 34, 3 => 18, 4 => 18, 5 => 18, 6 => 18, 7 => 18, 8 => 10, 9 => 16, 10 => 17, 11 => 20, 12 => 15];
            $anchosMax = [1 => 24, 2 => 50, 3 => 30, 4 => 30, 5 => 30, 6 => 24, 7 => 24, 8 => 14, 9 => 20, 10 => 24, 11 => 24, 12 => 18];
        }

        $numColumnas = count($encabezados); // 10 (A..J) en categoría o 12 (A..L) en artículo
        $anchos = $anchosMin;

        foreach ($encabezados as $idx => $tituloCol) {
            $colNum = $idx + 1;
            $anchos[$colNum] = max($anchos[$colNum], mb_strlen($tituloCol, 'UTF-8') + 5);
        }

        $tituloBanner = trim((string) ($contexto['titulo_banner'] ?? ''));
        if ($tituloBanner === '') {
            $tituloBanner = 'REPORTE DE MONITOREO DE STOCK MÍNIMO - ' . mb_strtoupper($almNombre, 'UTF-8');
        }
        $tituloBannerDetalle = trim((string) ($contexto['titulo_banner_detalle'] ?? ''));
        $etiquetaFecha = trim((string) ($contexto['etiqueta_fecha'] ?? ''));
        if ($etiquetaFecha === '') {
            $etiquetaFecha = 'Fecha y hora de exportación:';
        }
        $etiquetaOrigen = trim((string) ($contexto['etiqueta_origen'] ?? ''));
        if ($etiquetaOrigen === '') {
            $etiquetaOrigen = 'Origen / Exportado por:';
        }

        $cabecera = $this->construirCabeceraHoja(
            $tituloBanner,
            $textoAlmacen,
            $fechaExportacion,
            $textoOrigen,
            $encabezados,
            26,
            $etiquetaFecha,
            $etiquetaOrigen
        );
        $ultimaColumna = $cabecera['ultimaColumna'];
        $filasXml = $cabecera['filasXml'];
        $merges = $cabecera['merges'];
        $filaHeader = $cabecera['filaHeader'];
        $filaActual = $cabecera['filaInicioDatos'];

        // Filas 10+: Datos completos de la tabla filtrada
        if (empty($registros)) {
            $mensajeVacio = 'No existen configuraciones que coincidan con los filtros aplicados.';
            $filasXml[] = $this->construirFilaCombinadaTexto($filaActual, 1, $numColumnas, $mensajeVacio, 19, 28);
            $merges[] = "A{$filaActual}:{$ultimaColumna}{$filaActual}";
            $ultimaFila = $filaActual;
        } else {
            foreach ($registros as $idxFila => $registro) {
                $estaDisponible = ((int) ($registro['disponible'] ?? 1) === 1);
                $artEncontrado = !empty($registro['mae_art_codigo']);
                $esPar = ($idxFila % 2 === 1);

                $artCodigo = trim((string) ($registro['art_codigo'] ?? ''));
                $artNombre = $artEncontrado
                    ? trim((string) ($registro['art_nombre'] ?? ''))
                    : 'No encontrado en catálogo';
                $categoria = ($artEncontrado && !empty($registro['categoria']))
                    ? trim((string) $registro['categoria'])
                    : '-';
                $familia = ($artEncontrado && !empty($registro['fam_nombre']))
                    ? trim((string) $registro['fam_nombre'])
                    : '-';
                $tipoFamilia = ($artEncontrado && !empty($registro['tfa_nombre']))
                    ? trim((string) $registro['tfa_nombre'])
                    : '-';
                $unidad = ($artEncontrado && !empty($registro['unidad_medida']))
                    ? trim((string) $registro['unidad_medida'])
                    : '-';

                $stockMinimo = (float) ($registro['stock_minimo'] ?? 0);
                $tieneStockActual = $artEncontrado && $registro['stock_actual'] !== null;
                $stockActual = $tieneStockActual ? (float) $registro['stock_actual'] : null;
                $costoDolar = ($artEncontrado && isset($registro['costo_dolar']) && $registro['costo_dolar'] !== null)
                    ? (float) $registro['costo_dolar']
                    : null;
                $tieneCostoDolar = ($costoDolar !== null && $costoDolar > 0.0);
                $textoCostoAncho = $tieneCostoDolar ? ('$' . number_format($costoDolar, 3, '.', ',')) : '-';
                $cantArticulos = (int) ($registro['cant_articulos'] ?? 0);

                if (!$artEncontrado) {
                    $textoBandStock = 'No encontrado';
                    $estiloBandStock = 8;
                } elseif (!empty($registro['band_stock'])) {
                    $textoBandStock = 'Alerta de stock';
                    $estiloBandStock = 8;
                } else {
                    $textoBandStock = 'Con Stock';
                    $estiloBandStock = 9;
                }

                if (!$artEncontrado) {
                    $textoBandCorreo = '-';
                    $estiloBandCorreo = 10;
                } elseif (!empty($registro['band_correo'])) {
                    $textoBandCorreo = 'Correo enviado';
                    $estiloBandCorreo = 8;
                } else {
                    $textoBandCorreo = 'Correo no enviado';
                    $estiloBandCorreo = 10;
                }

                $textoEstado = $estaDisponible ? 'Disponible' : 'No disponible';
                $estiloEstado = $estaDisponible ? 9 : 10;

                // Estilos base de la fila (inactiva, cebra o normal)
                if (!$estaDisponible) {
                    $stLeft = 15;
                    $stWrap = 16;
                    $stCenter = 17;
                    $stNum = 18;
                    $stInt = 22;
                    $stDec3 = 25;
                } elseif ($esPar) {
                    $stLeft = 11;
                    $stWrap = 12;
                    $stCenter = 13;
                    $stNum = 14;
                    $stInt = 21;
                    $stDec3 = 24;
                } else {
                    $stLeft = 0;
                    $stWrap = 5;
                    $stCenter = 6;
                    $stNum = 7;
                    $stInt = 20;
                    $stDec3 = 23;
                }

                if (!$artEncontrado) {
                    $textoStockAncho = '-';
                } else {
                    $stockParaExcel = $tieneStockActual ? $stockActual : 0.0;
                    $textoStockAncho = number_format($stockParaExcel, 0, '.', ',');
                }

                $celdas = [];
                if ($esPorCategoria) {
                    $esGrupoFila = !empty($registro['es_grupo']) || !empty($registro['id_grupo']);
                    $grupoTexto = $esGrupoFila
                        ? trim((string) ($registro['grupo_nombre'] ?? $artNombre))
                        : '-';

                    if ($esGrupoFila) {
                        $catsGrupo = is_array($registro['categorias'] ?? null) ? $registro['categorias'] : [];
                        if (!empty($catsGrupo)) {
                            $partesCats = [];
                            foreach ($catsGrupo as $cg) {
                                $cCod = trim((string) ($cg['lin_codigo'] ?? ''));
                                $cNom = trim((string) ($cg['nombre'] ?? ''));
                                $partesCats[] = $cNom !== '' ? "{$cCod} - {$cNom}" : $cCod;
                            }
                            $categoriasTexto = implode(' | ', $partesCats);
                        } else {
                            $categoriasTexto = 'Sin categorías asignadas';
                        }
                    } else {
                        $categoriasTexto = $artEncontrado
                            ? "{$artCodigo} - {$artNombre}"
                            : "{$artCodigo} - No encontrado en catálogo";
                    }

                    $celdas[] = $this->celdaTexto("A{$filaActual}", $grupoTexto, $esGrupoFila ? $stLeft : $stCenter);
                    $celdas[] = $this->celdaTexto("B{$filaActual}", $categoriasTexto, ($esGrupoFila || $artEncontrado) ? $stWrap : 8);
                    $celdas[] = $this->celdaEntero("C{$filaActual}", $cantArticulos, $stInt);

                    if (!$artEncontrado) {
                        $celdas[] = $this->celdaTexto("D{$filaActual}", '-', $stCenter);
                    } else {
                        $celdas[] = $this->celdaNumero("D{$filaActual}", $tieneStockActual ? $stockActual : 0.0, $stNum);
                    }

                    $celdas[] = $this->celdaNumero("E{$filaActual}", $stockMinimo, $stNum);
                    $celdas[] = $this->celdaTexto("F{$filaActual}", $unidad, $stCenter);
                    if ($tieneCostoDolar) {
                        $celdas[] = $this->celdaNumero("G{$filaActual}", $costoDolar, $stDec3);
                    } else {
                        $celdas[] = $this->celdaTexto("G{$filaActual}", '-', $stCenter);
                    }
                    $celdas[] = $this->celdaTexto("H{$filaActual}", $textoBandStock, $estiloBandStock);
                    $celdas[] = $this->celdaTexto("I{$filaActual}", $textoBandCorreo, $estiloBandCorreo);
                    $celdas[] = $this->celdaTexto("J{$filaActual}", $textoEstado, $estiloEstado);

                    $valoresAncho = [
                        1 => $grupoTexto,
                        2 => $categoriasTexto,
                        3 => (string) $cantArticulos,
                        4 => $textoStockAncho,
                        5 => number_format($stockMinimo, 0, '.', ','),
                        6 => $unidad,
                        7 => $textoCostoAncho,
                        8 => $textoBandStock,
                        9 => $textoBandCorreo,
                        10 => $textoEstado,
                    ];
                } else {
                    $celdas[] = $this->celdaTexto("A{$filaActual}", $artCodigo, $stCenter);
                    $celdas[] = $this->celdaTexto("B{$filaActual}", $artNombre, $artEncontrado ? $stWrap : 8);
                    $celdas[] = $this->celdaTexto("C{$filaActual}", $categoria, $stLeft);
                    $celdas[] = $this->celdaTexto("D{$filaActual}", $familia, $stLeft);
                    $celdas[] = $this->celdaTexto("E{$filaActual}", $tipoFamilia, $stLeft);

                    if (!$artEncontrado) {
                        $celdas[] = $this->celdaTexto("F{$filaActual}", '-', $stCenter);
                    } else {
                        $celdas[] = $this->celdaNumero("F{$filaActual}", $tieneStockActual ? $stockActual : 0.0, $stNum);
                    }

                    $celdas[] = $this->celdaNumero("G{$filaActual}", $stockMinimo, $stNum);
                    $celdas[] = $this->celdaTexto("H{$filaActual}", $unidad, $stCenter);
                    if ($tieneCostoDolar) {
                        $celdas[] = $this->celdaNumero("I{$filaActual}", $costoDolar, $stDec3);
                    } else {
                        $celdas[] = $this->celdaTexto("I{$filaActual}", '-', $stCenter);
                    }
                    $celdas[] = $this->celdaTexto("J{$filaActual}", $textoBandStock, $estiloBandStock);
                    $celdas[] = $this->celdaTexto("K{$filaActual}", $textoBandCorreo, $estiloBandCorreo);
                    $celdas[] = $this->celdaTexto("L{$filaActual}", $textoEstado, $estiloEstado);

                    $valoresAncho = [
                        1 => $artCodigo,
                        2 => $artNombre,
                        3 => $categoria,
                        4 => $familia,
                        5 => $tipoFamilia,
                        6 => $textoStockAncho,
                        7 => number_format($stockMinimo, 0, '.', ','),
                        8 => $unidad,
                        9 => $textoCostoAncho,
                        10 => $textoBandStock,
                        11 => $textoBandCorreo,
                        12 => $textoEstado,
                    ];
                }

                $alturaFila = mb_strlen($artNombre, 'UTF-8') > 45 ? 30 : 21;
                $filasXml[] = "<row r=\"{$filaActual}\" ht=\"{$alturaFila}\" customHeight=\"1\">" . implode('', $celdas) . '</row>';

                foreach ($valoresAncho as $colNum => $valStr) {
                    $largo = mb_strlen($valStr, 'UTF-8') + 3;
                    if ($largo > $anchos[$colNum]) {
                        $anchos[$colNum] = $largo;
                    }
                }

                $filaActual++;
            }

            $ultimaFila = $filaActual - 1;
        }

        // Aplicar límites máximo/mínimo de ancho por columna
        $colsXml = [];
        for ($c = 1; $c <= $numColumnas; $c++) {
            $anchoFinal = max($anchosMin[$c], min($anchosMax[$c], $anchos[$c]));
            $colsXml[] = "<col min=\"{$c}\" max=\"{$c}\" width=\"{$anchoFinal}\" customWidth=\"1\"/>";
        }

        $nombreHoja = self::sanitizarNombreHoja($almNombre);
        $sheetXml = $this->construirSheetXml(
            $ultimaColumna,
            $ultimaFila,
            $filaHeader,
            $colsXml,
            $filasXml,
            $merges,
            true
        );

        $hojas = [
            ['nombre' => $nombreHoja, 'xml' => $sheetXml],
        ];

        if ($esPorCategoria) {
            $sheetDetalleXml = $this->construirHojaDesgloseArticulos(
                $registros,
                $desglosePorCategoria,
                $almacenesConsulta,
                $almacenesNombres,
                $almNombre,
                $textoAlmacen,
                $fechaExportacion,
                $textoOrigen,
                $tituloBannerDetalle,
                $etiquetaFecha,
                $etiquetaOrigen
            );
            $hojas[] = [
                'nombre' => self::sanitizarNombreHoja('Detalle Artículos'),
                'xml' => $sheetDetalleXml,
            ];

            if (!empty($articulosPendientes)) {
                $sheetPendientesXml = $this->construirHojaArticulosPendientes(
                    $articulosPendientes,
                    $almacenesConsulta,
                    $almacenesNombres,
                    $almNombre,
                    $textoAlmacen,
                    $fechaExportacion,
                    $textoOrigen,
                    $etiquetaFecha,
                    $etiquetaOrigen
                );
                $hojas[] = [
                    'nombre' => self::sanitizarNombreHoja('Artículos Pendientes'),
                    'xml' => $sheetPendientesXml,
                ];
            }
        }

        return $this->empaquetarXlsx(
            $hojas,
            $tituloBanner,
            $usuario !== '' ? $usuario : 'Sistema de Alertas Tecnofilm'
        );
    }

    /**
     * Genera un nombre de archivo seguro para la descarga del Excel, incluyendo
     * el código y nombre del almacén junto con la fecha y hora de exportación.
     */
    public static function construirNombreArchivo(
        string $almCodigo,
        string $nombreAlmacen,
        ?DateTimeInterface $fecha = null,
        string $prefijo = 'stock'
    ): string {
        $momento = $fecha ?? new DateTimeImmutable();
        $prefijoLimpio = preg_replace('/[^A-Za-z0-9_-]/', '', trim($prefijo)) ?: 'stock';
        $codLimpio = preg_replace('/[^A-Za-z0-9_-]/', '', trim($almCodigo)) ?: 'almacen';

        $slug = mb_strtolower(trim($nombreAlmacen), 'UTF-8');
        $slug = strtr($slug, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
        $slug = preg_replace('/[^a-z0-9]+/', '_', $slug) ?? '';
        $slug = trim($slug, '_');
        if ($slug === '') {
            $slug = 'reporte';
        }

        return sprintf(
            '%s_%s_%s_%s.xlsx',
            $prefijoLimpio,
            $codLimpio,
            $slug,
            $momento->format('Y-m-d_H-i-s')
        );
    }

    /**
     * Construye el banner superior, los metadatos y la fila de encabezados compartidos por cada hoja.
     *
     * @param string[] $encabezados
     * @return array{
     *     ultimaColumna: string,
     *     numColumnas: int,
     *     filaHeader: int,
     *     filaInicioDatos: int,
     *     filasXml: string[],
     *     merges: string[]
     * }
     */
    private function construirCabeceraHoja(
        string $tituloBanner,
        string $textoAlmacen,
        string $fechaExportacion,
        string $textoOrigen,
        array $encabezados,
        int $alturaHeader = 26,
        string $etiquetaFecha = 'Fecha y hora de exportación:',
        string $etiquetaOrigen = 'Origen / Exportado por:'
    ): array {
        $numColumnas = count($encabezados);
        $ultimaColumna = self::indiceAColumna($numColumnas);
        $filasXml = [];
        $merges = [];

        // Fila 1: Banner de título
        $filasXml[] = $this->construirFilaCombinadaTexto(1, 1, $numColumnas, $tituloBanner, 1, 30);
        $merges[] = "A1:{$ultimaColumna}1";

        // Filas 2..4: Metadatos del reporte
        $metadatos = [
            ['Almacén:', $textoAlmacen, 21],
            [$etiquetaFecha, $fechaExportacion, 21],
            [$etiquetaOrigen, $textoOrigen, 21],
        ];

        $filaActual = 2;
        foreach ($metadatos as [$etiqueta, $valor, $altura]) {
            $celdas = [];
            $celdas[] = $this->celdaTexto("A{$filaActual}", $etiqueta, 2);
            $celdas[] = $this->celdaVacia("B{$filaActual}", 2);
            $celdas[] = $this->celdaTexto("C{$filaActual}", $valor, 3);
            for ($c = 4; $c <= $numColumnas; $c++) {
                $celdas[] = $this->celdaVacia(self::indiceAColumna($c) . $filaActual, 3);
            }
            $filasXml[] = "<row r=\"{$filaActual}\" ht=\"{$altura}\" customHeight=\"1\">" . implode('', $celdas) . '</row>';
            $merges[] = "A{$filaActual}:B{$filaActual}";
            $merges[] = "C{$filaActual}:{$ultimaColumna}{$filaActual}";
            $filaActual++;
        }

        // Fila 5: Separador visual
        $filasXml[] = "<row r=\"{$filaActual}\" ht=\"10\" customHeight=\"1\"/>";
        $filaActual++;

        // Fila 6: Encabezados de la tabla
        $filaHeader = $filaActual;
        $celdasHeader = [];
        foreach ($encabezados as $idx => $tituloCol) {
            $ref = self::indiceAColumna($idx + 1) . $filaHeader;
            $celdasHeader[] = $this->celdaTexto($ref, $tituloCol, 4);
        }
        $filasXml[] = "<row r=\"{$filaHeader}\" ht=\"{$alturaHeader}\" customHeight=\"1\">" . implode('', $celdasHeader) . '</row>';
        $filaActual++;

        return [
            'ultimaColumna' => $ultimaColumna,
            'numColumnas' => $numColumnas,
            'filaHeader' => $filaHeader,
            'filaInicioDatos' => $filaActual,
            'filasXml' => $filasXml,
            'merges' => $merges,
        ];
    }

    /**
     * Construye el XML de la segunda hoja con el desglose de artículos por categoría y almacén físico.
     *
     * @param array<int, array<string, mixed>>        $registros
     * @param array<string, array<int, array<string, mixed>>> $desglosePorCategoria
     * @param string[]                                $almacenesConsulta
     * @param array<string, string>                   $almacenesNombres
     */
    private function construirHojaDesgloseArticulos(
        array $registros,
        array $desglosePorCategoria,
        array $almacenesConsulta,
        array $almacenesNombres,
        string $almNombre,
        string $textoAlmacen,
        string $fechaExportacion,
        string $textoOrigen,
        string $tituloBannerDetalle = '',
        string $etiquetaFecha = 'Fecha y hora de exportación:',
        string $etiquetaOrigen = 'Origen / Exportado por:'
    ): string {
        $encabezados = [
            'Grupo',
            'Código Categoría',
            'Categoría',
            'Código Artículo',
            'Artículo',
            'Unidad',
        ];
        $anchosMin = [1 => 22, 2 => 18, 3 => 30, 4 => 18, 5 => 36, 6 => 10];
        $anchosMax = [1 => 34, 2 => 20, 3 => 44, 4 => 22, 5 => 52, 6 => 14];

        $colIdx = 7;
        foreach ($almacenesConsulta as $codAlm) {
            $nomAlm = isset($almacenesNombres[$codAlm]) ? trim((string) $almacenesNombres[$codAlm]) : '';
            $encabezados[] = $nomAlm !== '' ? "{$nomAlm} ({$codAlm})" : "Stock {$codAlm}";
            $anchosMin[$colIdx] = 18;
            $anchosMax[$colIdx] = 26;
            $colIdx++;

            $encabezados[] = "Prom. Costo ({$codAlm})";
            $anchosMin[$colIdx] = 17;
            $anchosMax[$colIdx] = 22;
            $colIdx++;
        }

        $encabezados[] = 'Stock Total';
        $anchosMin[$colIdx] = 18;
        $anchosMax[$colIdx] = 24;
        $colIdx++;

        $encabezados[] = 'Prom. Costo';
        $anchosMin[$colIdx] = 16;
        $anchosMax[$colIdx] = 20;
        $colIdx++;

        $encabezados[] = 'Estado Categoría';
        $anchosMin[$colIdx] = 16;
        $anchosMax[$colIdx] = 20;

        $numColumnas = count($encabezados);
        $anchos = $anchosMin;
        foreach ($encabezados as $idx => $tituloCol) {
            $cNum = $idx + 1;
            $anchos[$cNum] = max($anchos[$cNum], mb_strlen($tituloCol, 'UTF-8') + 4);
        }

        $tituloBanner = $tituloBannerDetalle !== ''
            ? $tituloBannerDetalle
            : 'DESGLOSE DE ARTÍCULOS POR CATEGORÍA - ' . mb_strtoupper($almNombre, 'UTF-8');
        $cabecera = $this->construirCabeceraHoja(
            $tituloBanner,
            $textoAlmacen,
            $fechaExportacion,
            $textoOrigen,
            $encabezados,
            28,
            $etiquetaFecha,
            $etiquetaOrigen
        );
        $ultimaColumna = $cabecera['ultimaColumna'];
        $filasXml = $cabecera['filasXml'];
        $merges = $cabecera['merges'];
        $filaHeader = $cabecera['filaHeader'];
        $filaActual = $cabecera['filaInicioDatos'];

        if (empty($registros)) {
            $mensajeVacio = 'No existen configuraciones que coincidan con los filtros aplicados.';
            $filasXml[] = $this->construirFilaCombinadaTexto($filaActual, 1, $numColumnas, $mensajeVacio, 19, 28);
            $merges[] = "A{$filaActual}:{$ultimaColumna}{$filaActual}";
            $ultimaFila = $filaActual;
        } else {
            $idxDetalle = 0;

            // Expandir grupos en sus categorías asignadas para listar el detalle artículo por artículo
            $bloquesDetalle = [];
            foreach ($registros as $registro) {
                $esGrp = !empty($registro['es_grupo']) || !empty($registro['id_grupo']);
                $estaDisp = ((int) ($registro['disponible'] ?? 1) === 1);
                if ($esGrp) {
                    $nomGrp = trim((string) ($registro['grupo_nombre'] ?? $registro['art_nombre'] ?? 'Grupo'));
                    $catsG = is_array($registro['categorias'] ?? null) ? $registro['categorias'] : [];
                    foreach ($catsG as $cg) {
                        $bloquesDetalle[] = [
                            'grupo' => $nomGrp,
                            'lin_codigo' => trim((string) ($cg['lin_codigo'] ?? '')),
                            'cat_nombre' => trim((string) ($cg['nombre'] ?? '')),
                            'encontrado' => true,
                            'disponible' => $estaDisp,
                        ];
                    }
                } else {
                    $artEnc = !empty($registro['mae_art_codigo']);
                    $bloquesDetalle[] = [
                        'grupo' => '-',
                        'lin_codigo' => trim((string) ($registro['lin_codigo'] ?? $registro['art_codigo'] ?? '')),
                        'cat_nombre' => $artEnc ? trim((string) ($registro['art_nombre'] ?? '')) : 'No encontrado en catálogo',
                        'encontrado' => $artEnc,
                        'disponible' => $estaDisp,
                    ];
                }
            }

            foreach ($bloquesDetalle as $bloqueDet) {
                $grupoDet = $bloqueDet['grupo'];
                $linCodigo = $bloqueDet['lin_codigo'];
                $artEncontrado = $bloqueDet['encontrado'];
                $catNombre = $bloqueDet['cat_nombre'];
                $estaDisponible = $bloqueDet['disponible'];
                $textoEstado = $estaDisponible ? 'Disponible' : 'No disponible';
                $estiloEstado = $estaDisponible ? 9 : 10;

                $arts = $desglosePorCategoria[$linCodigo] ?? [];

                if (empty($arts)) {
                    $artCodigo = '-';
                    $artNombre = 'Sin artículos activos incluidos en el cálculo';
                    $unidad = '-';

                    $celdas = [];
                    $celdas[] = $this->celdaTexto("A{$filaActual}", $grupoDet, $grupoDet !== '-' ? 15 : 17);
                    $celdas[] = $this->celdaTexto("B{$filaActual}", $linCodigo, 17);
                    $celdas[] = $this->celdaTexto("C{$filaActual}", $catNombre, $artEncontrado ? 16 : 8);
                    $celdas[] = $this->celdaTexto("D{$filaActual}", $artCodigo, 17);
                    $celdas[] = $this->celdaTexto("E{$filaActual}", $artNombre, 16);
                    $celdas[] = $this->celdaTexto("F{$filaActual}", $unidad, 17);

                    $c = 7;
                    $valoresAncho = [
                        1 => $grupoDet,
                        2 => $linCodigo,
                        3 => $catNombre,
                        4 => $artCodigo,
                        5 => $artNombre,
                        6 => $unidad,
                    ];

                    foreach ($almacenesConsulta as $ignored) {
                        $ref = self::indiceAColumna($c) . $filaActual;
                        $celdas[] = $this->celdaNumero($ref, 0.0, 18);
                        $valoresAncho[$c] = number_format(0.0, 0, '.', ',');
                        $c++;

                        $celdas[] = $this->celdaTexto(self::indiceAColumna($c) . $filaActual, '-', 17);
                        $valoresAncho[$c] = '-';
                        $c++;
                    }

                    $celdas[] = $this->celdaNumero(self::indiceAColumna($c) . $filaActual, 0.0, 18);
                    $valoresAncho[$c] = number_format(0.0, 0, '.', ',');
                    $c++;

                    $celdas[] = $this->celdaTexto(self::indiceAColumna($c) . $filaActual, '-', 17);
                    $valoresAncho[$c] = '-';
                    $c++;

                    $celdas[] = $this->celdaTexto(self::indiceAColumna($c) . $filaActual, $textoEstado, $estiloEstado);
                    $valoresAncho[$c] = $textoEstado;

                    $alturaFila = mb_strlen($catNombre, 'UTF-8') > 45 ? 30 : 21;
                    $filasXml[] = "<row r=\"{$filaActual}\" ht=\"{$alturaFila}\" customHeight=\"1\">" . implode('', $celdas) . '</row>';

                    foreach ($valoresAncho as $colNum => $valStr) {
                        $largo = mb_strlen($valStr, 'UTF-8') + 3;
                        if ($largo > $anchos[$colNum]) {
                            $anchos[$colNum] = $largo;
                        }
                    }

                    $filaActual++;
                    $idxDetalle++;
                    continue;
                }

                foreach ($arts as $art) {
                    $esPar = ($idxDetalle % 2 === 1);
                    if (!$estaDisponible) {
                        $stWrap = 16;
                        $stCenter = 17;
                        $stNum = 18;
                        $stDec3 = 25;
                    } elseif ($esPar) {
                        $stWrap = 12;
                        $stCenter = 13;
                        $stNum = 14;
                        $stDec3 = 24;
                    } else {
                        $stWrap = 5;
                        $stCenter = 6;
                        $stNum = 7;
                        $stDec3 = 23;
                    }

                    $artCod = trim((string) ($art['art_codigo'] ?? ''));
                    $artNom = trim((string) ($art['art_nombre'] ?? ''));
                    $umeArt = trim((string) ($art['unidad_medida'] ?? ''));
                    $umeTexto = $umeArt !== '' ? $umeArt : '-';
                    $stockPorAlm = is_array($art['stock_por_almacen'] ?? null) ? $art['stock_por_almacen'] : [];
                    $costoPorAlm = is_array($art['costo_dolar_por_almacen'] ?? null) ? $art['costo_dolar_por_almacen'] : [];
                    $stockTotalArt = (float) ($art['stock_actual'] ?? 0.0);
                    $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                        ? (float) $art['costo_dolar']
                        : null;
                    $tieneCostoArt = ($costoArt !== null && $costoArt > 0.0);

                    $celdas = [];
                    $celdas[] = $this->celdaTexto("A{$filaActual}", $grupoDet, $grupoDet !== '-' ? $stWrap : $stCenter);
                    $celdas[] = $this->celdaTexto("B{$filaActual}", $linCodigo, $stCenter);
                    $celdas[] = $this->celdaTexto("C{$filaActual}", $catNombre, $artEncontrado ? $stWrap : 8);
                    $celdas[] = $this->celdaTexto("D{$filaActual}", $artCod, $stCenter);
                    $celdas[] = $this->celdaTexto("E{$filaActual}", $artNom, $stWrap);
                    $celdas[] = $this->celdaTexto("F{$filaActual}", $umeTexto, $stCenter);

                    $c = 7;
                    $valoresAncho = [
                        1 => $grupoDet,
                        2 => $linCodigo,
                        3 => $catNombre,
                        4 => $artCod,
                        5 => $artNom,
                        6 => $umeTexto,
                    ];

                    foreach ($almacenesConsulta as $codAlm) {
                        $valAlm = (float) ($stockPorAlm[$codAlm] ?? 0.0);
                        $ref = self::indiceAColumna($c) . $filaActual;
                        $celdas[] = $this->celdaNumero($ref, $valAlm, $stNum);
                        $valoresAncho[$c] = number_format($valAlm, 0, '.', ',');
                        $c++;

                        $valCostoAlm = isset($costoPorAlm[$codAlm]) && $costoPorAlm[$codAlm] !== null
                            ? (float) $costoPorAlm[$codAlm]
                            : null;
                        if ($valCostoAlm !== null && $valCostoAlm > 0.0) {
                            $celdas[] = $this->celdaNumero(self::indiceAColumna($c) . $filaActual, $valCostoAlm, $stDec3);
                            $valoresAncho[$c] = '$' . number_format($valCostoAlm, 3, '.', ',');
                        } else {
                            $celdas[] = $this->celdaTexto(self::indiceAColumna($c) . $filaActual, '-', $stCenter);
                            $valoresAncho[$c] = '-';
                        }
                        $c++;
                    }

                    $celdas[] = $this->celdaNumero(self::indiceAColumna($c) . $filaActual, $stockTotalArt, $stNum);
                    $valoresAncho[$c] = number_format($stockTotalArt, 0, '.', ',');
                    $c++;

                    if ($tieneCostoArt) {
                        $celdas[] = $this->celdaNumero(self::indiceAColumna($c) . $filaActual, $costoArt, $stDec3);
                        $valoresAncho[$c] = '$' . number_format($costoArt, 3, '.', ',');
                    } else {
                        $celdas[] = $this->celdaTexto(self::indiceAColumna($c) . $filaActual, '-', $stCenter);
                        $valoresAncho[$c] = '-';
                    }
                    $c++;

                    $celdas[] = $this->celdaTexto(self::indiceAColumna($c) . $filaActual, $textoEstado, $estiloEstado);
                    $valoresAncho[$c] = $textoEstado;

                    $maxLenTexto = max(mb_strlen($catNombre, 'UTF-8'), mb_strlen($artNom, 'UTF-8'));
                    $alturaFila = $maxLenTexto > 45 ? 30 : 21;
                    $filasXml[] = "<row r=\"{$filaActual}\" ht=\"{$alturaFila}\" customHeight=\"1\">" . implode('', $celdas) . '</row>';

                    foreach ($valoresAncho as $colNum => $valStr) {
                        $largo = mb_strlen($valStr, 'UTF-8') + 3;
                        if ($largo > $anchos[$colNum]) {
                            $anchos[$colNum] = $largo;
                        }
                    }

                    $filaActual++;
                    $idxDetalle++;
                }
            }

            $ultimaFila = $filaActual - 1;
        }

        $colsXml = [];
        for ($c = 1; $c <= $numColumnas; $c++) {
            $anchoFinal = max($anchosMin[$c], min($anchosMax[$c], $anchos[$c]));
            $colsXml[] = "<col min=\"{$c}\" max=\"{$c}\" width=\"{$anchoFinal}\" customWidth=\"1\"/>";
        }

        return $this->construirSheetXml(
            $ultimaColumna,
            $ultimaFila,
            $filaHeader,
            $colsXml,
            $filasXml,
            $merges,
            false
        );
    }

    private static function sanitizarNombreHoja(string $nombre): string
    {
        $limpio = preg_replace('/[\\\\\/\?\*\[\]\:]/', '', trim($nombre)) ?? '';
        if ($limpio === '') {
            $limpio = 'Reporte Stock';
        }

        if (mb_strlen($limpio, 'UTF-8') > 31) {
            $limpio = rtrim(mb_substr($limpio, 0, 31, 'UTF-8'));
        }

        return $limpio;
    }

    private static function limpiarXml(string $texto): string
    {
        // Eliminar caracteres de control no válidos en XML 1.0
        $sinControl = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $texto);
        if ($sinControl === null) {
            $sinControl = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $texto) ?? '';
        }

        return htmlspecialchars($sinControl, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function indiceAColumna(int $indice): string
    {
        $letras = '';
        $n = $indice;
        while ($n > 0) {
            $resto = ($n - 1) % 26;
            $letras = chr(65 + $resto) . $letras;
            $n = intdiv($n - 1, 26);
        }

        return $letras;
    }

    private function registrarCadenaCompartida(string $texto): int
    {
        $this->sharedTotalRefs++;
        if (isset($this->sharedMap[$texto])) {
            return $this->sharedMap[$texto];
        }

        $indice = count($this->sharedList);
        $this->sharedMap[$texto] = $indice;
        $this->sharedList[] = $texto;

        return $indice;
    }

    private function celdaTexto(string $ref, string $texto, int $estilo): string
    {
        $idx = $this->registrarCadenaCompartida($texto);
        return "<c r=\"{$ref}\" t=\"s\" s=\"{$estilo}\"><v>{$idx}</v></c>";
    }

    private function celdaNumero(string $ref, float $valor, int $estilo): string
    {
        $num = sprintf('%.5F', $valor);
        return "<c r=\"{$ref}\" t=\"n\" s=\"{$estilo}\"><v>{$num}</v></c>";
    }

    private function celdaEntero(string $ref, int $valor, int $estilo): string
    {
        return "<c r=\"{$ref}\" t=\"n\" s=\"{$estilo}\"><v>{$valor}</v></c>";
    }

    private function celdaVacia(string $ref, int $estilo): string
    {
        return "<c r=\"{$ref}\" s=\"{$estilo}\"/>";
    }

    private function construirFilaCombinadaTexto(
        int $numFila,
        int $colInicio,
        int $colFin,
        string $texto,
        int $estilo,
        int $altura
    ): string {
        $celdas = [];
        for ($c = $colInicio; $c <= $colFin; $c++) {
            $ref = self::indiceAColumna($c) . $numFila;
            $celdas[] = ($c === $colInicio)
                ? $this->celdaTexto($ref, $texto, $estilo)
                : $this->celdaVacia($ref, $estilo);
        }

        return "<row r=\"{$numFila}\" ht=\"{$altura}\" customHeight=\"1\">" . implode('', $celdas) . '</row>';
    }

    /**
     * Construye la hoja opcional 'Artículos Pendientes' cuando existen nuevos artículos ERP
     * pendientes de revisión en categorías monitoreadas.
     *
     * @param array<int, array<string, mixed>> $articulosPendientes
     * @param string[]                         $almacenesConsulta
     * @param array<string, string>            $almacenesNombres
     */
    private function construirHojaArticulosPendientes(
        array $articulosPendientes,
        array $almacenesConsulta,
        array $almacenesNombres,
        string $almNombre,
        string $textoAlmacen,
        string $fechaExportacion,
        string $textoOrigen,
        string $etiquetaFecha = '',
        string $etiquetaOrigen = ''
    ): string {
        $encabezados = [
            'Grupo',
            'Cód. Categoría',
            'Categoría',
            'Código Artículo',
            'Artículo',
            'Unidad',
        ];
        $anchosMin = [1 => 20, 2 => 15, 3 => 28, 4 => 18, 5 => 36, 6 => 10];
        $anchosMax = [1 => 30, 2 => 18, 3 => 44, 4 => 22, 5 => 52, 6 => 14];

        $colIdx = 7;
        foreach ($almacenesConsulta as $codAlm) {
            $nomAlm = isset($almacenesNombres[$codAlm]) ? trim((string) $almacenesNombres[$codAlm]) : '';
            $encabezados[] = $nomAlm !== '' ? "{$nomAlm} ({$codAlm})" : "Stock {$codAlm}";
            $anchosMin[$colIdx] = 16;
            $anchosMax[$colIdx] = 24;
            $colIdx++;

            $encabezados[] = "Prom. Costo ({$codAlm})";
            $anchosMin[$colIdx] = 17;
            $anchosMax[$colIdx] = 22;
            $colIdx++;
        }

        $encabezados[] = 'Stock Total';
        $anchosMin[$colIdx] = 16;
        $anchosMax[$colIdx] = 22;
        $colIdx++;

        $encabezados[] = 'Prom. Costo';
        $anchosMin[$colIdx] = 16;
        $anchosMax[$colIdx] = 20;
        $colIdx++;

        $encabezados[] = 'Fecha Detección';
        $anchosMin[$colIdx] = 18;
        $anchosMax[$colIdx] = 22;

        $numColumnas = count($encabezados);
        $anchos = $anchosMin;
        foreach ($encabezados as $idx => $tituloCol) {
            $colNum = $idx + 1;
            $anchos[$colNum] = max($anchos[$colNum], mb_strlen($tituloCol, 'UTF-8') + 4);
        }

        $tituloBanner = 'ARTÍCULOS NUEVOS PENDIENTES DE REVISIÓN - ' . mb_strtoupper($almNombre, 'UTF-8');
        $cabecera = $this->construirCabeceraHoja(
            $tituloBanner,
            $textoAlmacen,
            $fechaExportacion,
            $textoOrigen,
            $encabezados,
            30,
            $etiquetaFecha,
            $etiquetaOrigen
        );

        $ultimaColumna = $cabecera['ultimaColumna'];
        $filasXml = $cabecera['filasXml'];
        $merges = $cabecera['merges'];
        $filaHeader = $cabecera['filaHeader'];
        $filaActual = $cabecera['filaInicioDatos'];

        foreach ($articulosPendientes as $idx => $art) {
            $esPar = ($idx % 2 === 1);
            $stWrap = $esPar ? 12 : 5;
            $stCenter = $esPar ? 13 : 6;
            $stNum = $esPar ? 14 : 7;
            $stDec3 = $esPar ? 24 : 23;

            $grupoNom = trim((string) ($art['grupo_nombre'] ?? ''));
            $grupoTxt = $grupoNom !== '' ? $grupoNom : '-';
            $linCod = trim((string) ($art['lin_codigo'] ?? ''));
            $linNom = trim((string) ($art['lin_nombre'] ?? ''));
            $artCod = trim((string) ($art['art_codigo'] ?? ''));
            $artNom = trim((string) ($art['art_nombre'] ?? ''));
            $ume = trim((string) ($art['unidad_medida'] ?? ''));
            $umeTxt = $ume !== '' ? $ume : '-';
            $fechaDet = trim((string) ($art['fecha_deteccion'] ?? '')) ?: '-';
            $stockPorAlm = is_array($art['stock_por_almacen'] ?? null) ? $art['stock_por_almacen'] : [];
            $costoPorAlm = is_array($art['costo_dolar_por_almacen'] ?? null) ? $art['costo_dolar_por_almacen'] : [];
            $stockTotal = (float) ($art['stock_actual'] ?? 0.0);

            $celdas = [];
            $celdas[] = $this->celdaTexto("A{$filaActual}", $grupoTxt, $grupoNom !== '' ? $stWrap : $stCenter);
            $celdas[] = $this->celdaTexto("B{$filaActual}", $linCod, $stCenter);
            $celdas[] = $this->celdaTexto("C{$filaActual}", $linNom, $stWrap);
            $celdas[] = $this->celdaTexto("D{$filaActual}", $artCod, $stCenter);
            $celdas[] = $this->celdaTexto("E{$filaActual}", $artNom, $stWrap);
            $celdas[] = $this->celdaTexto("F{$filaActual}", $umeTxt, $stCenter);

            $c = 7;
            $valoresAncho = [
                1 => $grupoTxt,
                2 => $linCod,
                3 => $linNom,
                4 => $artCod,
                5 => $artNom,
                6 => $umeTxt,
            ];

            foreach ($almacenesConsulta as $codAlm) {
                $valAlm = (float) ($stockPorAlm[$codAlm] ?? 0.0);
                $celdas[] = $this->celdaNumero(self::indiceAColumna($c) . $filaActual, $valAlm, $stNum);
                $valoresAncho[$c] = number_format($valAlm, 0, '.', ',');
                $c++;

                $valCostoAlm = isset($costoPorAlm[$codAlm]) && $costoPorAlm[$codAlm] !== null
                    ? (float) $costoPorAlm[$codAlm]
                    : null;
                if ($valCostoAlm !== null && $valCostoAlm > 0.0) {
                    $celdas[] = $this->celdaNumero(self::indiceAColumna($c) . $filaActual, $valCostoAlm, $stDec3);
                    $valoresAncho[$c] = '$' . number_format($valCostoAlm, 3, '.', ',');
                } else {
                    $celdas[] = $this->celdaTexto(self::indiceAColumna($c) . $filaActual, '-', $stCenter);
                    $valoresAncho[$c] = '-';
                }
                $c++;
            }

            $celdas[] = $this->celdaNumero(self::indiceAColumna($c) . $filaActual, $stockTotal, $stNum);
            $valoresAncho[$c] = number_format($stockTotal, 0, '.', ',');
            $c++;

            $costoPend = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                ? (float) $art['costo_dolar']
                : null;
            if ($costoPend !== null && $costoPend > 0.0) {
                $celdas[] = $this->celdaNumero(self::indiceAColumna($c) . $filaActual, $costoPend, $stDec3);
                $valoresAncho[$c] = '$' . number_format($costoPend, 3, '.', ',');
            } else {
                $celdas[] = $this->celdaTexto(self::indiceAColumna($c) . $filaActual, '-', $stCenter);
                $valoresAncho[$c] = '-';
            }
            $c++;

            $celdas[] = $this->celdaTexto(self::indiceAColumna($c) . $filaActual, $fechaDet, $stCenter);
            $valoresAncho[$c] = $fechaDet;

            $alturaFila = mb_strlen($artNom, 'UTF-8') > 45 ? 30 : 21;
            $filasXml[] = "<row r=\"{$filaActual}\" ht=\"{$alturaFila}\" customHeight=\"1\">" . implode('', $celdas) . '</row>';

            foreach ($valoresAncho as $colNum => $valStr) {
                $largo = mb_strlen($valStr, 'UTF-8') + 3;
                if ($largo > $anchos[$colNum]) {
                    $anchos[$colNum] = $largo;
                }
            }

            $filaActual++;
        }

        $ultimaFila = max($filaHeader, $filaActual - 1);
        $colsXml = [];
        for ($c = 1; $c <= $numColumnas; $c++) {
            $anchoFinal = max($anchosMin[$c], min($anchosMax[$c], $anchos[$c]));
            $colsXml[] = "<col min=\"{$c}\" max=\"{$c}\" width=\"{$anchoFinal}\" customWidth=\"1\"/>";
        }

        return $this->construirSheetXml(
            $ultimaColumna,
            $ultimaFila,
            $filaHeader,
            $colsXml,
            $filasXml,
            $merges,
            false
        );
    }

    private function construirSheetXml(
        string $ultimaColumna,
        int $ultimaFila,
        int $filaHeader,
        array $colsXml,
        array $filasXml,
        array $merges,
        bool $tabSelected = true
    ): string {
        $autoFilterXml = "<autoFilter ref=\"A{$filaHeader}:{$ultimaColumna}{$ultimaFila}\"/>";

        $mergeXml = '';
        if (!empty($merges)) {
            $mergeTags = array_map(
                static fn(string $rango): string => "<mergeCell ref=\"{$rango}\"/>",
                $merges
            );
            $mergeXml = '<mergeCells count="' . count($merges) . '">' . implode('', $mergeTags) . '</mergeCells>';
        }

        $sheetViewXml = $tabSelected
            ? '<sheetView tabSelected="1" workbookViewId="0"/>'
            : '<sheetView workbookViewId="0"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . "<dimension ref=\"A1:{$ultimaColumna}{$ultimaFila}\"/>"
            . '<sheetViews>'
            . $sheetViewXml
            . '</sheetViews>'
            . '<sheetFormatPr defaultRowHeight="20"/>'
            . '<cols>' . implode('', $colsXml) . '</cols>'
            . '<sheetData>' . implode('', $filasXml) . '</sheetData>'
            . $autoFilterXml
            . $mergeXml
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
    }

    private function construirSharedStringsXml(): string
    {
        $items = [];
        foreach ($this->sharedList as $texto) {
            $limpio = self::limpiarXml($texto);
            $items[] = "<si><t xml:space=\"preserve\">{$limpio}</t></si>";
        }

        $uniqueCount = count($this->sharedList);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . " count=\"{$this->sharedTotalRefs}\" uniqueCount=\"{$uniqueCount}\">"
            . implode('', $items)
            . '</sst>';
    }

private function construirStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="3">'
            . '<numFmt numFmtId="164" formatCode="#,##0"/>'
            . '<numFmt numFmtId="165" formatCode="#,##0"/>'
            . '<numFmt numFmtId="166" formatCode="&quot;$&quot;#,##0.000"/>'
            . '</numFmts>'
            . '<fonts count="7">'
            . '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            // fontId="1": cambiado de FFFFFFFF a FF0F172A para que el título sea visible sin fondo
            . '<font><b/><sz val="13"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF1E293B"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF15803D"/><name val="Calibri"/></font>'
            . '<font><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            // 0: Sin relleno (transparente)
            . '<fill><patternFill patternType="none"/></fill>'
            // 1: Reservado por Excel (no borrar)
            . '<fill><patternFill patternType="gray125"/></fill>'
            // 2: Negro / gris oscuro solo para encabezados
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F2229"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="3">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '<border>'
            . '<left style="thin"><color rgb="FF334155"/></left>'
            . '<right style="thin"><color rgb="FF334155"/></right>'
            . '<top style="thin"><color rgb="FF334155"/></top>'
            . '<bottom style="thin"><color rgb="FF334155"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            . '</cellStyleXfs>'
            . '<cellXfs count="26">'
            // 0: Normal texto izquierda
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 1: Banner título (transparente con texto oscuro)
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 2: Etiqueta de metadatos
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 3: Valor de metadatos
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 4: Encabezado de tabla (ÚNICO con fondo negro fillId="2")
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            // 5: Normal texto con ajuste de línea
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 6: Normal texto centrado
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 7: Normal numérico #,##0
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 8: Badge Alerta (solo texto rojo, fondo transparente)
            . '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 9: Badge Activo / Con Stock (solo texto verde, fondo transparente)
            . '<xf numFmtId="0" fontId="5" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 10: Badge Neutro / Muted (solo texto gris, fondo transparente)
            . '<xf numFmtId="0" fontId="6" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 11: Cebra texto izquierda
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 12: Cebra texto con ajuste de línea
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 13: Cebra texto centrado
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 14: Cebra numérico #,##0
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 15: Inactivo texto izquierda
            . '<xf numFmtId="0" fontId="6" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 16: Inactivo texto con ajuste de línea
            . '<xf numFmtId="0" fontId="6" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 17: Inactivo texto centrado
            . '<xf numFmtId="0" fontId="6" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 18: Inactivo numérico #,##0
            . '<xf numFmtId="164" fontId="6" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 19: Fila mensaje vacío
            . '<xf numFmtId="0" fontId="6" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 20: Normal entero #,##0 centrado
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 21: Cebra entero #,##0 centrado
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 22: Inactivo entero #,##0 centrado
            . '<xf numFmtId="165" fontId="6" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 23: Normal moneda $#,##0.000 (Costo Dólar)
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 24: Cebra moneda $#,##0.000 (Costo Dólar)
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 25: Inactivo moneda $#,##0.000 (Costo Dólar)
            . '<xf numFmtId="166" fontId="6" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1">'
            . '<cellStyle name="Normal" xfId="0" builtinId="0"/>'
            . '</cellStyles>'
            . '</styleSheet>';
    }

    /**
     * Empaqueta una o más hojas XML junto con los estilos y cadenas compartidas en un archivo .xlsx.
     *
     * @param array<int, array{nombre: string, xml: string}> $hojas
     */
    private function empaquetarXlsx(
        array $hojas,
        string $titulo,
        string $autor
    ): string {
        if (empty($hojas)) {
            throw new RuntimeException('Debe existir al menos una hoja para generar el Excel.');
        }

        $archivoTemp = tempnam(sys_get_temp_dir(), 'xlsx_stock_');
        if ($archivoTemp === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal para generar el Excel.');
        }

        $zip = new ZipArchive();
        if ($zip->open($archivoTemp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($archivoTemp);
            throw new RuntimeException('No se pudo inicializar el paquete Excel (.xlsx).');
        }

        $isoUtc = gmdate('Y-m-d\TH:i:s\Z');
        $tituloEsc = self::limpiarXml($titulo);
        $autorEsc = self::limpiarXml($autor);

        $overridesSheetsXml = '';
        $workbookSheetsXml = '';
        $relsSheetsXml = '';

        foreach (array_values($hojas) as $idx => $hoja) {
            $sheetNum = $idx + 1;
            $hojaEsc = self::limpiarXml((string) $hoja['nombre']);
            $overridesSheetsXml .= "<Override PartName=\"/xl/worksheets/sheet{$sheetNum}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $workbookSheetsXml .= "<sheet name=\"{$hojaEsc}\" sheetId=\"{$sheetNum}\" r:id=\"rId{$sheetNum}\"/>";
            $relsSheetsXml .= "<Relationship Id=\"rId{$sheetNum}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$sheetNum}.xml\"/>";
        }

        $relStylesId = 'rId' . (count($hojas) + 1);
        $relStringsId = 'rId' . (count($hojas) + 2);

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . $overridesSheetsXml
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . $workbookSheetsXml
            . '</sheets>'
            . '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $relsSheetsXml
            . "<Relationship Id=\"{$relStylesId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>"
            . "<Relationship Id=\"{$relStringsId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings\" Target=\"sharedStrings.xml\"/>"
            . '</Relationships>';

        $coreProps = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
            . ' xmlns:dcterms="http://purl.org/dc/terms/"'
            . ' xmlns:dcmitype="http://purl.org/dc/dcmitype/"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . "<dc:title>{$tituloEsc}</dc:title>"
            . "<dc:creator>{$autorEsc}</dc:creator>"
            . "<cp:lastModifiedBy>{$autorEsc}</cp:lastModifiedBy>"
            . "<dcterms:created xsi:type=\"dcterms:W3CDTF\">{$isoUtc}</dcterms:created>"
            . "<dcterms:modified xsi:type=\"dcterms:W3CDTF\">{$isoUtc}</dcterms:modified>"
            . '</cp:coreProperties>';

        $appProps = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
            . '<Application>Sistema de Alertas de Stock Tecnofilm</Application>'
            . '</Properties>';

        try {
            $zip->addFromString('[Content_Types].xml', $contentTypes);
            $zip->addFromString('_rels/.rels', $rootRels);
            $zip->addFromString('docProps/core.xml', $coreProps);
            $zip->addFromString('docProps/app.xml', $appProps);
            $zip->addFromString('xl/workbook.xml', $workbookXml);
            $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
            $zip->addFromString('xl/styles.xml', $this->construirStylesXml());
            $zip->addFromString('xl/sharedStrings.xml', $this->construirSharedStringsXml());

            foreach (array_values($hojas) as $idx => $hoja) {
                $sheetNum = $idx + 1;
                $zip->addFromString("xl/worksheets/sheet{$sheetNum}.xml", (string) $hoja['xml']);
            }

            if (!$zip->close()) {
                throw new RuntimeException('No se pudo finalizar el archivo Excel (.xlsx).');
            }

            $contenido = file_get_contents($archivoTemp);
            if ($contenido === false) {
                throw new RuntimeException('No se pudo leer el archivo Excel generado.');
            }

            return $contenido;
        } finally {
            @unlink($archivoTemp);
        }
    }
}
