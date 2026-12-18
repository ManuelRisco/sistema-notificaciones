<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Services;

use DateTimeImmutable;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Servicio generador de archivos Excel (.xlsx) mediante PhpSpreadsheet.
 */
class ExcelExportService
{
    private const FMT_ENTERO = '#,##0';
    private const FMT_USD = '"$"#,##0.000';
    private const COLOR_TEXTO = 'FF0F172A';
    private const COLOR_MUTED = 'FF64748B';
    private const COLOR_ALERTA = 'FF991B1B';
    private const COLOR_OK = 'FF15803D';

    /**
     * Genera el contenido binario de un archivo Excel (.xlsx) con los registros filtrados.
     *
     * @param array<int, array<string, mixed>> $registros
     * @param array<string, mixed>             $contexto
     * @throws RuntimeException Si falla la generación del paquete .xlsx.
     */
    public function generarReporteStock(array $registros, array $contexto): string
    {
        if (empty($registros)) {
            throw new RuntimeException('La tabla está vacía. No hay registros para exportar a Excel.');
        }

        $almCodigo = trim((string) ($contexto['alm_codigo'] ?? ''));
        $almNombre = trim((string) ($contexto['alm_nombre'] ?? 'Almacén'));
        $almacenesConsulta = is_array($contexto['almacenes_consulta'] ?? null)
            ? array_values(array_filter(array_map('strval', $contexto['almacenes_consulta']), static fn(string $v): bool => trim($v) !== ''))
            : ($almCodigo !== '' ? [$almCodigo] : []);
        $almacenesNombres = is_array($contexto['almacenes_nombres'] ?? null) ? $contexto['almacenes_nombres'] : [];
        $esPorCategoria = trim((string) ($contexto['modo_monitoreo'] ?? 'articulo')) === 'categoria';
        $desglosePorCategoria = is_array($contexto['desglose_por_categoria'] ?? null) ? $contexto['desglose_por_categoria'] : [];
        $articulosPendientes = is_array($contexto['articulos_pendientes'] ?? null) ? array_values($contexto['articulos_pendientes']) : [];
        $baseDatos = trim((string) ($contexto['base_datos'] ?? ''));
        $usuario = trim((string) ($contexto['usuario'] ?? ''));
        $fechaExportacion = trim((string) ($contexto['fecha_exportacion'] ?? date('d/m/Y H:i:s')));

        $textoAlmacen = $almCodigo !== '' ? "{$almCodigo} - {$almNombre}" : $almNombre;
        if (count($almacenesConsulta) > 1) {
            $etiquetas = array_map(static function (string $cod) use ($almacenesNombres): string {
                $nom = isset($almacenesNombres[$cod]) ? trim((string) $almacenesNombres[$cod]) : '';
                return $nom !== '' ? "{$nom} ({$cod})" : $cod;
            }, $almacenesConsulta);
            $textoAlmacen .= ' (Almacenes monitoreados: ' . implode(', ', $etiquetas) . ')';
        }

        $textoOrigen = implode('  |  ', array_filter([
            $baseDatos !== '' ? "BD: {$baseDatos}" : '',
            $usuario !== '' ? "Usuario: {$usuario}" : '',
        ])) ?: 'Sistema de Alertas de Stock';

        $tituloBanner = 'REPORTE DE MONITOREO DE STOCK MÍNIMO - ' . mb_strtoupper($almNombre, 'UTF-8');
        $autor = $usuario !== '' ? $usuario : 'Sistema de Alertas Tecnofilm';

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10)->getColor()->setARGB(self::COLOR_TEXTO);
        $spreadsheet->getProperties()->setTitle($tituloBanner)->setCreator($autor)->setLastModifiedBy($autor);

        $hoja1 = $spreadsheet->getActiveSheet();
        $hoja1->setTitle(self::sanitizarNombreHoja($almNombre));
        $this->llenarHojaPrincipal($hoja1, $registros, $esPorCategoria, $tituloBanner, $textoAlmacen, $fechaExportacion, $textoOrigen);

        if ($esPorCategoria) {
            $hoja2 = $spreadsheet->createSheet();
            $hoja2->setTitle(self::sanitizarNombreHoja('Detalle (Con stock)'));
            $this->llenarHojaDesglose($hoja2, $registros, $desglosePorCategoria, $almacenesConsulta, $almacenesNombres, $almNombre, $textoAlmacen, $fechaExportacion, $textoOrigen, true);

            $hoja3 = $spreadsheet->createSheet();
            $hoja3->setTitle(self::sanitizarNombreHoja('Detalle (Todos)'));
            $this->llenarHojaDesglose($hoja3, $registros, $desglosePorCategoria, $almacenesConsulta, $almacenesNombres, $almNombre, $textoAlmacen, $fechaExportacion, $textoOrigen, false);

            if (!empty($articulosPendientes)) {
                $hoja4 = $spreadsheet->createSheet();
                $hoja4->setTitle(self::sanitizarNombreHoja('Artículos Pendientes'));
                $this->llenarHojaPendientes($hoja4, $articulosPendientes, $almacenesConsulta, $almacenesNombres, $almNombre, $textoAlmacen, $fechaExportacion, $textoOrigen);
            }
        }

        $spreadsheet->setActiveSheetIndex(0);

        $archivoTemp = tempnam(sys_get_temp_dir(), 'xlsx_stock_');
        if ($archivoTemp === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal para generar el Excel.');
        }

        try {
            (new Xlsx($spreadsheet))->save($archivoTemp);
            $contenido = file_get_contents($archivoTemp);
            if ($contenido === false) {
                throw new RuntimeException('No se pudo leer el archivo Excel generado.');
            }
            return $contenido;
        } finally {
            $spreadsheet->disconnectWorksheets();
            @unlink($archivoTemp);
        }
    }

    public static function construirNombreArchivo(
        string $almCodigo,
        string $nombreAlmacen,
        ?DateTimeInterface $fecha = null
    ): string {
        $momento = $fecha ?? new DateTimeImmutable();
        $codLimpio = preg_replace('/[^A-Za-z0-9_-]/', '', trim($almCodigo)) ?: 'almacen';
        $slug = strtr(mb_strtolower(trim($nombreAlmacen), 'UTF-8'), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);
        $slug = trim(preg_replace('/[^a-z0-9]+/', '_', $slug) ?? '', '_') ?: 'reporte';

        return sprintf('stock_%s_%s_%s.xlsx', $codLimpio, $slug, $momento->format('Y-m-d_H-i-s'));
    }

    private function llenarHojaPrincipal(
        Worksheet $sheet,
        array $registros,
        bool $esPorCategoria,
        string $tituloBanner,
        string $textoAlmacen,
        string $fechaExportacion,
        string $textoOrigen
    ): void {
        if ($esPorCategoria) {
            $encabezados = ['Grupo', 'Categoría(s)', 'Art. con stock', 'Art. sin stock', 'Stock físico', 'Stock mínimo', 'Unidad', 'Prom. Costo', 'Band. stock', 'Band. correo', 'Estado'];
            $minW = [1 => 22, 2 => 40, 3 => 15, 4 => 15, 5 => 18, 6 => 18, 7 => 10, 8 => 16, 9 => 17, 10 => 20, 11 => 15];
            $maxW = [1 => 34, 2 => 64, 3 => 18, 4 => 18, 5 => 24, 6 => 24, 7 => 14, 8 => 20, 9 => 24, 10 => 24, 11 => 18];
        } else {
            $encabezados = ['Código', 'Artículo', 'Categoría', 'Familia', 'Tipo familia', 'Stock físico', 'Stock mínimo', 'Unidad', 'Band. stock', 'Band. correo', 'Estado'];
            $minW = [1 => 16, 2 => 34, 3 => 18, 4 => 18, 5 => 18, 6 => 18, 7 => 18, 8 => 10, 9 => 17, 10 => 20, 11 => 15];
            $maxW = [1 => 24, 2 => 50, 3 => 30, 4 => 30, 5 => 30, 6 => 24, 7 => 24, 8 => 14, 9 => 24, 10 => 24, 11 => 18];
        }

        $anchos = self::inicializarAnchos($encabezados, $minW, 5);
        $fila = $this->aplicarCabeceraHoja($sheet, $tituloBanner, $textoAlmacen, $fechaExportacion, $textoOrigen, $encabezados, 26);

        foreach ($registros as $reg) {
            $disp = ((int) ($reg['disponible'] ?? 1) === 1);
            $enc = !empty($reg['mae_art_codigo']);
            $colorBase = $disp ? self::COLOR_TEXTO : self::COLOR_MUTED;

            $artCod = trim((string) ($reg['art_codigo'] ?? ''));
            $artNom = $enc ? trim((string) ($reg['art_nombre'] ?? '')) : 'No encontrado en catálogo';
            $cat = ($enc && !empty($reg['categoria'])) ? trim((string) $reg['categoria']) : '-';
            $fam = ($enc && !empty($reg['fam_nombre'])) ? trim((string) $reg['fam_nombre']) : '-';
            $tfa = ($enc && !empty($reg['tfa_nombre'])) ? trim((string) $reg['tfa_nombre']) : '-';
            $ume = ($enc && !empty($reg['unidad_medida'])) ? trim((string) $reg['unidad_medida']) : '-';

            $minimo = (float) ($reg['stock_minimo'] ?? 0);
            $stockVal = ($enc && $reg['stock_actual'] !== null) ? (float) $reg['stock_actual'] : 0.0;
            $txtStock = $enc ? number_format($stockVal, 0, '.', ',') : '-';

            $txtBandStock = !$enc ? 'No encontrado' : (!empty($reg['band_stock']) ? 'Alerta de stock' : 'Con Stock');
            $colBandStock = (!$enc || !empty($reg['band_stock'])) ? self::COLOR_ALERTA : self::COLOR_OK;
            $txtBandCorreo = !$enc ? '-' : (!empty($reg['band_correo']) ? 'Correo enviado' : 'Correo no enviado');
            $colBandCorreo = (!$enc || empty($reg['band_correo'])) ? self::COLOR_MUTED : self::COLOR_ALERTA;
            $txtEstado = $disp ? 'Disponible' : 'No disponible';
            $colEstado = $disp ? self::COLOR_OK : self::COLOR_MUTED;

            if ($esPorCategoria) {
                $esGrp = !empty($reg['es_grupo']) || !empty($reg['id_grupo']);
                $grpTxt = $esGrp ? trim((string) ($reg['grupo_nombre'] ?? $artNom)) : '-';
                if ($esGrp) {
                    $partes = [];
                    foreach ((is_array($reg['categorias'] ?? null) ? $reg['categorias'] : []) as $cg) {
                        $cCod = trim((string) ($cg['lin_codigo'] ?? ''));
                        $cNom = trim((string) ($cg['nombre'] ?? ''));
                        $partes[] = $cNom !== '' ? "{$cCod} - {$cNom}" : $cCod;
                    }
                    $catsTxt = !empty($partes) ? implode(' | ', $partes) : 'Sin categorías asignadas';
                } else {
                    $catsTxt = $enc ? "{$artCod} - {$artNom}" : "{$artCod} - No encontrado en catálogo";
                }

                $cantTotal = (int) ($reg['cant_articulos'] ?? 0);
                $cantConStock = (int) ($reg['cant_articulos_con_stock'] ?? $cantTotal);
                $cantSinStock = max(0, $cantTotal - $cantConStock);
                $costo = ($enc && isset($reg['costo_dolar']) && $reg['costo_dolar'] !== null) ? (float) $reg['costo_dolar'] : null;

                $this->setTexto($sheet, 1, $fila, $grpTxt, $esGrp ? Alignment::HORIZONTAL_LEFT : Alignment::HORIZONTAL_CENTER, $colorBase);
                $this->setTexto($sheet, 2, $fila, $catsTxt, Alignment::HORIZONTAL_LEFT, ($esGrp || $enc) ? $colorBase : self::COLOR_ALERTA, true, !($esGrp || $enc));
                $this->setNumero($sheet, 3, $fila, $cantConStock, self::FMT_ENTERO, Alignment::HORIZONTAL_CENTER, $colorBase);
                $this->setNumero($sheet, 4, $fila, $cantSinStock, self::FMT_ENTERO, Alignment::HORIZONTAL_CENTER, $colorBase);
                $enc ? $this->setNumero($sheet, 5, $fila, $stockVal, self::FMT_ENTERO, Alignment::HORIZONTAL_RIGHT, $colorBase) : $this->setTexto($sheet, 5, $fila, '-', Alignment::HORIZONTAL_CENTER, $colorBase);
                $this->setNumero($sheet, 6, $fila, $minimo, self::FMT_ENTERO, Alignment::HORIZONTAL_RIGHT, $colorBase);
                $this->setTexto($sheet, 7, $fila, $ume, Alignment::HORIZONTAL_CENTER, $colorBase);
                $txtCosto = $this->setCosto($sheet, 8, $fila, $costo, $colorBase);
                $this->setBadge($sheet, 9, $fila, $txtBandStock, $colBandStock);
                $this->setBadge($sheet, 10, $fila, $txtBandCorreo, $colBandCorreo);
                $this->setBadge($sheet, 11, $fila, $txtEstado, $colEstado);

                self::actualizarAnchos($anchos, [1 => $grpTxt, 2 => $catsTxt, 3 => (string) $cantConStock, 4 => (string) $cantSinStock, 5 => $txtStock, 6 => number_format($minimo, 0, '.', ','), 7 => $ume, 8 => $txtCosto, 9 => $txtBandStock, 10 => $txtBandCorreo, 11 => $txtEstado]);
            } else {
                $this->setTexto($sheet, 1, $fila, $artCod, Alignment::HORIZONTAL_CENTER, $colorBase);
                $this->setTexto($sheet, 2, $fila, $artNom, Alignment::HORIZONTAL_LEFT, $enc ? $colorBase : self::COLOR_ALERTA, true, !$enc);
                $this->setTexto($sheet, 3, $fila, $cat, Alignment::HORIZONTAL_LEFT, $colorBase);
                $this->setTexto($sheet, 4, $fila, $fam, Alignment::HORIZONTAL_LEFT, $colorBase);
                $this->setTexto($sheet, 5, $fila, $tfa, Alignment::HORIZONTAL_LEFT, $colorBase);
                $enc ? $this->setNumero($sheet, 6, $fila, $stockVal, self::FMT_ENTERO, Alignment::HORIZONTAL_RIGHT, $colorBase) : $this->setTexto($sheet, 6, $fila, '-', Alignment::HORIZONTAL_CENTER, $colorBase);
                $this->setNumero($sheet, 7, $fila, $minimo, self::FMT_ENTERO, Alignment::HORIZONTAL_RIGHT, $colorBase);
                $this->setTexto($sheet, 8, $fila, $ume, Alignment::HORIZONTAL_CENTER, $colorBase);
                $this->setBadge($sheet, 9, $fila, $txtBandStock, $colBandStock);
                $this->setBadge($sheet, 10, $fila, $txtBandCorreo, $colBandCorreo);
                $this->setBadge($sheet, 11, $fila, $txtEstado, $colEstado);

                self::actualizarAnchos($anchos, [1 => $artCod, 2 => $artNom, 3 => $cat, 4 => $fam, 5 => $tfa, 6 => $txtStock, 7 => number_format($minimo, 0, '.', ','), 8 => $ume, 9 => $txtBandStock, 10 => $txtBandCorreo, 11 => $txtEstado]);
            }

            $sheet->getRowDimension($fila)->setRowHeight(mb_strlen($artNom, 'UTF-8') > 45 ? 30 : 21);
            $fila++;
        }

        $this->finalizarHoja($sheet, count($encabezados), $fila - 1, $anchos, $minW, $maxW);
    }

    private function llenarHojaDesglose(
        Worksheet $sheet,
        array $registros,
        array $desglosePorCategoria,
        array $almacenesConsulta,
        array $almacenesNombres,
        string $almNombre,
        string $textoAlmacen,
        string $fechaExportacion,
        string $textoOrigen,
        bool $soloConStock = true
    ): void {
        $encabezados = ['Grupo', 'Código Categoría', 'Categoría', 'Código Artículo', 'Artículo', 'Unidad'];
        $minW = [1 => 22, 2 => 18, 3 => 30, 4 => 18, 5 => 36, 6 => 10];
        $maxW = [1 => 34, 2 => 20, 3 => 44, 4 => 22, 5 => 52, 6 => 14];

        $colIdx = $this->agregarColumnasAlmacen($almacenesConsulta, $almacenesNombres, $encabezados, $minW, $maxW, 7, 18, 26, 18, 24);
        $encabezados[] = 'Estado Categoría';
        $minW[$colIdx] = 16;
        $maxW[$colIdx] = 20;

        $anchos = self::inicializarAnchos($encabezados, $minW, 4);
        $tituloDesglose = ($soloConStock
            ? 'DESGLOSE DE ARTÍCULOS CON STOCK POR CATEGORÍA - '
            : 'DESGLOSE DE ARTÍCULOS (TODOS) POR CATEGORÍA - ')
            . mb_strtoupper($almNombre, 'UTF-8');
        $fila = $this->aplicarCabeceraHoja($sheet, $tituloDesglose, $textoAlmacen, $fechaExportacion, $textoOrigen, $encabezados, 28);

        $entidades = [];
        foreach ($registros as $reg) {
            $esGrp = !empty($reg['es_grupo']) || !empty($reg['id_grupo']);
            $disp = ((int) ($reg['disponible'] ?? 1) === 1);
            if ($esGrp) {
                $nomGrp = trim((string) ($reg['grupo_nombre'] ?? $reg['art_nombre'] ?? 'Grupo'));
                $catsEnt = [];
                foreach ((is_array($reg['categorias'] ?? null) ? $reg['categorias'] : []) as $cg) {
                    $catsEnt[] = [
                        'grupo' => $nomGrp,
                        'lin_codigo' => trim((string) ($cg['lin_codigo'] ?? '')),
                        'cat_nombre' => trim((string) ($cg['nombre'] ?? '')),
                        'encontrado' => true,
                        'disponible' => $disp,
                    ];
                }
                if (!empty($catsEnt)) {
                    $entidades[] = [
                        'es_grupo' => true,
                        'nombre_grupo' => $nomGrp,
                        'disponible' => $disp,
                        'categorias' => $catsEnt,
                    ];
                }
            } else {
                $enc = !empty($reg['mae_art_codigo']);
                $entidades[] = [
                    'es_grupo' => false,
                    'nombre_grupo' => '-',
                    'disponible' => $disp,
                    'categorias' => [[
                        'grupo' => '-',
                        'lin_codigo' => trim((string) ($reg['lin_codigo'] ?? $reg['art_codigo'] ?? '')),
                        'cat_nombre' => $enc ? trim((string) ($reg['art_nombre'] ?? '')) : 'No encontrado en catálogo',
                        'encontrado' => $enc,
                        'disponible' => $disp,
                    ]],
                ];
            }
        }

        $acumGeneral = self::crearAcumuladorDesglose($almacenesConsulta);
        $numCols = count($encabezados);

        foreach ($entidades as $ent) {
            $acumGrupo = self::crearAcumuladorDesglose($almacenesConsulta);
            $esGrupo = $ent['es_grupo'];
            $mostrarSubtotalCat = !$esGrupo || count($ent['categorias']) > 1;
            $txtEstado = $ent['disponible'] ? 'Disponible' : 'No disponible';
            $colEstado = $ent['disponible'] ? self::COLOR_OK : self::COLOR_MUTED;

            foreach ($ent['categorias'] as $b) {
                $artsBase = $desglosePorCategoria[$b['lin_codigo']] ?? [];
                $artsReales = $soloConStock
                    ? array_values(array_filter(
                        $artsBase,
                        static fn(array $a): bool => (float) ($a['stock_actual'] ?? 0.0) > 0.0
                    ))
                    : $artsBase;

                $arts = $artsReales;
                if (empty($arts)) {
                    $msgVacio = $soloConStock
                        ? 'Sin artículos con stock físico mayor a cero'
                        : 'Sin artículos activos incluidos en el cálculo';
                    $arts = [['art_codigo' => '-', 'art_nombre' => $msgVacio, 'unidad_medida' => '-', 'stock_por_almacen' => [], 'costo_dolar_por_almacen' => [], 'stock_actual' => 0.0, 'costo_dolar' => null, '_vacio' => true]];
                }

                $acumCat = self::crearAcumuladorDesglose($almacenesConsulta);

                foreach ($arts as $art) {
                    $esVacio = !empty($art['_vacio']);
                    $colorBase = (!$esVacio && $b['disponible']) ? self::COLOR_TEXTO : self::COLOR_MUTED;
                    $artCod = trim((string) ($art['art_codigo'] ?? ''));
                    $artNom = trim((string) ($art['art_nombre'] ?? ''));
                    $ume = trim((string) ($art['unidad_medida'] ?? '')) ?: '-';

                    if (!$esVacio) {
                        self::acumularArticuloDesglose($acumCat, $art, $almacenesConsulta);
                        self::acumularArticuloDesglose($acumGrupo, $art, $almacenesConsulta);
                        self::acumularArticuloDesglose($acumGeneral, $art, $almacenesConsulta);
                    }

                    $this->setTexto($sheet, 1, $fila, $b['grupo'], $b['grupo'] !== '-' ? Alignment::HORIZONTAL_LEFT : Alignment::HORIZONTAL_CENTER, $colorBase, true);
                    $this->setTexto($sheet, 2, $fila, $b['lin_codigo'], Alignment::HORIZONTAL_CENTER, $colorBase);
                    $this->setTexto($sheet, 3, $fila, $b['cat_nombre'], Alignment::HORIZONTAL_LEFT, $b['encontrado'] ? $colorBase : self::COLOR_ALERTA, true, !$b['encontrado']);
                    $this->setTexto($sheet, 4, $fila, $artCod, Alignment::HORIZONTAL_CENTER, $colorBase);
                    $this->setTexto($sheet, 5, $fila, $artNom, Alignment::HORIZONTAL_LEFT, $colorBase, true);
                    $this->setTexto($sheet, 6, $fila, $ume, Alignment::HORIZONTAL_CENTER, $colorBase);

                    $valoresAncho = [1 => $b['grupo'], 2 => $b['lin_codigo'], 3 => $b['cat_nombre'], 4 => $artCod, 5 => $artNom, 6 => $ume];
                    $c = $this->llenarCeldasAlmacenYTotal($sheet, $fila, 7, $almacenesConsulta, $art, $colorBase, $valoresAncho);
                    $this->setBadge($sheet, $c, $fila, $txtEstado, $colEstado);
                    $valoresAncho[$c] = $txtEstado;

                    $sheet->getRowDimension($fila)->setRowHeight(max(mb_strlen($b['cat_nombre'], 'UTF-8'), mb_strlen($artNom, 'UTF-8')) > 45 ? 30 : 21);
                    self::actualizarAnchos($anchos, $valoresAncho);
                    $fila++;
                }

                if ($mostrarSubtotalCat && $acumCat['count'] > 0) {
                    $cantLabel = $acumCat['count'] === 1 ? '1 art.' : "{$acumCat['count']} arts.";
                    $etiquetaCat = $esGrupo
                        ? "Subtotal Categoría {$b['lin_codigo']} ({$cantLabel})"
                        : "TOTAL CATEGORÍA {$b['lin_codigo']} ({$cantLabel})";
                    $this->escribirFilaResumenDesglose(
                        $sheet,
                        $fila,
                        $numCols,
                        $b['grupo'],
                        $b['lin_codigo'],
                        $b['cat_nombre'],
                        $etiquetaCat,
                        $acumCat,
                        $almacenesConsulta,
                        $txtEstado,
                        'FFF1F5F9',
                        $anchos
                    );
                    $fila++;
                }
            }

            if ($esGrupo && $acumGrupo['count'] > 0) {
                $cantLabel = $acumGrupo['count'] === 1 ? '1 art.' : "{$acumGrupo['count']} arts.";
                $etiquetaGrupo = "TOTAL GRUPO: {$ent['nombre_grupo']} ({$cantLabel})";
                $this->escribirFilaResumenDesglose(
                    $sheet,
                    $fila,
                    $numCols,
                    $ent['nombre_grupo'],
                    '-',
                    'Consolidado del grupo',
                    $etiquetaGrupo,
                    $acumGrupo,
                    $almacenesConsulta,
                    $txtEstado,
                    'FFE2E8F0',
                    $anchos
                );
                $fila++;
            }
        }

        $ultimaFilaFiltro = max(6, $fila - 1);

        if ($acumGeneral['count'] > 0) {
            $modoTxt = $soloConStock ? 'Solo con stock' : 'Todos los artículos';
            $cantLabel = $acumGeneral['count'] === 1 ? '1 art.' : "{$acumGeneral['count']} arts.";
            $this->escribirFilaResumenDesglose(
                $sheet,
                $fila,
                $numCols,
                'TOTAL GENERAL',
                '-',
                $modoTxt,
                "PROMEDIO Y STOCK GENERAL ({$cantLabel})",
                $acumGeneral,
                $almacenesConsulta,
                '-',
                'FFDBEAFE',
                $anchos,
                true
            );
            $fila++;
        }

        $this->finalizarHoja($sheet, $numCols, max(6, $fila - 1), $anchos, $minW, $maxW, $ultimaFilaFiltro);
    }

    private function llenarHojaPendientes(
        Worksheet $sheet,
        array $articulosPendientes,
        array $almacenesConsulta,
        array $almacenesNombres,
        string $almNombre,
        string $textoAlmacen,
        string $fechaExportacion,
        string $textoOrigen
    ): void {
        $encabezados = ['Grupo', 'Cód. Categoría', 'Categoría', 'Código Artículo', 'Artículo', 'Unidad'];
        $minW = [1 => 20, 2 => 15, 3 => 28, 4 => 18, 5 => 36, 6 => 10];
        $maxW = [1 => 30, 2 => 18, 3 => 44, 4 => 22, 5 => 52, 6 => 14];

        $colIdx = $this->agregarColumnasAlmacen($almacenesConsulta, $almacenesNombres, $encabezados, $minW, $maxW, 7, 16, 24, 16, 22);
        $encabezados[] = 'Fecha Detección';
        $minW[$colIdx] = 18;
        $maxW[$colIdx] = 22;

        $anchos = self::inicializarAnchos($encabezados, $minW, 4);
        $fila = $this->aplicarCabeceraHoja($sheet, 'ARTÍCULOS NUEVOS PENDIENTES DE REVISIÓN - ' . mb_strtoupper($almNombre, 'UTF-8'), $textoAlmacen, $fechaExportacion, $textoOrigen, $encabezados, 30);

        foreach ($articulosPendientes as $art) {
            $grpNom = trim((string) ($art['grupo_nombre'] ?? ''));
            $grpTxt = $grpNom !== '' ? $grpNom : '-';
            $linCod = trim((string) ($art['lin_codigo'] ?? ''));
            $linNom = trim((string) ($art['lin_nombre'] ?? ''));
            $artCod = trim((string) ($art['art_codigo'] ?? ''));
            $artNom = trim((string) ($art['art_nombre'] ?? ''));
            $umeTxt = trim((string) ($art['unidad_medida'] ?? '')) ?: '-';
            $fechaDet = trim((string) ($art['fecha_deteccion'] ?? '')) ?: '-';

            $this->setTexto($sheet, 1, $fila, $grpTxt, $grpNom !== '' ? Alignment::HORIZONTAL_LEFT : Alignment::HORIZONTAL_CENTER, self::COLOR_TEXTO, true);
            $this->setTexto($sheet, 2, $fila, $linCod, Alignment::HORIZONTAL_CENTER, self::COLOR_TEXTO);
            $this->setTexto($sheet, 3, $fila, $linNom, Alignment::HORIZONTAL_LEFT, self::COLOR_TEXTO, true);
            $this->setTexto($sheet, 4, $fila, $artCod, Alignment::HORIZONTAL_CENTER, self::COLOR_TEXTO);
            $this->setTexto($sheet, 5, $fila, $artNom, Alignment::HORIZONTAL_LEFT, self::COLOR_TEXTO, true);
            $this->setTexto($sheet, 6, $fila, $umeTxt, Alignment::HORIZONTAL_CENTER, self::COLOR_TEXTO);

            $valoresAncho = [1 => $grpTxt, 2 => $linCod, 3 => $linNom, 4 => $artCod, 5 => $artNom, 6 => $umeTxt];
            $c = $this->llenarCeldasAlmacenYTotal($sheet, $fila, 7, $almacenesConsulta, $art, self::COLOR_TEXTO, $valoresAncho);
            $this->setTexto($sheet, $c, $fila, $fechaDet, Alignment::HORIZONTAL_CENTER, self::COLOR_TEXTO);
            $valoresAncho[$c] = $fechaDet;

            $sheet->getRowDimension($fila)->setRowHeight(mb_strlen($artNom, 'UTF-8') > 45 ? 30 : 21);
            self::actualizarAnchos($anchos, $valoresAncho);
            $fila++;
        }

        $this->finalizarHoja($sheet, count($encabezados), max(6, $fila - 1), $anchos, $minW, $maxW);
    }

    private function aplicarCabeceraHoja(
        Worksheet $sheet,
        string $tituloBanner,
        string $textoAlmacen,
        string $fechaExportacion,
        string $textoOrigen,
        array $encabezados,
        int $alturaHeader
    ): int {
        $ultimaCol = Coordinate::stringFromColumnIndex(count($encabezados));

        // Fila 1: Banner
        $sheet->mergeCells("A1:{$ultimaCol}1");
        $sheet->setCellValueExplicit('A1', $tituloBanner, DataType::TYPE_STRING);
        $sheet->getStyle("A1:{$ultimaCol}1")->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['argb' => self::COLOR_TEXTO]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        // Filas 2..4: Metadatos
        $metadatos = [
            2 => ['Almacén:', $textoAlmacen],
            3 => ['Fecha y hora de exportación:', $fechaExportacion],
            4 => ['Origen / Exportado por:', $textoOrigen],
        ];
        foreach ($metadatos as $f => [$etiq, $val]) {
            $sheet->mergeCells("A{$f}:B{$f}");
            $sheet->mergeCells("C{$f}:{$ultimaCol}{$f}");
            $sheet->setCellValueExplicit("A{$f}", $etiq, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$f}", $val, DataType::TYPE_STRING);
            $sheet->getStyle("A{$f}:B{$f}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF1E293B']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getStyle("C{$f}:{$ultimaCol}{$f}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
            $sheet->getRowDimension($f)->setRowHeight(21);
        }
        $sheet->getStyle("A2:{$ultimaCol}4")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFCBD5E1');

        // Fila 5: Separador
        $sheet->getRowDimension(5)->setRowHeight(10);

        // Fila 6: Encabezados de tabla
        foreach ($encabezados as $idx => $titulo) {
            $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($idx + 1) . '6', $titulo, DataType::TYPE_STRING);
        }
        $sheet->getStyle("A6:{$ultimaCol}6")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1F2229']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF334155']]],
        ]);
        $sheet->getRowDimension(6)->setRowHeight($alturaHeader);

        return 7;
    }

    private function finalizarHoja(Worksheet $sheet, int $numCols, int $ultimaFila, array $anchos, array $minW, array $maxW, ?int $ultimaFilaFiltro = null): void
    {
        $ultimaCol = Coordinate::stringFromColumnIndex($numCols);
        if ($ultimaFila >= 7) {
            $sheet->getStyle("A7:{$ultimaCol}{$ultimaFila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFCBD5E1');
            $sheet->getStyle("A7:{$ultimaCol}{$ultimaFila}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        }

        for ($c = 1; $c <= $numCols; $c++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(max($minW[$c], min($maxW[$c], $anchos[$c])));
        }

        $filaFiltro = $ultimaFilaFiltro !== null ? max(6, $ultimaFilaFiltro) : max(6, $ultimaFila);
        $sheet->setAutoFilter("A6:{$ultimaCol}{$filaFiltro}");
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->setShowGridlines(true);
    }

    /**
     * Inicializa acumuladores de stock y costo ponderado por almacén y total para subtotales Excel.
     *
     * @param string[] $almacenesConsulta
     * @return array{
     *   count: int,
     *   stock_por_almacen: array<string, float>,
     *   costo_suma_por_almacen: array<string, float>,
     *   costo_cnt_por_almacen: array<string, int>,
     *   stock_total: float,
     *   costo_suma_total: float,
     *   costo_cnt_total: int,
     *   unidades: array<string, bool>
     * }
     */
    private static function crearAcumuladorDesglose(array $almacenesConsulta): array
    {
        return [
            'count' => 0,
            'stock_por_almacen' => array_fill_keys($almacenesConsulta, 0.0),
            'costo_suma_por_almacen' => array_fill_keys($almacenesConsulta, 0.0),
            'costo_cnt_por_almacen' => array_fill_keys($almacenesConsulta, 0),
            'stock_total' => 0.0,
            'costo_suma_total' => 0.0,
            'costo_cnt_total' => 0,
            'unidades' => [],
        ];
    }

    /**
     * Acumula stock y costo ponderado (suma y conteo de ingresos OC) de un artículo.
     *
     * @param array<string, mixed> $acum
     * @param array<string, mixed> $art
     * @param string[]             $almacenesConsulta
     */
    private static function acumularArticuloDesglose(array &$acum, array $art, array $almacenesConsulta): void
    {
        $acum['count']++;
        $acum['stock_total'] += (float) ($art['stock_actual'] ?? 0.0);
        $acum['costo_suma_total'] += (float) ($art['costo_dolar_suma'] ?? 0.0);
        $acum['costo_cnt_total'] += (int) ($art['costo_dolar_cnt'] ?? 0);

        $ume = trim((string) ($art['unidad_medida'] ?? ''));
        if ($ume !== '' && $ume !== '-') {
            $acum['unidades'][$ume] = true;
        }

        $stockPorAlm = is_array($art['stock_por_almacen'] ?? null) ? $art['stock_por_almacen'] : [];
        $costoSumaAlm = is_array($art['costo_dolar_suma_por_almacen'] ?? null) ? $art['costo_dolar_suma_por_almacen'] : [];
        $costoCntAlm = is_array($art['costo_dolar_cnt_por_almacen'] ?? null) ? $art['costo_dolar_cnt_por_almacen'] : [];

        foreach ($almacenesConsulta as $codAlm) {
            $acum['stock_por_almacen'][$codAlm] += (float) ($stockPorAlm[$codAlm] ?? 0.0);
            $acum['costo_suma_por_almacen'][$codAlm] += (float) ($costoSumaAlm[$codAlm] ?? 0.0);
            $acum['costo_cnt_por_almacen'][$codAlm] += (int) ($costoCntAlm[$codAlm] ?? 0);
        }
    }

    /**
     * Escribe una fila de subtotal o total general con stock acumulado y Prom. Costo ponderado.
     *
     * @param array<string, mixed> $acum
     * @param string[]             $almacenesConsulta
     * @param array<int, int>      $anchos
     */
    private function escribirFilaResumenDesglose(
        Worksheet $sheet,
        int $fila,
        int $numCols,
        string $grupoTxt,
        string $linCodTxt,
        string $catNomTxt,
        string $etiquetaResumen,
        array $acum,
        array $almacenesConsulta,
        string $estadoTxt,
        string $colorFondoArgb,
        array &$anchos,
        bool $bordeSuperiorDestacado = false
    ): void {
        $umeResumen = match (count($acum['unidades'])) {
            0 => '-',
            1 => (string) array_key_first($acum['unidades']),
            default => 'MIX',
        };

        $costoPorAlm = [];
        foreach ($almacenesConsulta as $codAlm) {
            $cntAlm = (int) ($acum['costo_cnt_por_almacen'][$codAlm] ?? 0);
            $costoPorAlm[$codAlm] = $cntAlm > 0
                ? ((float) $acum['costo_suma_por_almacen'][$codAlm] / $cntAlm)
                : null;
        }
        $costoTotal = $acum['costo_cnt_total'] > 0
            ? ($acum['costo_suma_total'] / $acum['costo_cnt_total'])
            : null;

        $artResumen = [
            'stock_por_almacen' => $acum['stock_por_almacen'],
            'costo_dolar_por_almacen' => $costoPorAlm,
            'stock_actual' => $acum['stock_total'],
            'costo_dolar' => $costoTotal,
        ];

        $this->setTexto($sheet, 1, $fila, $grupoTxt, $grupoTxt !== '-' ? Alignment::HORIZONTAL_LEFT : Alignment::HORIZONTAL_CENTER, self::COLOR_TEXTO, true, true);
        $this->setTexto($sheet, 2, $fila, $linCodTxt, Alignment::HORIZONTAL_CENTER, self::COLOR_TEXTO, false, true);
        $this->setTexto($sheet, 3, $fila, $catNomTxt, Alignment::HORIZONTAL_LEFT, self::COLOR_TEXTO, true, true);
        $this->setTexto($sheet, 4, $fila, '-', Alignment::HORIZONTAL_CENTER, self::COLOR_MUTED, false, true);
        $this->setTexto($sheet, 5, $fila, $etiquetaResumen, Alignment::HORIZONTAL_LEFT, self::COLOR_TEXTO, true, true);
        $this->setTexto($sheet, 6, $fila, $umeResumen, Alignment::HORIZONTAL_CENTER, self::COLOR_TEXTO, false, true);

        $valoresAncho = [
            1 => $grupoTxt,
            2 => $linCodTxt,
            3 => $catNomTxt,
            4 => '-',
            5 => $etiquetaResumen,
            6 => $umeResumen,
        ];
        $c = $this->llenarCeldasAlmacenYTotal($sheet, $fila, 7, $almacenesConsulta, $artResumen, self::COLOR_TEXTO, $valoresAncho);
        $this->setTexto($sheet, $c, $fila, $estadoTxt, Alignment::HORIZONTAL_CENTER, self::COLOR_TEXTO, false, true);
        $valoresAncho[$c] = $estadoTxt;

        $ultimaCol = Coordinate::stringFromColumnIndex($numCols);
        $rango = "A{$fila}:{$ultimaCol}{$fila}";
        $sheet->getStyle($rango)->getFont()->setBold(true);
        $sheet->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($colorFondoArgb);
        if ($bordeSuperiorDestacado) {
            $sheet->getStyle($rango)->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setARGB('FF1E3A8A');
        }
        $sheet->getRowDimension($fila)->setRowHeight(23);
        self::actualizarAnchos($anchos, $valoresAncho);
    }

    private function setTexto(Worksheet $sheet, int $col, int $row, string $val, string $align, string $color, bool $wrap = false, bool $bold = false): void
    {
        $ref = Coordinate::stringFromColumnIndex($col) . $row;
        $sheet->setCellValueExplicit($ref, $val, DataType::TYPE_STRING);
        $style = $sheet->getStyle($ref);
        $style->getAlignment()->setHorizontal($align)->setWrapText($wrap);
        if ($color !== self::COLOR_TEXTO) {
            $style->getFont()->getColor()->setARGB($color);
        }
        if ($bold) {
            $style->getFont()->setBold(true);
        }
    }

    private function setBadge(Worksheet $sheet, int $col, int $row, string $val, string $color): void
    {
        $this->setTexto($sheet, $col, $row, $val, Alignment::HORIZONTAL_CENTER, $color, false, $color !== self::COLOR_MUTED);
    }

    private function setNumero(Worksheet $sheet, int $col, int $row, float|int $val, string $fmt, string $align, string $color): void
    {
        $ref = Coordinate::stringFromColumnIndex($col) . $row;
        $sheet->setCellValueExplicit($ref, $val, DataType::TYPE_NUMERIC);
        $style = $sheet->getStyle($ref);
        $style->getNumberFormat()->setFormatCode($fmt);
        $style->getAlignment()->setHorizontal($align);
        if ($color !== self::COLOR_TEXTO) {
            $style->getFont()->getColor()->setARGB($color);
        }
    }

    private function setCosto(Worksheet $sheet, int $col, int $row, ?float $costo, string $color): string
    {
        if ($costo !== null && $costo > 0.0) {
            $this->setNumero($sheet, $col, $row, $costo, self::FMT_USD, Alignment::HORIZONTAL_RIGHT, $color);
            return '$' . number_format($costo, 3, '.', ',');
        }
        $this->setTexto($sheet, $col, $row, '-', Alignment::HORIZONTAL_CENTER, $color);
        return '-';
    }

    private function agregarColumnasAlmacen(
        array $almacenesConsulta,
        array $almacenesNombres,
        array &$encabezados,
        array &$minW,
        array &$maxW,
        int $colIdx,
        int $minStock,
        int $maxStock,
        int $minTot,
        int $maxTot
    ): int {
        foreach ($almacenesConsulta as $codAlm) {
            $nomAlm = isset($almacenesNombres[$codAlm]) ? trim((string) $almacenesNombres[$codAlm]) : '';
            $encabezados[] = $nomAlm !== '' ? "{$nomAlm} ({$codAlm})" : "Stock {$codAlm}";
            $minW[$colIdx] = $minStock;
            $maxW[$colIdx] = $maxStock;
            $colIdx++;

            $encabezados[] = "Prom. Costo ({$codAlm})";
            $minW[$colIdx] = 17;
            $maxW[$colIdx] = 22;
            $colIdx++;
        }

        $encabezados[] = 'Stock Total';
        $minW[$colIdx] = $minTot;
        $maxW[$colIdx] = $maxTot;
        $colIdx++;

        $encabezados[] = 'Prom. Costo';
        $minW[$colIdx] = 16;
        $maxW[$colIdx] = 20;
        return $colIdx + 1;
    }

    private function llenarCeldasAlmacenYTotal(
        Worksheet $sheet,
        int $row,
        int $colStart,
        array $almacenesConsulta,
        array $art,
        string $color,
        array &$valoresAncho
    ): int {
        $stockPorAlm = is_array($art['stock_por_almacen'] ?? null) ? $art['stock_por_almacen'] : [];
        $costoPorAlm = is_array($art['costo_dolar_por_almacen'] ?? null) ? $art['costo_dolar_por_almacen'] : [];
        $c = $colStart;

        foreach ($almacenesConsulta as $codAlm) {
            $valAlm = (float) ($stockPorAlm[$codAlm] ?? 0.0);
            $this->setNumero($sheet, $c, $row, $valAlm, self::FMT_ENTERO, Alignment::HORIZONTAL_RIGHT, $color);
            $valoresAncho[$c++] = number_format($valAlm, 0, '.', ',');

            $valCosto = isset($costoPorAlm[$codAlm]) && $costoPorAlm[$codAlm] !== null ? (float) $costoPorAlm[$codAlm] : null;
            $valoresAncho[$c] = $this->setCosto($sheet, $c, $row, $valCosto, $color);
            $c++;
        }

        $stockTotal = (float) ($art['stock_actual'] ?? 0.0);
        $this->setNumero($sheet, $c, $row, $stockTotal, self::FMT_ENTERO, Alignment::HORIZONTAL_RIGHT, $color);
        $valoresAncho[$c++] = number_format($stockTotal, 0, '.', ',');

        $costoTot = isset($art['costo_dolar']) && $art['costo_dolar'] !== null ? (float) $art['costo_dolar'] : null;
        $valoresAncho[$c] = $this->setCosto($sheet, $c, $row, $costoTot, $color);
        return $c + 1;
    }

    private static function sanitizarNombreHoja(string $nombre): string
    {
        $limpio = preg_replace('/[\\\\\/\?\*\[\]\:]/', '', trim($nombre)) ?: 'Reporte Stock';
        return mb_strlen($limpio, 'UTF-8') > 31 ? rtrim(mb_substr($limpio, 0, 31, 'UTF-8')) : $limpio;
    }

    private static function inicializarAnchos(array $encabezados, array $minW, int $margen): array
    {
        $anchos = $minW;
        foreach ($encabezados as $idx => $titulo) {
            $c = $idx + 1;
            $anchos[$c] = max($anchos[$c], mb_strlen($titulo, 'UTF-8') + $margen);
        }
        return $anchos;
    }

    private static function actualizarAnchos(array &$anchos, array $valoresAncho): void
    {
        foreach ($valoresAncho as $col => $val) {
            $largo = mb_strlen($val, 'UTF-8') + 3;
            if ($largo > $anchos[$col]) {
                $anchos[$col] = $largo;
            }
        }
    }
}
