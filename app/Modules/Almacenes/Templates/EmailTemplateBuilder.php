<?php

declare(strict_types=1);

namespace App\Modules\Almacenes\Templates;

use DateTimeImmutable;
use RuntimeException;

/**
 * Constructor de plantillas HTML y texto plano para los correos de alertas de stock
 * y detección de artículos nuevos pendientes.
 */
class EmailTemplateBuilder
{
    private const TH_LEFT = 'padding:7px 8px;text-align:left;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;';
    private const TH_RIGHT = 'padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;';
    private const TH_ALM = 'padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;vertical-align:bottom;';
    private const TD_BASE = 'padding:6px 8px;font-size:11.5px;border-bottom:1px solid #e2e8f0;';
    private const TD_NUM = 'padding:6px 8px;text-align:right;font-size:11.5px;white-space:nowrap;border-bottom:1px solid #e2e8f0;';
    private const TD_FOOT = 'padding:7px 8px;text-align:right;font-size:11.5px;font-weight:bold;color:#0f172a;white-space:nowrap;';

    public function __construct(private string $rutaLogoFooter)
    {
    }

    /**
     * Construye el asunto y cuerpos HTML/texto para un correo exclusivo de artículos nuevos pendientes.
     *
     * @param array<int, array<string, mixed>> $articulosNuevos
     * @return array{asunto: string, cuerpo_html: string, cuerpo_texto: string}
     */
    public function construirMensajeArticulosNuevos(
        string $almCodigo,
        array $articulosNuevos,
        array $opciones = []
    ): array {
        if (empty($articulosNuevos)) {
            throw new RuntimeException('No existen artículos nuevos pendientes para generar el mensaje.');
        }

        $almCodigo = trim($almCodigo);
        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó el almacén para generar el mensaje de artículos nuevos.');
        }

        $nombreAlmacen = function_exists('getNombreAlmacen') ? getNombreAlmacen($almCodigo) : "Almacén {$almCodigo}";
        [$almacenesConsulta, $almacenesNombres] = $this->resolverContextoAlmacenesCorreo($almCodigo, $opciones);

        $fecha = (new DateTimeImmutable())->format('d/m/Y H:i:s');
        $cantidad = count($articulosNuevos);
        $etiquetaAlmacenes = function_exists('getEtiquetaAlmacenes') ? getEtiquetaAlmacenes($almCodigo) : $almCodigo;
        $prefijoAlmacen = (function_exists('esAlmacenCompuesto') && esAlmacenCompuesto($almCodigo)) ? 'Almacenes' : 'Almacén';

        $textoCantidad = $cantidad === 1
            ? '1 artículo nuevo pendiente de revisión'
            : "{$cantidad} artículos nuevos pendientes de revisión";

        $tablaHtml = $this->construirTablaPendientesEmailHtml($articulosNuevos, $almacenesConsulta, $almacenesNombres);
        $contenidoHtml = "
        <div style='padding:10px 14px;background-color:#fffbeb;border:1px solid #fde68a;border-radius:6px;margin-bottom:14px;font-size:12.5px;color:#92400e;'>
            <strong>Importante:</strong> Estos artículos quedaron en estado <strong>PENDIENTE</strong> y <strong>no suman</strong> en el cálculo de stock de la categoría hasta que se revisen en el sistema.
        </div>
        {$tablaHtml}";

        $cuerpoHtml = $this->construirPlantillaCorreoHtml(
            '980px',
            '#b45309',
            'NUEVOS ARTÍCULOS DETECTADOS EN CATEGORÍAS',
            $prefijoAlmacen,
            $etiquetaAlmacenes,
            $nombreAlmacen,
            $textoCantidad,
            $contenidoHtml,
            $fecha
        );

        $seccionTexto = $this->construirSeccionArticulosNuevosTexto($articulosNuevos, $almacenesConsulta, true);
        $cuerpoTexto =
            "NUEVOS ARTÍCULOS DETECTADOS (PENDIENTES DE REVISIÓN) - {$nombreAlmacen} ({$prefijoAlmacen} {$etiquetaAlmacenes})\n"
            . "====================================\n"
            . "Artículos nuevos pendientes: {$cantidad}\n"
            . "Fecha: {$fecha}\n"
            . "====================================\n\n"
            . $seccionTexto
            . "\n\nAcción requerida: Ingrese al sistema de alertas para revisar el stock mínimo de las categorías/grupos afectados y aprobar o excluir cada artículo.\n\n"
            . 'Este es un correo automático, no mande una respuesta por aquí.';

        return [
            'asunto' => "[ARTÍCULOS NUEVOS PENDIENTES] {$nombreAlmacen} - TECNOFILM",
            'cuerpo_html' => $cuerpoHtml,
            'cuerpo_texto' => $cuerpoTexto,
        ];
    }

    /**
     * Construye el asunto y los cuerpos HTML/texto para un correo de alerta de stock mínimo.
     *
     * @return array{asunto: string, cuerpo_html: string, cuerpo_texto: string}
     */
    public function construirMensajeAlertas(
        string $almCodigo,
        array $articulos,
        array $opciones = []
    ): array {
        if (empty($articulos)) {
            throw new RuntimeException('No existen artículos para generar la alerta.');
        }

        $almCodigo = trim($almCodigo);
        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó el almacén para generar el mensaje de alerta.');
        }

        $esPorCategoria = function_exists('esMonitoreoPorCategoria') && esMonitoreoPorCategoria($almCodigo);
        $nombreAlmacen = function_exists('getNombreAlmacen') ? getNombreAlmacen($almCodigo) : "Almacén {$almCodigo}";
        [$almacenesConsulta, $almacenesNombres] = $this->resolverContextoAlmacenesCorreo($almCodigo, $opciones);

        $articulosNuevosPendientes = is_array($opciones['articulos_nuevos_pendientes'] ?? null)
            ? array_values($opciones['articulos_nuevos_pendientes'])
            : [];

        $desglosePorCategoria = is_array($opciones['desglose_por_categoria'] ?? null) ? $opciones['desglose_por_categoria'] : [];
        foreach ($articulos as $item) {
            $codItem = trim((string) ($item['art_codigo'] ?? $item['lin_codigo'] ?? ''));
            if ($codItem !== '' && !isset($desglosePorCategoria[$codItem]) && is_array($item['articulos_desglose'] ?? null)) {
                $desglosePorCategoria[$codItem] = $item['articulos_desglose'];
            }
        }

        $fecha = (new DateTimeImmutable())->format('d/m/Y H:i:s');
        $tarjetasHtml = '';
        $lineasTexto = [];
        $cantGrupos = 0;
        $cantCategoriasSueltas = 0;

        foreach ($articulos as $articulo) {
            $esGrupoItem = (($articulo['modo_monitoreo'] ?? '') === 'grupo') || !empty($articulo['id_grupo']);
            if ($esGrupoItem) {
                $cantGrupos++;
            } elseif ($esPorCategoria) {
                $cantCategoriasSueltas++;
            }

            $codItem = trim((string) ($articulo['art_codigo'] ?? $articulo['lin_codigo'] ?? ''));
            $desgloseCategoria = $desglosePorCategoria[$codItem]
                ?? (is_array($articulo['articulos_desglose'] ?? null) ? $articulo['articulos_desglose'] : []);

            $bloque = $this->formatearArticuloParaCorreo(
                $articulo,
                $esPorCategoria,
                $desgloseCategoria,
                $almacenesConsulta,
                $almacenesNombres,
                $desglosePorCategoria
            );
            $tarjetasHtml .= $bloque['html'];
            $lineasTexto[] = $bloque['texto'];
        }

        $seccionNuevosHtml = $this->construirSeccionArticulosNuevosHtml($articulosNuevosPendientes, $almacenesConsulta, $almacenesNombres);
        $seccionNuevosTexto = $this->construirSeccionArticulosNuevosTexto($articulosNuevosPendientes, $almacenesConsulta);
        $cantidad = count($articulos);

        return [
            'asunto' => "[ALERTA DE STOCK] {$nombreAlmacen} - TECNOFILM",
            'cuerpo_html' => $this->construirCuerpoHtml($almCodigo, $nombreAlmacen, $cantidad, $tarjetasHtml, $fecha, $esPorCategoria, $cantGrupos, $cantCategoriasSueltas, $seccionNuevosHtml),
            'cuerpo_texto' => $this->construirCuerpoTexto($almCodigo, $nombreAlmacen, $cantidad, $lineasTexto, $fecha, $esPorCategoria, $cantGrupos, $cantCategoriasSueltas, $seccionNuevosTexto),
        ];
    }

    private static function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function formatearCantidadDesglose(float $valor, string $unidad = '', bool $guionSiCero = false): string
    {
        if ($guionSiCero && abs($valor) < 0.000001) {
            return '-';
        }
        $fmt = number_format($valor, 0, '.', ',');
        return $unidad !== '' ? "{$fmt} {$unidad}" : $fmt;
    }

    private static function formatearCostoDolar(?float $valor, string $vacio = '-'): string
    {
        return ($valor === null || $valor <= 0.0) ? $vacio : ('$' . number_format($valor, 3, '.', ','));
    }

    private static function resolverUnidadFooter(array $articulosDesglose, string $unidadCategoria): string
    {
        $unidadesSet = [];
        foreach ($articulosDesglose as $art) {
            $ume = trim((string) ($art['unidad_medida'] ?? ''));
            if ($ume !== '') {
                $unidadesSet[$ume] = true;
            }
        }
        if (count($unidadesSet) === 1) {
            return (string) array_key_first($unidadesSet);
        }
        return ($unidadCategoria !== '' && $unidadCategoria !== 'MIX') ? $unidadCategoria : '';
    }

    /** @return array{html: string, texto: string} */
    private function formatearArticuloParaCorreo(
        array $articulo,
        bool $esPorCategoria = false,
        array $articulosDesglose = [],
        array $almacenesConsulta = [],
        array $almacenesNombres = [],
        array $mapaDesgloseGlobal = []
    ): array {
        $esGrupo = (($articulo['modo_monitoreo'] ?? '') === 'grupo') || !empty($articulo['id_grupo']);
        $esPorCategoria = $esPorCategoria || $esGrupo || (($articulo['modo_monitoreo'] ?? '') === 'categoria');

        $codigo = trim((string) ($articulo['art_codigo'] ?? ''));
        $descripcion = trim((string) ($articulo['descripcion'] ?? ''));
        $grupoNombre = trim((string) ($articulo['grupo_nombre'] ?? $descripcion));
        $categoriasGrupo = is_array($articulo['categorias'] ?? null) ? $articulo['categorias'] : [];
        $unidad = trim((string) ($articulo['unidad_medida'] ?? '')) ?: 'UND';
        $categoria = trim((string) ($articulo['categoria'] ?? ''));
        $famNombre = trim((string) ($articulo['fam_nombre'] ?? ''));
        $tfaNombre = trim((string) ($articulo['tfa_nombre'] ?? ''));
        $cantArticulos = (int) ($articulo['cant_articulos'] ?? 0) ?: count($articulosDesglose);

        $stockActual = (float) ($articulo['stock_actual'] ?? 0);
        $stockMinimo = (float) ($articulo['stock_minimo'] ?? 0);
        $faltante = max(0.0, $stockMinimo - $stockActual);
        $costoDolar = isset($articulo['costo_dolar']) && $articulo['costo_dolar'] !== null ? (float) $articulo['costo_dolar'] : null;
        $costoDolarTexto = self::formatearCostoDolar($costoDolar);
        $costoDolarHtml = self::esc($costoDolarTexto);

        if ($codigo === '' || $descripcion === '') {
            throw new RuntimeException($esGrupo ? 'Un grupo contiene datos incompletos.' : ($esPorCategoria ? 'Una categoría contiene datos incompletos.' : 'Un artículo contiene datos incompletos.'));
        }
        if ($stockActual > $stockMinimo) {
            throw new RuntimeException($esGrupo ? "El grupo {$grupoNombre} ya no está por debajo del stock." : ($esPorCategoria ? "La categoría {$codigo} ya no está por debajo del stock." : "El artículo {$codigo} ya no está por debajo del stock."));
        }

        $unidadHtml = self::esc($unidad);
        $stockFormato = number_format($stockActual, 0, '.', ',');
        $minimoFormato = number_format($stockMinimo, 0, '.', ',');
        $faltanteFormato = number_format($faltante, 0, '.', ',');

        $faltanteValorHtml = $faltante > 0
            ? "{$faltanteFormato} {$unidadHtml}"
            : "{$faltanteFormato} {$unidadHtml} <span style='font-size:12px;font-weight:normal;color:#666666;'>(En el límite)</span>";
        $faltanteValorTexto = $faltante > 0 ? "{$faltanteFormato} {$unidad}" : "{$faltanteFormato} {$unidad} (En el límite)";

        $etiquetaCodigo = $esGrupo ? 'Grupo con stock bajo' : ($esPorCategoria ? 'Código de categoría' : 'Código del artículo');
        $etiquetaStockActual = $esGrupo ? 'Stock físico consolidado del grupo' : ($esPorCategoria ? 'Stock físico consolidado actual' : 'Stock físico actual');
        $tituloPrincipalHtml = $esGrupo ? self::esc($grupoNombre) : self::esc($codigo);
        $subtituloPrincipalHtml = $esGrupo
            ? 'Agrupa ' . count($categoriasGrupo) . (count($categoriasGrupo) === 1 ? ' categoría' : ' categorías')
            : self::esc($descripcion);

        if ($esGrupo) {
            $listaCatsHtml = array_map(static fn(array $c): string => '<strong>' . self::esc(trim((string) ($c['lin_codigo'] ?? ''))) . '</strong> - ' . self::esc(trim((string) ($c['nombre'] ?? ''))), $categoriasGrupo);
            $resumenCatsHtml = !empty($listaCatsHtml) ? implode(', ', $listaCatsHtml) : '-';

            $bloqueDetalleHtml = "
    <tr><td style='padding:9px 14px;background-color:#fafafa;border-bottom:1px solid #eeeeee;'>
        <div style='font-size:12px;color:#555555;line-height:1.6;'>
            <div style='margin-bottom:3px;'><strong style='color:#333333;'>Categorías en el grupo (" . count($categoriasGrupo) . "):</strong> {$resumenCatsHtml}</div>
            <div><strong style='color:#333333;'>Total de artículos en el grupo:</strong> {$cantArticulos}</div>
        </div>
    </td></tr>";

            $subtablasHtml = '';
            foreach ($categoriasGrupo as $catG) {
                $cCodRaw = trim((string) ($catG['lin_codigo'] ?? ''));
                $cNomRaw = trim((string) ($catG['nombre'] ?? ''));
                $cUmeRaw = trim((string) ($catG['unidad_medida'] ?? '')) ?: $unidad;
                $cStockFmt = self::esc(self::formatearCantidadDesglose((float) ($catG['stock_actual'] ?? 0.0), $cUmeRaw));
                $cCostoRaw = isset($catG['costo_dolar']) && $catG['costo_dolar'] !== null ? (float) $catG['costo_dolar'] : null;
                $cCostoFmt = self::esc(self::formatearCostoDolar($cCostoRaw));
                $subtablasHtml .= "
            <div style='margin-bottom:14px;'>
                <div style='padding:6px 10px;background-color:#eef2ff;border-left:3px solid #2563eb;margin-bottom:8px;font-size:12px;color:#1e293b;'>
                    <strong>Categoría " . self::esc($cCodRaw) . ':</strong> ' . self::esc($cNomRaw) . "
                    <span style='color:#475569;margin-left:8px;'>(Stock categoría: <strong>{$cStockFmt}</strong> · Prom. Costo: <strong>{$cCostoFmt}</strong>)</span>
                </div>
                {$this->construirTablaDesgloseHtml($mapaDesgloseGlobal[$cCodRaw] ?? [], $almacenesConsulta, $almacenesNombres, $cUmeRaw)}
            </div>";
            }
            $bloqueDesgloseHtml = "<tr><td style='padding:12px 14px 4px 14px;border-top:1px solid #eeeeee;background-color:#fcfcfd;'>{$subtablasHtml}</td></tr>";
        } elseif ($esPorCategoria) {
            $bloqueDetalleHtml = "
    <tr><td style='padding:9px 14px;background-color:#fafafa;border-bottom:1px solid #eeeeee;'>
        <div style='font-size:12px;color:#555555;line-height:1.6;'>
            <div><strong style='color:#333333;display:inline-block;min-width:155px;'>Artículos en la categoría:</strong> {$cantArticulos}</div>
        </div>
    </td></tr>";
            $bloqueDesgloseHtml = "<tr><td style='padding:12px 14px 14px 14px;border-top:1px solid #eeeeee;background-color:#fcfcfd;'>{$this->construirTablaDesgloseHtml($articulosDesglose, $almacenesConsulta, $almacenesNombres, $unidad)}</td></tr>";
        } else {
            $bloqueDetalleHtml = "
    <tr><td style='padding:9px 14px;background-color:#fafafa;border-bottom:1px solid #eeeeee;'>
        <div style='font-size:12px;color:#555555;line-height:1.6;'>
            <div style='margin-bottom:3px;'><strong style='color:#333333;display:inline-block;min-width:85px;'>Categoría:</strong> " . self::esc($categoria !== '' ? $categoria : '-') . "</div>
            <div style='margin-bottom:3px;'><strong style='color:#333333;display:inline-block;min-width:85px;'>Familia:</strong> " . self::esc($famNombre !== '' ? $famNombre : '-') . "</div>
            <div><strong style='color:#333333;display:inline-block;min-width:85px;'>Tipo familia:</strong> " . self::esc($tfaNombre !== '' ? $tfaNombre : '-') . "</div>
        </div>
    </td></tr>";
            $bloqueDesgloseHtml = '';
        }

        $bloqueCostoHtml = $esPorCategoria
            ? "<tr><td style='padding:0 14px 14px 14px;'><div style='font-size:13px;color:#666666;'>Prom. Costo</div><div style='font-size:14px;font-weight:bold;color:#1e293b;margin-top:3px;'>{$costoDolarHtml}</div></td></tr>"
            : '';
        $paddingReponer = $esPorCategoria ? '0 14px 10px 14px' : '0 14px 14px 14px';

        $html = "
<table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0' style='width:100%;max-width:100%;table-layout:fixed;border:1px solid #dddddd;border-collapse:collapse;margin-bottom:15px;background-color:#ffffff;'>
    <tr><td style='padding:14px;background-color:#f3f4f6;overflow-wrap:anywhere;word-break:break-word;'>
        <div style='font-size:12px;color:#666666;'>{$etiquetaCodigo}</div>
        <div style='font-size:16px;font-weight:bold;color:#222222;margin-top:4px;overflow-wrap:anywhere;word-break:break-word;'>{$tituloPrincipalHtml}</div>
        <div style='font-size:14px;color:#333333;margin-top:5px;overflow-wrap:anywhere;word-break:break-word;'>{$subtituloPrincipalHtml}</div>
    </td></tr>
    {$bloqueDetalleHtml}
    <tr><td style='padding:12px 14px 10px 14px;'>
        <div style='font-size:13px;color:#666666;'>{$etiquetaStockActual}</div>
        <div style='font-size:16px;font-weight:bold;color:#c62828;margin-top:3px;overflow-wrap:anywhere;'>{$stockFormato} {$unidadHtml}</div>
    </td></tr>
    <tr><td style='padding:0 14px 10px 14px;'>
        <div style='font-size:13px;color:#666666;'>Stock mínimo configurado</div>
        <div style='font-size:14px;color:#222222;margin-top:3px;'>{$minimoFormato} {$unidadHtml}</div>
    </td></tr>
    <tr><td style='padding:{$paddingReponer};'>
        <div style='font-size:13px;color:#666666;'>Stock a reponer</div>
        <div style='font-size:15px;font-weight:bold;color:#b71c1c;margin-top:3px;overflow-wrap:anywhere;'>{$faltanteValorHtml}</div>
    </td></tr>
    {$bloqueCostoHtml}
    {$bloqueDesgloseHtml}
</table>";

        if ($esGrupo) {
            $bloquesCatsTexto = [];
            foreach ($categoriasGrupo as $catG) {
                $cCodRaw = trim((string) ($catG['lin_codigo'] ?? ''));
                $cNomRaw = trim((string) ($catG['nombre'] ?? ''));
                $cUmeRaw = trim((string) ($catG['unidad_medida'] ?? '')) ?: $unidad;
                $cCostoRaw = isset($catG['costo_dolar']) && $catG['costo_dolar'] !== null ? (float) $catG['costo_dolar'] : null;
                $bloquesCatsTexto[] =
                    "Categoría [{$cCodRaw}] {$cNomRaw} (Stock: " . self::formatearCantidadDesglose((float) ($catG['stock_actual'] ?? 0.0), $cUmeRaw)
                    . ' | Prom. Costo: ' . self::formatearCostoDolar($cCostoRaw) . ")\n"
                    . $this->construirDesgloseTexto($mapaDesgloseGlobal[$cCodRaw] ?? [], $almacenesConsulta, $almacenesNombres, $cUmeRaw);
            }
            $texto = "Grupo con stock bajo: {$grupoNombre}\nCategorías en el grupo: " . count($categoriasGrupo) . "\nTotal de artículos: {$cantArticulos}\nStock físico consolidado del grupo: {$stockFormato} {$unidad}\nStock mínimo: {$minimoFormato} {$unidad}\nStock a reponer: {$faltanteValorTexto}\nProm. Costo: {$costoDolarTexto}\n" . implode("\n", $bloquesCatsTexto);
        } elseif ($esPorCategoria) {
            $texto = "Código categoría: {$codigo}\nCategoría: {$descripcion}\nArtículos en la categoría: {$cantArticulos}\nStock físico consolidado: {$stockFormato} {$unidad}\nStock mínimo: {$minimoFormato} {$unidad}\nStock a reponer: {$faltanteValorTexto}\nProm. Costo: {$costoDolarTexto}\n"
                . $this->construirDesgloseTexto($articulosDesglose, $almacenesConsulta, $almacenesNombres, $unidad);
        } else {
            $texto = "Código: {$codigo}\nDescripción: {$descripcion}\nCategoría: " . ($categoria !== '' ? $categoria : '-') . "\nFamilia: " . ($famNombre !== '' ? $famNombre : '-') . "\nTipo familia: " . ($tfaNombre !== '' ? $tfaNombre : '-') . "\nStock actual: {$stockFormato} {$unidad}\nStock mínimo: {$minimoFormato} {$unidad}\nStock a reponer: {$faltanteValorTexto}\n";
        }

        return ['html' => $html, 'texto' => $texto];
    }

    private function construirTablaDesgloseHtml(
        array $articulosDesglose,
        array $almacenesConsulta,
        array $almacenesNombres,
        string $unidadCategoria
    ): string {
        $totalDesglose = count($articulosDesglose);
        $numColumnas = 4 + (count($almacenesConsulta) * 2);
        $thAlmacenesHtml = $this->construirThAlmacenesEmailHtml($almacenesConsulta, $almacenesNombres);

        if ($totalDesglose === 0) {
            $tbodyHtml = "<tr><td colspan='{$numColumnas}' style='padding:12px 10px;text-align:center;font-size:12px;color:#64748b;font-style:italic;'>No hay artículos activos incluidos en esta categoría.</td></tr>";
            $tfootHtml = '';
        } else {
            $totalesPorAlm = array_fill_keys($almacenesConsulta, 0.0);
            $costoSumaPorAlm = array_fill_keys($almacenesConsulta, 0.0);
            $costoCntPorAlm = array_fill_keys($almacenesConsulta, 0);
            $sumaTotal = 0.0;
            $sumaCosto = 0.0;
            $cntCosto = 0;
            $tbodyHtml = '';

            foreach ($articulosDesglose as $art) {
                $artCod = trim((string) ($art['art_codigo'] ?? $art['codigo'] ?? ''));
                $artNom = trim((string) ($art['art_nombre'] ?? $art['nombre'] ?? ''));
                $ume = trim((string) ($art['unidad_medida'] ?? ''));
                $stockTotalArt = (float) ($art['stock_actual'] ?? 0.0);
                $tieneStock = $stockTotalArt > 0.0;
                $sumaTotal += $stockTotalArt;
                $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null ? (float) $art['costo_dolar'] : null;
                if ($tieneStock) {
                    $sumaCosto += (float) ($art['costo_dolar_suma'] ?? 0.0);
                    $cntCosto += (int) ($art['costo_dolar_cnt'] ?? 0);
                }

                $celdasAlmHtml = '';
                foreach ($this->extraerDatosAlmacenArticulo($art, $almacenesConsulta) as $codAlm => $almData) {
                    $totalesPorAlm[$codAlm] += $almData['stock'];
                    if ($tieneStock) {
                        $costoSumaPorAlm[$codAlm] += $almData['costo_suma'];
                        $costoCntPorAlm[$codAlm] += $almData['costo_cnt'];
                    }
                    $celdasAlmHtml .= $this->renderCeldasAlmacenHtml($almData['stock'], $almData['costo'], $ume);
                }

                $colorTot = $stockTotalArt <= 0 ? '#94a3b8' : '#0f172a';
                $colorCosto = ($costoArt === null || $costoArt <= 0.0) ? '#94a3b8' : '#1e293b';
                $tbodyHtml .= '<tr>'
                    . "<td style='" . self::TD_BASE . "font-family:Consolas,monospace;font-weight:bold;color:#1e293b;white-space:nowrap;'>" . self::esc($artCod !== '' ? $artCod : '-') . '</td>'
                    . "<td style='" . self::TD_BASE . "color:#1e293b;word-break:break-word;'>" . self::esc($artNom !== '' ? $artNom : '-') . '</td>'
                    . $celdasAlmHtml
                    . "<td style='" . self::TD_NUM . "font-weight:bold;color:{$colorTot};'>" . self::esc(self::formatearCantidadDesglose($stockTotalArt, $ume)) . '</td>'
                    . "<td style='" . self::TD_NUM . "color:{$colorCosto};'>" . self::esc(self::formatearCostoDolar($costoArt)) . '</td>'
                    . '</tr>';
            }

            $unidadFooter = self::resolverUnidadFooter($articulosDesglose, $unidadCategoria);
            $tdTotalesAlmHtml = '';
            foreach ($almacenesConsulta as $codAlm) {
                $promAlm = $costoCntPorAlm[$codAlm] > 0 ? ($costoSumaPorAlm[$codAlm] / $costoCntPorAlm[$codAlm]) : null;
                $tdTotalesAlmHtml .= "<td style='" . self::TD_FOOT . "'>" . self::esc(self::formatearCantidadDesglose($totalesPorAlm[$codAlm], $unidadFooter)) . '</td>'
                    . "<td style='" . self::TD_FOOT . "'>" . self::esc(self::formatearCostoDolar($promAlm)) . '</td>';
            }

            $etiquetaTotal = $totalDesglose === 1 ? '1 artículo' : "{$totalDesglose} artículos";
            $promFooter = $cntCosto > 0 ? ($sumaCosto / $cntCosto) : null;
            $tfootHtml = "<tfoot><tr style='border-top:2px solid #cbd5e1;'>"
                . "<td colspan='2' style='padding:7px 8px;font-size:11.5px;font-weight:bold;color:#0f172a;'>TOTAL ({$etiquetaTotal})</td>"
                . $tdTotalesAlmHtml
                . "<td style='" . self::TD_FOOT . "'>" . self::esc(self::formatearCantidadDesglose($sumaTotal, $unidadFooter)) . '</td>'
                . "<td style='" . self::TD_FOOT . "'>" . self::esc(self::formatearCostoDolar($promFooter)) . '</td>'
                . '</tr></tfoot>';
        }

        return "
            <div style='font-size:12px;font-weight:bold;color:#334155;margin-bottom:8px;'>Artículos ({$totalDesglose})</div>
            <div style='width:100%;overflow-x:auto;'>
                <table role='table' width='100%' cellpadding='0' cellspacing='0' border='0' style='width:100%;table-layout:auto;border-collapse:collapse;border:1px solid #e2e8f0;font-size:11.5px;'>
                    <thead><tr style='background-color:#1f2229;'>
                        <th style='" . self::TH_LEFT . "'>Código</th>
                        <th style='" . self::TH_LEFT . "min-width:160px;white-space:normal;'>Artículo</th>
                        {$thAlmacenesHtml}
                        <th style='" . self::TH_RIGHT . "'>Stock Total</th>
                        <th style='" . self::TH_RIGHT . "'>Prom. Costo</th>
                    </tr></thead>
                    <tbody>{$tbodyHtml}</tbody>
                    {$tfootHtml}
                </table>
            </div>";
    }

    private function construirDesgloseTexto(
        array $articulosDesglose,
        array $almacenesConsulta,
        array $almacenesNombres,
        string $unidadCategoria
    ): string {
        $total = count($articulosDesglose);
        if ($total === 0) {
            return "Artículos (0): Sin artículos activos incluidos.\n";
        }

        $totalesPorAlm = array_fill_keys($almacenesConsulta, 0.0);
        $costoSumaPorAlm = array_fill_keys($almacenesConsulta, 0.0);
        $costoCntPorAlm = array_fill_keys($almacenesConsulta, 0);
        $sumaTotal = 0.0;
        $sumaCosto = 0.0;
        $cntCosto = 0;
        $lineas = ["Artículos ({$total}):"];

        foreach ($articulosDesglose as $art) {
            $artCod = trim((string) ($art['art_codigo'] ?? $art['codigo'] ?? ''));
            $artNom = trim((string) ($art['art_nombre'] ?? $art['nombre'] ?? ''));
            $ume = trim((string) ($art['unidad_medida'] ?? ''));
            $stockTotalArt = (float) ($art['stock_actual'] ?? 0.0);
            $tieneStock = $stockTotalArt > 0.0;
            $sumaTotal += $stockTotalArt;
            $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null ? (float) $art['costo_dolar'] : null;
            if ($tieneStock) {
                $sumaCosto += (float) ($art['costo_dolar_suma'] ?? 0.0);
                $cntCosto += (int) ($art['costo_dolar_cnt'] ?? 0);
            }

            $partesAlm = [];
            foreach ($this->extraerDatosAlmacenArticulo($art, $almacenesConsulta) as $codAlm => $almData) {
                $totalesPorAlm[$codAlm] += $almData['stock'];
                if ($tieneStock) {
                    $costoSumaPorAlm[$codAlm] += $almData['costo_suma'];
                    $costoCntPorAlm[$codAlm] += $almData['costo_cnt'];
                }
                $nomAlm = trim((string) ($almacenesNombres[$codAlm] ?? ''));
                $etiq = $nomAlm !== '' ? "{$nomAlm} ({$codAlm})" : $codAlm;
                $partesAlm[] = "{$etiq}: " . self::formatearCantidadDesglose($almData['stock'], $ume) . ' (Prom. Costo: ' . self::formatearCostoDolar($almData['costo']) . ')';
            }

            $partesAlm[] = 'Total: ' . self::formatearCantidadDesglose($stockTotalArt, $ume);
            $partesAlm[] = 'Prom. Costo: ' . self::formatearCostoDolar($costoArt);
            $lineas[] = "  - [{$artCod}] {$artNom} | " . implode(' | ', $partesAlm);
        }

        $unidadFooter = self::resolverUnidadFooter($articulosDesglose, $unidadCategoria);
        $partesTotal = [];
        foreach ($almacenesConsulta as $codAlm) {
            $nomAlm = trim((string) ($almacenesNombres[$codAlm] ?? ''));
            $etiq = $nomAlm !== '' ? "{$nomAlm} ({$codAlm})" : $codAlm;
            $promAlm = $costoCntPorAlm[$codAlm] > 0 ? ($costoSumaPorAlm[$codAlm] / $costoCntPorAlm[$codAlm]) : null;
            $partesTotal[] = "{$etiq}: " . self::formatearCantidadDesglose($totalesPorAlm[$codAlm], $unidadFooter) . ' (Prom. Costo: ' . self::formatearCostoDolar($promAlm) . ')';
        }
        $partesTotal[] = 'Total: ' . self::formatearCantidadDesglose($sumaTotal, $unidadFooter);
        $partesTotal[] = 'Prom. Costo: ' . self::formatearCostoDolar($cntCosto > 0 ? ($sumaCosto / $cntCosto) : null);

        $etiquetaTotal = $total === 1 ? '1 artículo' : "{$total} artículos";
        $lineas[] = "  TOTAL ({$etiquetaTotal}): " . implode(' | ', $partesTotal);
        return implode("\n", $lineas) . "\n";
    }

    /** @return array{0: string[], 1: array<string, string>} */
    private function resolverContextoAlmacenesCorreo(string $almCodigo, array $opciones): array
    {
        $almacenesConsulta = is_array($opciones['almacenes_consulta'] ?? null)
            ? array_values(array_filter(array_map('strval', $opciones['almacenes_consulta']), static fn(string $v): bool => trim($v) !== ''))
            : (function_exists('getAlmacenesConsulta') ? getAlmacenesConsulta($almCodigo) : [$almCodigo]);

        if (empty($almacenesConsulta)) {
            $almacenesConsulta = [$almCodigo];
        }

        $almacenesNombres = is_array($opciones['almacenes_nombres'] ?? null)
            ? $opciones['almacenes_nombres']
            : (function_exists('getNombresAlmacenesConsulta') ? getNombresAlmacenesConsulta($almCodigo) : []);

        return [$almacenesConsulta, $almacenesNombres];
    }

    private function construirSeccionArticulosNuevosHtml(array $articulosNuevos, array $almacenesConsulta, array $almacenesNombres): string
    {
        if (empty($articulosNuevos)) {
            return '';
        }

        $total = count($articulosNuevos);
        $subtitulo = $total === 1
            ? 'Se detectó 1 artículo nuevo en categorías monitoreadas.'
            : "Se detectaron {$total} artículos nuevos en categorías monitoreadas.";

        return "
        <div style='margin-top:22px;border:1px solid #f59e0b;border-radius:6px;overflow:hidden;background-color:#ffffff;'>
            <div style='padding:11px 14px;background-color:#fffbeb;border-bottom:1px solid #fde68a;'>
                <div style='font-size:13.5px;font-weight:bold;color:#92400e;'>NUEVOS ARTÍCULOS DETECTADOS (PENDIENTES DE REVISIÓN)</div>
                <div style='margin-top:3px;font-size:12px;color:#b45309;'>{$subtitulo} No suman al stock mínimo configurado hasta su aprobación o exclusión en el panel web.</div>
            </div>
            <div style='padding:10px 12px;'>{$this->construirTablaPendientesEmailHtml($articulosNuevos, $almacenesConsulta, $almacenesNombres)}</div>
        </div>";
    }

    private function construirTablaPendientesEmailHtml(array $articulosNuevos, array $almacenesConsulta, array $almacenesNombres): string
    {
        $thAlmacenesHtml = $this->construirThAlmacenesEmailHtml($almacenesConsulta, $almacenesNombres);
        $filasHtml = '';

        foreach ($articulosNuevos as $art) {
            $grupoNom = trim((string) ($art['grupo_nombre'] ?? ''));
            $grupoHtml = $grupoNom !== '' ? self::esc($grupoNom) : "<span style='color:#94a3b8;'>-</span>";
            $linCod = trim((string) ($art['lin_codigo'] ?? ''));
            $linNom = trim((string) ($art['lin_nombre'] ?? ''));
            $catHtml = self::esc($linNom !== '' ? "{$linNom} ({$linCod})" : $linCod);
            $ume = trim((string) ($art['unidad_medida'] ?? ''));
            $stockTotal = (float) ($art['stock_actual'] ?? 0.0);
            $costoPend = isset($art['costo_dolar']) && $art['costo_dolar'] !== null ? (float) $art['costo_dolar'] : null;

            $celdasAlmHtml = '';
            foreach ($this->extraerDatosAlmacenArticulo($art, $almacenesConsulta) as $almData) {
                $celdasAlmHtml .= $this->renderCeldasAlmacenHtml($almData['stock'], $almData['costo'], $ume, true);
            }

            $colorTot = $stockTotal <= 0 ? '#64748b' : '#0f172a';
            $colorCosto = ($costoPend === null || $costoPend <= 0.0) ? '#94a3b8' : '#1e293b';
            $filasHtml .= '<tr>'
                . "<td style='" . self::TD_BASE . "color:#334155;'>{$grupoHtml}</td>"
                . "<td style='" . self::TD_BASE . "color:#0f172a;font-weight:600;'>{$catHtml}</td>"
                . "<td style='" . self::TD_BASE . "font-family:Consolas,monospace;color:#334155;white-space:nowrap;'>" . self::esc(trim((string) ($art['art_codigo'] ?? ''))) . '</td>'
                . "<td style='" . self::TD_BASE . "color:#1e293b;'>" . self::esc(trim((string) ($art['art_nombre'] ?? ''))) . '</td>'
                . $celdasAlmHtml
                . "<td style='" . self::TD_NUM . "font-weight:bold;color:{$colorTot};'>" . self::esc(self::formatearCantidadDesglose($stockTotal, $ume, true)) . '</td>'
                . "<td style='" . self::TD_NUM . "color:{$colorCosto};'>" . self::esc(self::formatearCostoDolar($costoPend)) . '</td>'
                . "<td style='padding:6px 8px;font-size:11px;color:#64748b;white-space:nowrap;border-bottom:1px solid #e2e8f0;'>" . self::esc(trim((string) ($art['fecha_deteccion'] ?? ''))) . '</td>'
                . '</tr>';
        }

        return "
        <div style='overflow-x:auto;'>
            <table width='100%' cellpadding='0' cellspacing='0' style='border-collapse:collapse;width:100%;border:1px solid #cbd5e1;'>
                <thead><tr>
                    <th style='" . self::TH_LEFT . "'>Grupo</th>
                    <th style='" . self::TH_LEFT . "'>Categoría</th>
                    <th style='" . self::TH_LEFT . "'>Código</th>
                    <th style='" . self::TH_LEFT . "min-width:160px;white-space:normal;'>Artículo</th>
                    {$thAlmacenesHtml}
                    <th style='" . self::TH_RIGHT . "'>Stock Total</th>
                    <th style='" . self::TH_RIGHT . "'>Prom. Costo</th>
                    <th style='" . self::TH_LEFT . "'>Detectado</th>
                </tr></thead>
                <tbody>{$filasHtml}</tbody>
            </table>
        </div>";
    }

    private function construirSeccionArticulosNuevosTexto(array $articulosNuevos, array $almacenesConsulta, bool $soloContenido = false): string
    {
        if (empty($articulosNuevos)) {
            return '';
        }

        $lineas = $soloContenido ? [] : [
            '',
            '====================================',
            'NUEVOS ARTÍCULOS DETECTADOS (PENDIENTES DE REVISIÓN): ' . count($articulosNuevos),
            'Nota: No suman en el stock mínimo hasta ser aprobados o excluidos en el sistema.',
            '------------------------------------',
        ];

        foreach ($articulosNuevos as $art) {
            $grupoNom = trim((string) ($art['grupo_nombre'] ?? ''));
            $linCod = trim((string) ($art['lin_codigo'] ?? ''));
            $linNom = trim((string) ($art['lin_nombre'] ?? ''));
            $artCod = trim((string) ($art['art_codigo'] ?? ''));
            $artNom = trim((string) ($art['art_nombre'] ?? ''));
            $ume = trim((string) ($art['unidad_medida'] ?? ''));
            $fechaDet = trim((string) ($art['fecha_deteccion'] ?? ''));

            $desgloseAlms = [];
            foreach ($this->extraerDatosAlmacenArticulo($art, $almacenesConsulta) as $codAlm => $almData) {
                $desgloseAlms[] = "{$codAlm}: " . self::formatearCantidadDesglose($almData['stock'], $ume, true) . ' (Prom. Costo: ' . self::formatearCostoDolar($almData['costo']) . ')';
            }

            $costoPend = isset($art['costo_dolar']) && $art['costo_dolar'] !== null ? (float) $art['costo_dolar'] : null;
            $prefijoGrupo = $grupoNom !== '' ? "Grupo: {$grupoNom} | " : '';
            $lineas[] = "- {$prefijoGrupo}Categoría: {$linNom} ({$linCod}) | {$artCod} - {$artNom}";
            $lineas[] = '  Stock Total: ' . self::formatearCantidadDesglose((float) ($art['stock_actual'] ?? 0.0), $ume, true)
                . ' [' . implode(' | ', $desgloseAlms) . ']'
                . ' | Prom. Costo: ' . self::formatearCostoDolar($costoPend)
                . ($fechaDet !== '' ? " | Detectado: {$fechaDet}" : '');
        }

        return implode("\n", $lineas);
    }

    private function renderCeldasAlmacenHtml(float $valAlm, ?float $valCostoAlm, string $ume, bool $guionSiCero = false): string
    {
        $colorVal = $valAlm <= 0 ? '#94a3b8' : '#1e293b';
        $colorCosto = ($valCostoAlm === null || $valCostoAlm <= 0.0) ? '#94a3b8' : '#1e293b';
        return "<td style='" . self::TD_NUM . "color:{$colorVal};'>" . self::esc(self::formatearCantidadDesglose($valAlm, $ume, $guionSiCero)) . '</td>'
            . "<td style='" . self::TD_NUM . "color:{$colorCosto};'>" . self::esc(self::formatearCostoDolar($valCostoAlm)) . '</td>';
    }

    private function construirThAlmacenesEmailHtml(array $almacenesConsulta, array $almacenesNombres): string
    {
        $html = '';
        foreach ($almacenesConsulta as $codAlm) {
            $nombreAlm = trim((string) ($almacenesNombres[$codAlm] ?? ''));
            $codEsc = self::esc($codAlm);
            $etiqStock = $nombreAlm !== ''
                ? "<span style='display:block;font-weight:bold;color:#ffffff;'>" . self::esc($nombreAlm) . "</span><span style='display:block;font-weight:normal;color:#cbd5e1;font-size:10px;'>({$codEsc})</span>"
                : "Stock {$codEsc}";
            $html .= "<th style='" . self::TH_ALM . "'>{$etiqStock}</th>"
                . "<th style='" . self::TH_ALM . "'><span style='display:block;font-weight:bold;color:#ffffff;'>Prom. Costo</span><span style='display:block;font-weight:normal;color:#cbd5e1;font-size:10px;'>({$codEsc})</span></th>";
        }
        return $html;
    }

    /** @return array<string, array{stock: float, costo: ?float, costo_suma: float, costo_cnt: int}> */
    private function extraerDatosAlmacenArticulo(array $art, array $almacenesConsulta): array
    {
        $stockPorAlm = is_array($art['stock_por_almacen'] ?? null) ? $art['stock_por_almacen'] : [];
        $costoPorAlm = is_array($art['costo_dolar_por_almacen'] ?? null) ? $art['costo_dolar_por_almacen'] : [];
        $costoSumaAlm = is_array($art['costo_dolar_suma_por_almacen'] ?? null) ? $art['costo_dolar_suma_por_almacen'] : [];
        $costoCntAlm = is_array($art['costo_dolar_cnt_por_almacen'] ?? null) ? $art['costo_dolar_cnt_por_almacen'] : [];

        $out = [];
        foreach ($almacenesConsulta as $codAlm) {
            $rawAlm = $stockPorAlm[$codAlm] ?? 0.0;
            $valCosto = null;
            if (is_array($rawAlm) && isset($rawAlm['costo_dolar']) && $rawAlm['costo_dolar'] !== null) {
                $valCosto = (float) $rawAlm['costo_dolar'];
            } elseif (isset($costoPorAlm[$codAlm]) && $costoPorAlm[$codAlm] !== null) {
                $valCosto = (float) $costoPorAlm[$codAlm];
            }
            $out[$codAlm] = [
                'stock' => is_array($rawAlm) ? (float) ($rawAlm['valor'] ?? 0.0) : (float) $rawAlm,
                'costo' => $valCosto,
                'costo_suma' => (float) ($costoSumaAlm[$codAlm] ?? (is_array($rawAlm) ? ($rawAlm['costo_dolar_suma'] ?? 0.0) : 0.0)),
                'costo_cnt' => (int) ($costoCntAlm[$codAlm] ?? (is_array($rawAlm) ? ($rawAlm['costo_dolar_cnt'] ?? 0) : 0)),
            ];
        }
        return $out;
    }

    private function construirFooterHtml(): string
    {
        $logoImgHtml = '';
        if (is_file($this->rutaLogoFooter)) {
            $logoImgHtml = "<img src='cid:tecnofilm' alt='Tecnofilm' width='260' style='display:inline-block;max-width:260px;width:100%;height:auto;border:0;'>";
        } else {
            error_log('Logo del footer no encontrado: ' . $this->rutaLogoFooter);
        }
        $marginTop = $logoImgHtml !== '' ? '12px' : '0';
        return "
    <div style='border-top:1px solid #e2e8f0;padding:18px 12px;text-align:center;background-color:#ffffff;'>
        {$logoImgHtml}
        <p style='margin:{$marginTop} 0 0 0;font-size:11.5px;color:#888888;line-height:1.4;'>Este es un correo automático, no mande una respuesta por aquí.</p>
    </div>";
    }

    private function construirPlantillaCorreoHtml(
        string $anchoMaximo,
        string $colorHeader,
        string $tituloHeader,
        string $prefijoAlmacen,
        string $etiquetaAlmacenes,
        string $nombreAlmacen,
        string $textoCantidad,
        string $contenidoHtml,
        string $fecha
    ): string {
        $nombreEsc = self::esc($nombreAlmacen);
        $almEsc = self::esc($etiquetaAlmacenes);
        $footerHtml = $this->construirFooterHtml();

        return "
<div style='width:100%;max-width:{$anchoMaximo};margin:0 auto;font-family:Arial,Helvetica,sans-serif;box-sizing:border-box;color:#333333;'>
    <div style='background-color:{$colorHeader};color:#ffffff;padding:22px 14px;text-align:center;box-sizing:border-box;'>
        <h2 style='margin:0;font-size:20px;'>{$tituloHeader}</h2>
        <div style='margin-top:8px;font-size:15px;font-weight:bold;letter-spacing:0.02em;text-transform:uppercase;'>{$prefijoAlmacen}: {$almEsc} - {$nombreEsc}</div>
        <p style='margin:8px 0 0 0;font-size:13.5px;opacity:0.95;'>{$textoCantidad}.</p>
    </div>
    <div style='padding:18px 12px;background-color:#ffffff;box-sizing:border-box;'>
        {$contenidoHtml}
        <p style='margin-top:20px;font-size:12px;color:#777777;'>Fecha de generación: {$fecha}</p>
    </div>
{$footerHtml}
</div>";
    }

    private function construirCuerpoHtml(
        string $almCodigo,
        string $nombreAlmacen,
        int $cantidad,
        string $tarjetasHtml,
        string $fecha,
        bool $esPorCategoria = false,
        int $cantGrupos = 0,
        int $cantCategoriasSueltas = 0,
        string $seccionExtraHtml = ''
    ): string {
        if ($esPorCategoria) {
            if ($cantGrupos > 0 && $cantCategoriasSueltas === 0) {
                $textoCantidad = $cantGrupos === 1 ? '1 grupo requiere atención' : "{$cantGrupos} grupos requieren atención";
                $textoIntro = 'Se detectaron los siguientes grupos con un stock físico consolidado igual o inferior al mínimo.';
            } elseif ($cantGrupos > 0 && $cantCategoriasSueltas > 0) {
                $textoCantidad = "{$cantGrupos} " . ($cantGrupos === 1 ? 'grupo' : 'grupos') . " y {$cantCategoriasSueltas} " . ($cantCategoriasSueltas === 1 ? 'categoría' : 'categorías') . ' requieren atención';
                $textoIntro = 'Se detectaron los siguientes grupos y categorías con un stock físico consolidado igual o inferior al mínimo.';
            } else {
                $textoCantidad = $cantidad === 1 ? '1 categoría requiere atención' : "{$cantidad} categorías requieren atención";
                $textoIntro = 'Se detectaron las siguientes categorías con un stock físico consolidado igual o inferior al mínimo.';
            }
            $anchoMaximo = '980px';
        } else {
            $textoCantidad = $cantidad === 1 ? '1 artículo requiere atención' : "{$cantidad} artículos requieren atención";
            $textoIntro = 'Se detectaron los siguientes artículos con un stock físico igual o inferior al mínimo.';
            $anchoMaximo = '640px';
        }

        $etiquetaAlmacenes = function_exists('getEtiquetaAlmacenes') ? getEtiquetaAlmacenes($almCodigo) : $almCodigo;
        $prefijoAlmacen = (function_exists('esAlmacenCompuesto') && esAlmacenCompuesto($almCodigo)) ? 'Almacenes' : 'Almacén';
        $contenidoHtml = "<p style='font-size:14px;line-height:1.5;margin:0 0 18px 0;'>{$textoIntro}</p>{$tarjetasHtml}{$seccionExtraHtml}";

        return $this->construirPlantillaCorreoHtml($anchoMaximo, '#c62828', 'ALERTA DE STOCK MÍNIMO', $prefijoAlmacen, $etiquetaAlmacenes, $nombreAlmacen, $textoCantidad, $contenidoHtml, $fecha);
    }

    private function construirCuerpoTexto(
        string $almCodigo,
        string $nombreAlmacen,
        int $cantidad,
        array $lineasTexto,
        string $fecha,
        bool $esPorCategoria = false,
        int $cantGrupos = 0,
        int $cantCategoriasSueltas = 0,
        string $seccionExtraTexto = ''
    ): string {
        $etiquetaAlmacenes = function_exists('getEtiquetaAlmacenes') ? getEtiquetaAlmacenes($almCodigo) : $almCodigo;
        $prefijoAlmacen = (function_exists('esAlmacenCompuesto') && esAlmacenCompuesto($almCodigo)) ? 'Almacenes' : 'Almacén';

        if ($esPorCategoria && $cantGrupos > 0 && $cantCategoriasSueltas === 0) {
            $etiquetaCant = 'Grupos que requieren atención';
            $pieAccion = 'Se requiere gestionar la reposición de estos grupos.';
        } elseif ($esPorCategoria && $cantGrupos > 0) {
            $etiquetaCant = 'Grupos y categorías que requieren atención';
            $pieAccion = 'Se requiere gestionar la reposición de estos grupos y categorías.';
        } else {
            $etiquetaCant = $esPorCategoria ? 'Categorías que requieren atención' : 'Artículos que requieren atención';
            $pieAccion = $esPorCategoria ? 'Se requiere gestionar la reposición de estas categorías.' : 'Se requiere gestionar la reposición de estos artículos.';
        }

        return "ALERTA DE STOCK MÍNIMO - {$nombreAlmacen} ({$prefijoAlmacen} {$etiquetaAlmacenes})\n"
            . "====================================\n"
            . "{$etiquetaCant}: {$cantidad}\n"
            . "Fecha: {$fecha}\n"
            . "====================================\n\n"
            . implode("\n------------------------------------\n", $lineasTexto)
            . ($seccionExtraTexto !== '' ? "\n{$seccionExtraTexto}" : '')
            . "\n{$pieAccion}\n\n"
            . 'Este es un correo automático, no mande una respuesta por aquí.';
    }
}
