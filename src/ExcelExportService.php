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
        $baseDatos = trim((string) ($contexto['base_datos'] ?? ''));
        $usuario = trim((string) ($contexto['usuario'] ?? ''));
        $fechaExportacion = trim((string) ($contexto['fecha_exportacion'] ?? date('d/m/Y H:i:s')));

        $textoAlmacen = $almCodigo !== '' ? "{$almCodigo} - {$almNombre}" : $almNombre;
        if (count($almacenesConsulta) > 1) {
            $textoAlmacen .= ' (Almacenes monitoreados: ' . implode(', ', $almacenesConsulta) . ')';
        }

        $textoOrigen = implode('  |  ', array_filter([
            $baseDatos !== '' ? "BD: {$baseDatos}" : '',
            $usuario !== '' ? "Usuario: {$usuario}" : '',
        ]));
        if ($textoOrigen === '') {
            $textoOrigen = 'Sistema de Alertas de Stock';
        }

        $encabezados = [
            'Código',
            'Artículo',
            'Categoría',
            'Familia',
            'Tipo familia',
            'Stock físico',
            'Stock mínimo',
            'Unidad',
            'Band. stock',
            'Band. correo',
            'Estado',
            'Última actualización',
        ];
        $numColumnas = count($encabezados); // 12 (A..L)
        $ultimaColumna = self::indiceAColumna($numColumnas);

        // Anchos iniciales mínimos por columna (en caracteres aproximados de Excel)
        $anchosMin = [1 => 16, 2 => 34, 3 => 18, 4 => 18, 5 => 18, 6 => 18, 7 => 18, 8 => 10, 9 => 17, 10 => 20, 11 => 15, 12 => 22];
        $anchosMax = [1 => 24, 2 => 50, 3 => 30, 4 => 30, 5 => 30, 6 => 24, 7 => 24, 8 => 14, 9 => 24, 10 => 24, 11 => 18, 12 => 24];
        $anchos = $anchosMin;

        foreach ($encabezados as $idx => $tituloCol) {
            $colNum = $idx + 1;
            $anchos[$colNum] = max($anchos[$colNum], mb_strlen($tituloCol, 'UTF-8') + 5);
        }

        $filasXml = [];
        $merges = [];

        // Fila 1: Banner de título
        $tituloBanner = 'REPORTE DE MONITOREO DE STOCK MÍNIMO - ' . mb_strtoupper($almNombre, 'UTF-8');
        $filasXml[] = $this->construirFilaCombinadaTexto(1, 1, $numColumnas, $tituloBanner, 1, 30);
        $merges[] = "A1:{$ultimaColumna}1";

        // Filas 2..4: Metadatos del reporte (almacén, fecha/hora de exportación y origen)
        $metadatos = [
            ['Almacén:', $textoAlmacen, 21],
            ['Fecha y hora de exportación:', $fechaExportacion, 21],
            ['Origen / Exportado por:', $textoOrigen, 21],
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
        $filaSeparador = $filaActual;
        $filasXml[] = "<row r=\"{$filaSeparador}\" ht=\"10\" customHeight=\"1\"/>";
        $filaActual++;

        // Fila 6: Encabezados de la tabla
        $filaHeader = $filaActual;
        $celdasHeader = [];
        foreach ($encabezados as $idx => $tituloCol) {
            $ref = self::indiceAColumna($idx + 1) . $filaHeader;
            $celdasHeader[] = $this->celdaTexto($ref, $tituloCol, 4);
        }
        $filasXml[] = "<row r=\"{$filaHeader}\" ht=\"26\" customHeight=\"1\">" . implode('', $celdasHeader) . '</row>';
        $filaActual++;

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
                    : '—';
                $familia = ($artEncontrado && !empty($registro['fam_nombre']))
                    ? trim((string) $registro['fam_nombre'])
                    : '—';
                $tipoFamilia = ($artEncontrado && !empty($registro['tfa_nombre']))
                    ? trim((string) $registro['tfa_nombre'])
                    : '—';
                $unidad = ($artEncontrado && !empty($registro['unidad_medida']))
                    ? trim((string) $registro['unidad_medida'])
                    : '—';

                $stockMinimo = (float) ($registro['stock_minimo'] ?? 0);
                $tieneStockActual = $artEncontrado && $registro['stock_actual'] !== null;
                $stockActual = $tieneStockActual ? (float) $registro['stock_actual'] : null;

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
                    $textoBandCorreo = '—';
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

                $fechaAct = self::formatearFechaSql($registro['fecha_actualizacion'] ?? null);

                // Estilos base de la fila (inactiva, cebra o normal)
                if (!$estaDisponible) {
                    $stLeft = 15;
                    $stWrap = 16;
                    $stCenter = 17;
                    $stNum = 18;
                } elseif ($esPar) {
                    $stLeft = 11;
                    $stWrap = 12;
                    $stCenter = 13;
                    $stNum = 14;
                } else {
                    $stLeft = 0;
                    $stWrap = 5;
                    $stCenter = 6;
                    $stNum = 7;
                }

                $celdas = [];
                $celdas[] = $this->celdaTexto("A{$filaActual}", $artCodigo, $stCenter);
                $celdas[] = $this->celdaTexto("B{$filaActual}", $artNombre, $artEncontrado ? $stWrap : 8);
                $celdas[] = $this->celdaTexto("C{$filaActual}", $categoria, $stLeft);
                $celdas[] = $this->celdaTexto("D{$filaActual}", $familia, $stLeft);
                $celdas[] = $this->celdaTexto("E{$filaActual}", $tipoFamilia, $stLeft);

                if ($tieneStockActual) {
                    $celdas[] = $this->celdaNumero("F{$filaActual}", $stockActual, $stNum);
                    $textoStockAncho = number_format($stockActual, 5, '.', ',');
                } elseif (!$artEncontrado) {
                    $celdas[] = $this->celdaTexto("F{$filaActual}", '—', $stCenter);
                    $textoStockAncho = '—';
                } else {
                    $celdas[] = $this->celdaTexto("F{$filaActual}", 'NULL', 10);
                    $textoStockAncho = 'NULL';
                }

                $celdas[] = $this->celdaNumero("G{$filaActual}", $stockMinimo, $stNum);
                $celdas[] = $this->celdaTexto("H{$filaActual}", $unidad, $stCenter);
                $celdas[] = $this->celdaTexto("I{$filaActual}", $textoBandStock, $estiloBandStock);
                $celdas[] = $this->celdaTexto("J{$filaActual}", $textoBandCorreo, $estiloBandCorreo);
                $celdas[] = $this->celdaTexto("K{$filaActual}", $textoEstado, $estiloEstado);
                $celdas[] = $this->celdaTexto("L{$filaActual}", $fechaAct, $stCenter);

                $alturaFila = mb_strlen($artNombre, 'UTF-8') > 45 ? 30 : 21;
                $filasXml[] = "<row r=\"{$filaActual}\" ht=\"{$alturaFila}\" customHeight=\"1\">" . implode('', $celdas) . '</row>';

                // Actualizar anchos estimados de columnas
                $valoresAncho = [
                    1 => $artCodigo,
                    2 => $artNombre,
                    3 => $categoria,
                    4 => $familia,
                    5 => $tipoFamilia,
                    6 => $textoStockAncho,
                    7 => number_format($stockMinimo, 5, '.', ','),
                    8 => $unidad,
                    9 => $textoBandStock,
                    10 => $textoBandCorreo,
                    11 => $textoEstado,
                    12 => $fechaAct,
                ];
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

        $nombreHoja = self::sanitizarNombreHoja('Stock ' . $almNombre);
        $sheetXml = $this->construirSheetXml(
            $ultimaColumna,
            $ultimaFila,
            $filaHeader,
            $colsXml,
            $filasXml,
            $merges
        );

        return $this->empaquetarXlsx(
            $nombreHoja,
            $tituloBanner,
            $usuario !== '' ? $usuario : 'Sistema de Alertas Tecnofilm',
            $sheetXml
        );
    }

    /**
     * Genera un nombre de archivo seguro para la descarga del Excel, incluyendo
     * el código y nombre del almacén junto con la fecha y hora de exportación.
     */
    public static function construirNombreArchivo(
        string $almCodigo,
        string $nombreAlmacen,
        ?DateTimeInterface $fecha = null
    ): string {
        $momento = $fecha ?? new DateTimeImmutable();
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
            'stock_%s_%s_%s.xlsx',
            $codLimpio,
            $slug,
            $momento->format('Y-m-d_H-i-s')
        );
    }

    private static function formatearFechaSql(mixed $valor): string
    {
        if ($valor instanceof DateTimeInterface) {
            return $valor->format('d/m/Y H:i:s');
        }

        if (is_string($valor) && trim($valor) !== '') {
            $ts = strtotime($valor);
            return $ts !== false ? date('d/m/Y H:i:s', $ts) : trim($valor);
        }

        return '—';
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

    private function construirSheetXml(
        string $ultimaColumna,
        int $ultimaFila,
        int $filaHeader,
        array $colsXml,
        array $filasXml,
        array $merges
    ): string {
        $filaCongelada = $filaHeader + 1;
        $autoFilterXml = "<autoFilter ref=\"A{$filaHeader}:{$ultimaColumna}{$ultimaFila}\"/>";

        $mergeXml = '';
        if (!empty($merges)) {
            $mergeTags = array_map(
                static fn(string $rango): string => "<mergeCell ref=\"{$rango}\"/>",
                $merges
            );
            $mergeXml = '<mergeCells count="' . count($merges) . '">' . implode('', $mergeTags) . '</mergeCells>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . "<dimension ref=\"A1:{$ultimaColumna}{$ultimaFila}\"/>"
            . '<sheetViews>'
            . '<sheetView tabSelected="1" workbookViewId="0">'
            . "<pane ySplit=\"{$filaHeader}\" topLeftCell=\"A{$filaCongelada}\" activePane=\"bottomLeft\" state=\"frozen\"/>"
            . "<selection pane=\"bottomLeft\" activeCell=\"A{$filaCongelada}\" sqref=\"A{$filaCongelada}\"/>"
            . '</sheetView>'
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
            . '<numFmts count="1">'
            . '<numFmt numFmtId="164" formatCode="#,##0.00000"/>'
            . '</numFmts>'
            . '<fonts count="7">'
            . '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="13"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF1E293B"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF15803D"/><name val="Calibri"/></font>'
            . '<font><sz val="10"/><color rgb="FF64748B"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="8">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F2229"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>'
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
            . '<cellXfs count="20">'
            // 0: Normal texto izquierda
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 1: Banner título
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 2: Etiqueta de metadatos
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 3: Valor de metadatos
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 4: Encabezado de tabla
            . '<xf numFmtId="0" fontId="3" fillId="4" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            // 5: Normal texto con ajuste de línea
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 6: Normal texto centrado
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 7: Normal numérico #,##0.00000
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 8: Badge Alerta (rojo)
            . '<xf numFmtId="0" fontId="4" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 9: Badge Activo / Con Stock (verde)
            . '<xf numFmtId="0" fontId="5" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 10: Badge Neutro / Muted
            . '<xf numFmtId="0" fontId="6" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 11: Cebra texto izquierda
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 12: Cebra texto con ajuste de línea
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 13: Cebra texto centrado
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 14: Cebra numérico #,##0.00000
            . '<xf numFmtId="164" fontId="0" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 15: Inactivo texto izquierda
            . '<xf numFmtId="0" fontId="6" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 16: Inactivo texto con ajuste de línea
            . '<xf numFmtId="0" fontId="6" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 17: Inactivo texto centrado
            . '<xf numFmtId="0" fontId="6" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 18: Inactivo numérico #,##0.00000
            . '<xf numFmtId="164" fontId="6" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 19: Fila mensaje vacío
            . '<xf numFmtId="0" fontId="6" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1">'
            . '<cellStyle name="Normal" xfId="0" builtinId="0"/>'
            . '</cellStyles>'
            . '</styleSheet>';
    }

    private function empaquetarXlsx(
        string $nombreHoja,
        string $titulo,
        string $autor,
        string $sheetXml
    ): string {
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
        $hojaEsc = self::limpiarXml($nombreHoja);
        $tituloEsc = self::limpiarXml($titulo);
        $autorEsc = self::limpiarXml($autor);

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '</Types>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . "<sheet name=\"{$hojaEsc}\" sheetId=\"1\" r:id=\"rId1\"/>"
            . '</sheets>'
            . '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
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
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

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
