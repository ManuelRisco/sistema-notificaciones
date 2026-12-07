<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones;

use DateTimeImmutable;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use RuntimeException;

class EmailService
{
    private string $host;
    private int $port;

    private string $username;
    private string $password;
    private string $fromEmail;
    private string $fromName;
    private string $rutaLogoFooter;

    public function __construct()
    {
        $raizProyecto = dirname(__DIR__);
        $archivoBootstrap = $raizProyecto . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

        if (!is_file($archivoBootstrap)) {
            throw new RuntimeException(
                'No se encontró el archivo config/bootstrap.php para cargar el archivo .env.'
            );
        }

        if (!defined('APP_BOOTSTRAP_CARGADO') || !function_exists('obtenerVariableEntorno')) {
            require_once $archivoBootstrap;
        }

        $timezone = $this->obtenerVariable('APP_TIMEZONE');
        if (date_default_timezone_get() !== $timezone) {
            date_default_timezone_set($timezone);
        }

        $this->host = $this->obtenerVariable('SISTEMAS_MAIL_HOST');
        $this->port = (int) $this->obtenerVariable('SISTEMAS_MAIL_PORT');
        $this->username = $this->obtenerVariable('SISTEMAS_MAIL_USERNAME');
        // No aplicar trim a la contraseña: debe conservarse exactamente.
        $this->password = $this->obtenerVariable('SISTEMAS_MAIL_PASSWORD', false);
        $this->fromEmail = $this->obtenerVariable('SISTEMAS_MAIL_FROM');
        $this->fromName = $this->obtenerVariable('SISTEMAS_MAIL_FROM_NAME');

        if (function_exists('getAlmacenesSoportados')) {
            foreach (array_keys(getAlmacenesSoportados()) as $codAlm) {
                $this->obtenerVariable('SISTEMAS_MAIL_DESTINO_' . $codAlm);
            }
        }

        // Ruta del logo del footer (relativa a la raíz del proyecto).
        $this->rutaLogoFooter = $raizProyecto
            . DIRECTORY_SEPARATOR . 'public'
            . DIRECTORY_SEPARATOR . 'img'
            . DIRECTORY_SEPARATOR . 'tecnofilm.png';
    }

    private function obtenerVariable(string $nombre, bool $recortar = true): string
    {
        return obtenerVariableEntorno($nombre, $recortar);
    }

    /**
     * Normaliza los destinatarios.
     * Acepta un correo, varios separados por coma o punto y coma,
     * o un arreglo de correos.
     */
    public function normalizarDestinatarios(
        string|array|null $destinatarios
    ): array {
        if ($destinatarios === null || $destinatarios === '') {
            return [];
        }

        if (is_string($destinatarios)) {
            $destinatarios = preg_split('/[,;]+/', $destinatarios) ?: [];
        }

        return $this->normalizarLista($destinatarios);
    }

    /**
     * Lee los destinatarios configurados para un almacén específico desde .env.
     * Consulta dinámicamente SISTEMAS_MAIL_DESTINO_{CODIGO}.
     *
     * @throws RuntimeException Si falta configurar la variable específica del almacén o está vacía.
     */
    public function obtenerDestinatariosPorAlmacen(string $almCodigo): array
    {
        $almCodigo = trim($almCodigo);
        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó un código de almacén para obtener los destinatarios.');
        }

        $variableAlmacen = 'SISTEMAS_MAIL_DESTINO_' . $almCodigo;
        $cadena = $this->obtenerVariable($variableAlmacen);

        $correos = preg_split('/[,;]+/', $cadena) ?: [];
        $limpios = $this->normalizarLista($correos);

        if (empty($limpios)) {
            throw new RuntimeException(
                "La lista de destinatarios para el almacén {$almCodigo} ({$variableAlmacen}) en el archivo .env está vacía."
            );
        }

        return $limpios;
    }

    /**
     * Escapa texto para incrustarlo en el HTML del correo.
     */
    private static function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function normalizarLista(array $correos): array
    {
        $limpios = [];

        foreach ($correos as $correo) {
            $correo = trim((string) $correo);

            if ($correo !== '') {
                $limpios[] = $correo;
            }
        }
        
        return array_values(array_unique($limpios));
    }

    /**
     * Envía un correo con los artículos en alerta correspondientes a un almacén específico.
     */
    public function enviarAlertasPorAlmacen(
        string $almCodigo,
        array $articulos,
        string|array|null $destinatarios = null,
        array $opciones = []
    ): bool {
        return $this->enviarAlertas($articulos, $destinatarios, $almCodigo, $opciones);
    }

    /**
     * Envía UN SOLO correo con todos los artículos en alerta.
     */
    public function enviarAlertas(
        array $articulos,
        string|array|null $destinatarios = null,
        ?string $almCodigo = null,
        array $opciones = []
    ): bool {
        if (empty($articulos)) {
            throw new RuntimeException(
                'No existen artículos para generar la alerta.'
            );
        }

        // Determinar el almacén si no fue provisto
        if ($almCodigo === null || trim($almCodigo) === '') {
            $almCodigo = trim((string) ($articulos[0]['alm_codigo'] ?? ''));
        }

        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó el almacén para el envío de alertas.');
        }

        $listaDestinatarios = ($destinatarios === null || $destinatarios === '')
            ? $this->obtenerDestinatariosPorAlmacen($almCodigo)
            : $this->normalizarDestinatarios($destinatarios);

        if (empty($listaDestinatarios)) {
            throw new RuntimeException(
                "No hay destinatarios configurados para el almacén {$almCodigo}."
            );
        }

        $mensaje = $this->construirMensajeAlertas($almCodigo, $articulos, $opciones);

        return $this->enviarCorreo(
            $listaDestinatarios,
            $mensaje['asunto'],
            $mensaje['cuerpo_html'],
            $mensaje['cuerpo_texto']
        );
    }

    /**
     * Envía un correo independiente notificando artículos nuevos detectados en categorías configuradas.
     *
     * @param array<int, array<string, mixed>> $articulosNuevos
     */
    public function enviarAlertaArticulosNuevos(
        string $almCodigo,
        array $articulosNuevos,
        string|array|null $destinatarios = null,
        array $opciones = []
    ): bool {
        if (empty($articulosNuevos)) {
            throw new RuntimeException(
                'No existen artículos nuevos pendientes para generar la notificación.'
            );
        }

        $almCodigo = trim($almCodigo);
        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó el almacén para notificar artículos nuevos.');
        }

        $listaDestinatarios = ($destinatarios === null || $destinatarios === '')
            ? $this->obtenerDestinatariosPorAlmacen($almCodigo)
            : $this->normalizarDestinatarios($destinatarios);

        if (empty($listaDestinatarios)) {
            throw new RuntimeException(
                "No hay destinatarios configurados para el almacén {$almCodigo}."
            );
        }

        $mensaje = $this->construirMensajeArticulosNuevos($almCodigo, $articulosNuevos, $opciones);

        return $this->enviarCorreo(
            $listaDestinatarios,
            $mensaje['asunto'],
            $mensaje['cuerpo_html'],
            $mensaje['cuerpo_texto']
        );
    }

    /**
     * Construye el asunto y cuerpos HTML/texto para un correo exclusivo de artículos nuevos pendientes.
     *
     * @param array<int, array<string, mixed>> $articulosNuevos
     * @return array{
     *     asunto: string,
     *     cuerpo_html: string,
     *     cuerpo_texto: string
     * }
     */
    public function construirMensajeArticulosNuevos(
        string $almCodigo,
        array $articulosNuevos,
        array $opciones = []
    ): array {
        if (empty($articulosNuevos)) {
            throw new RuntimeException(
                'No existen artículos nuevos pendientes para generar el mensaje.'
            );
        }

        $almCodigo = trim($almCodigo);
        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó el almacén para generar el mensaje de artículos nuevos.');
        }

        $nombreAlmacen = function_exists('getNombreAlmacen')
            ? getNombreAlmacen($almCodigo)
            : "Almacén {$almCodigo}";

        [$almacenesConsulta, $almacenesNombres] = $this->resolverContextoAlmacenesCorreo($almCodigo, $opciones);

        $momento = new DateTimeImmutable();
        $fecha = $momento->format('d/m/Y H:i:s');
        $cantidad = count($articulosNuevos);

        $etiquetaAlmacenes = function_exists('getEtiquetaAlmacenes') ? getEtiquetaAlmacenes($almCodigo) : $almCodigo;
        $prefijoAlmacen = (function_exists('esAlmacenCompuesto') && esAlmacenCompuesto($almCodigo)) ? 'Almacenes' : 'Almacén';
        $nombreAlmacenHtml = self::esc($nombreAlmacen);
        $almCodigoHtml = self::esc($etiquetaAlmacenes);

        $textoCantidad = $cantidad === 1
            ? '1 artículo nuevo pendiente de revisión'
            : "{$cantidad} artículos nuevos pendientes de revisión";

        $tablaHtml = $this->construirTablaPendientesEmailHtml(
            $articulosNuevos,
            $almacenesConsulta,
            $almacenesNombres
        );
        $footerHtml = $this->construirFooterHtml();

        $cuerpoHtml = "
<div style='
    width:100%;
    max-width:980px;
    margin:0 auto;
    font-family:Arial,Helvetica,sans-serif;
    box-sizing:border-box;
    color:#333333;
'>
    <div style='
        background-color:#b45309;
        color:#ffffff;
        padding:22px 14px;
        text-align:center;
        box-sizing:border-box;
    '>
        <h2 style='margin:0;font-size:20px;'>
            NUEVOS ARTÍCULOS DETECTADOS EN CATEGORÍAS
        </h2>
        <div style='
            margin-top:8px;
            font-size:15px;
            font-weight:bold;
            letter-spacing:0.02em;
            text-transform:uppercase;
        '>
            {$prefijoAlmacen}: {$almCodigoHtml} - {$nombreAlmacenHtml}
        </div>
        <p style='margin:8px 0 0 0;font-size:13.5px;opacity:0.95;'>
            {$textoCantidad}.
        </p>
    </div>

    <div style='
        padding:18px 12px;
        background-color:#ffffff;
        box-sizing:border-box;
    '>
        <div style='padding:10px 14px;background-color:#fffbeb;border:1px solid #fde68a;border-radius:6px;margin-bottom:14px;font-size:12.5px;color:#92400e;'>
            <strong>Importante:</strong> Estos artículos quedaron en estado <strong>PENDIENTE</strong> y <strong>no suman</strong> en el cálculo de stock de la categoría hasta que se revise el stock mínimo y se apruebe o excluya en el panel web.
        </div>

        {$tablaHtml}

        <p style='margin-top:20px;font-size:12px;color:#777777;'>
            Fecha de generación: {$fecha}
        </p>
    </div>
{$footerHtml}
</div>";

        $seccionTexto = $this->construirSeccionArticulosNuevosTexto($articulosNuevos, $almacenesConsulta, true);
        $cuerpoTexto =
            "NUEVOS ARTÍCULOS DETECTADOS (PENDIENTES DE REVISIÓN) - {$nombreAlmacen} ({$prefijoAlmacen} {$etiquetaAlmacenes})\n"
            . "====================================\n"
            . "Artículos nuevos pendientes: {$cantidad}\n"
            . "Fecha: {$fecha}\n"
            . "====================================\n\n"
            . $seccionTexto
            . "\n\nAcción requerida: Ingrese al sistema de alertas para revisar el stock mínimo de las categorías/grupos afectados y aprobar o excluir cada artículo.\n\n"
            . "Este es un correo automático, no mande una respuesta por aquí.";

        return [
            'asunto' => "[ARTÍCULOS NUEVOS PENDIENTES] {$nombreAlmacen} - TECNOFILM",
            'cuerpo_html' => $cuerpoHtml,
            'cuerpo_texto' => $cuerpoTexto,
        ];
    }

    /**
     * Construye el asunto, los cuerpos HTML/texto para un correo de alerta.
     *
     * @return array{
     *     asunto: string,
     *     cuerpo_html: string,
     *     cuerpo_texto: string
     * }
     */
    public function construirMensajeAlertas(
        string $almCodigo,
        array $articulos,
        array $opciones = []
    ): array {
        if (empty($articulos)) {
            throw new RuntimeException(
                'No existen artículos para generar la alerta.'
            );
        }

        $almCodigo = trim($almCodigo);
        if ($almCodigo === '') {
            throw new RuntimeException('No se especificó el almacén para generar el mensaje de alerta.');
        }

        $esPorCategoria = function_exists('esMonitoreoPorCategoria') && esMonitoreoPorCategoria($almCodigo);
        $nombreAlmacen = function_exists('getNombreAlmacen')
            ? getNombreAlmacen($almCodigo)
            : "Almacén {$almCodigo}";

        [$almacenesConsulta, $almacenesNombres] = $this->resolverContextoAlmacenesCorreo($almCodigo, $opciones);

        $articulosNuevosPendientes = is_array($opciones['articulos_nuevos_pendientes'] ?? null)
            ? array_values($opciones['articulos_nuevos_pendientes'])
            : [];

        $desglosePorCategoria = is_array($opciones['desglose_por_categoria'] ?? null)
            ? $opciones['desglose_por_categoria']
            : [];
        foreach ($articulos as $item) {
            $codItem = trim((string) ($item['art_codigo'] ?? $item['lin_codigo'] ?? ''));
            if ($codItem !== '' && !isset($desglosePorCategoria[$codItem]) && is_array($item['articulos_desglose'] ?? null)) {
                $desglosePorCategoria[$codItem] = $item['articulos_desglose'];
            }
        }

        $momento = new DateTimeImmutable();
        $fecha = $momento->format('d/m/Y H:i:s');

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

        $seccionNuevosHtml = $this->construirSeccionArticulosNuevosHtml(
            $articulosNuevosPendientes,
            $almacenesConsulta,
            $almacenesNombres
        );
        $seccionNuevosTexto = $this->construirSeccionArticulosNuevosTexto(
            $articulosNuevosPendientes,
            $almacenesConsulta
        );

        $cantidad = count($articulos);
        $asunto = "[ALERTA DE STOCK] {$nombreAlmacen} - TECNOFILM";
        $cuerpoHtml = $this->construirCuerpoHtml(
            $almCodigo,
            $nombreAlmacen,
            $cantidad,
            $tarjetasHtml,
            $fecha,
            $esPorCategoria,
            $cantGrupos,
            $cantCategoriasSueltas,
            $seccionNuevosHtml
        );
        $cuerpoTexto = $this->construirCuerpoTexto(
            $almCodigo,
            $nombreAlmacen,
            $cantidad,
            $lineasTexto,
            $fecha,
            $esPorCategoria,
            $cantGrupos,
            $cantCategoriasSueltas,
            $seccionNuevosTexto
        );

        return [
            'asunto' => $asunto,
            'cuerpo_html' => $cuerpoHtml,
            'cuerpo_texto' => $cuerpoTexto,
        ];
    }

    /**
     * Construye el bloque HTML y la línea de texto plano para un artículo o categoría en alerta.
     *
     * @param array<int, array<string, mixed>> $articulosDesglose
     * @param string[]                         $almacenesConsulta
     * @param array<string, string>            $almacenesNombres
     * @return array{html: string, texto: string}
     */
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

        $unidad = trim((string) ($articulo['unidad_medida'] ?? ''));
        if ($unidad === '') {
            $unidad = 'UND';
        }
        $categoria = trim((string) ($articulo['categoria'] ?? ''));
        $famNombre = trim((string) ($articulo['fam_nombre'] ?? ''));
        $tfaNombre = trim((string) ($articulo['tfa_nombre'] ?? ''));
        $cantArticulos = (int) ($articulo['cant_articulos'] ?? 0);
        if ($cantArticulos === 0 && !empty($articulosDesglose)) {
            $cantArticulos = count($articulosDesglose);
        }

        $stockActual = (float) ($articulo['stock_actual'] ?? 0);
        $stockMinimo = (float) ($articulo['stock_minimo'] ?? 0);
        $faltante = max(0.0, $stockMinimo - $stockActual);
        $costoDolar = isset($articulo['costo_dolar']) && $articulo['costo_dolar'] !== null
            ? (float) $articulo['costo_dolar']
            : null;
        $costoDolarTexto = self::formatearCostoDolar($costoDolar);
        $costoDolarHtml = self::esc($costoDolarTexto);

        if ($codigo === '' || $descripcion === '') {
            throw new RuntimeException(
                $esGrupo
                    ? 'Un grupo contiene datos incompletos.'
                    : ($esPorCategoria
                        ? 'Una categoría contiene datos incompletos.'
                        : 'Un artículo contiene datos incompletos.')
            );
        }

        if ($stockActual > $stockMinimo) {
            throw new RuntimeException(
                $esGrupo
                    ? "El grupo {$grupoNombre} ya no está por debajo del stock."
                    : ($esPorCategoria
                        ? "La categoría {$codigo} ya no está por debajo del stock."
                        : "El artículo {$codigo} ya no está por debajo del stock.")
            );
        }

        // Escapar los datos provenientes de SQL Server.
        $codigoHtml = self::esc($codigo);
        $descripcionHtml = self::esc($descripcion);
        $unidadHtml = self::esc($unidad);
        $categoriaHtml = self::esc($categoria !== '' ? $categoria : '-');
        $famNombreHtml = self::esc($famNombre !== '' ? $famNombre : '-');
        $tfaNombreHtml = self::esc($tfaNombre !== '' ? $tfaNombre : '-');

        $stockFormato = number_format($stockActual, 0, '.', ',');
        $minimoFormato = number_format($stockMinimo, 0, '.', ',');
        $faltanteFormato = number_format($faltante, 0, '.', ',');

        if ($faltante > 0) {
            $faltanteValorHtml = "{$faltanteFormato} {$unidadHtml}";
            $faltanteValorTexto = "{$faltanteFormato} {$unidad}";
        } else {
            $faltanteValorHtml = "{$faltanteFormato} {$unidadHtml} <span style='font-size:12px;font-weight:normal;color:#666666;'>(En el límite)</span>";
            $faltanteValorTexto = "{$faltanteFormato} {$unidad} (En el límite)";
        }

        $etiquetaCodigo = $esGrupo
            ? 'Grupo con stock bajo'
            : ($esPorCategoria ? 'Código de categoría' : 'Código del artículo');
        $etiquetaStockActual = $esGrupo
            ? 'Stock físico consolidado del grupo'
            : ($esPorCategoria ? 'Stock físico consolidado actual' : 'Stock físico actual');

        $tituloPrincipalHtml = $esGrupo ? self::esc($grupoNombre) : $codigoHtml;
        $subtituloPrincipalHtml = $esGrupo
            ? 'Agrupa ' . count($categoriasGrupo) . (count($categoriasGrupo) === 1 ? ' categoría' : ' categorías')
            : $descripcionHtml;

        if ($esGrupo) {
            $listaCatsHtml = [];
            foreach ($categoriasGrupo as $catG) {
                $cCod = self::esc(trim((string) ($catG['lin_codigo'] ?? '')));
                $cNom = self::esc(trim((string) ($catG['nombre'] ?? '')));
                $listaCatsHtml[] = "<strong>{$cCod}</strong> - {$cNom}";
            }
            $resumenCatsHtml = !empty($listaCatsHtml) ? implode(', ', $listaCatsHtml) : '-';

            $bloqueDetalleHtml = "
    <tr>
        <td style='padding:9px 14px;background-color:#fafafa;border-bottom:1px solid #eeeeee;'>
            <div style='font-size:12px;color:#555555;line-height:1.6;'>
                <div style='margin-bottom:3px;'>
                    <strong style='color:#333333;'>Categorías en el grupo (" . count($categoriasGrupo) . "):</strong> {$resumenCatsHtml}
                </div>
                <div>
                    <strong style='color:#333333;'>Total de artículos en el grupo:</strong> {$cantArticulos}
                </div>
            </div>
        </td>
    </tr>";

            $subtablasHtml = '';
            foreach ($categoriasGrupo as $catG) {
                $cCodRaw = trim((string) ($catG['lin_codigo'] ?? ''));
                $cNomRaw = trim((string) ($catG['nombre'] ?? ''));
                $cUmeRaw = trim((string) ($catG['unidad_medida'] ?? '')) ?: $unidad;
                $cStockRaw = (float) ($catG['stock_actual'] ?? 0.0);
                $cStockFmt = self::esc(self::formatearCantidadDesglose($cStockRaw, $cUmeRaw));
                $cCostoRaw = isset($catG['costo_dolar']) && $catG['costo_dolar'] !== null
                    ? (float) $catG['costo_dolar']
                    : null;
                $cCostoFmt = self::esc(self::formatearCostoDolar($cCostoRaw));
                $artsCat = $mapaDesgloseGlobal[$cCodRaw] ?? [];
                $cCodEsc = self::esc($cCodRaw);
                $cNomEsc = self::esc($cNomRaw);

                $subtablasHtml .= "
            <div style='margin-bottom:14px;'>
                <div style='padding:6px 10px;background-color:#eef2ff;border-left:3px solid #2563eb;margin-bottom:8px;font-size:12px;color:#1e293b;'>
                    <strong>Categoría {$cCodEsc}:</strong> {$cNomEsc}
                    <span style='color:#475569;margin-left:8px;'>(Stock categoría: <strong>{$cStockFmt}</strong> · Prom. Costo: <strong>{$cCostoFmt}</strong>)</span>
                </div>
                {$this->construirTablaDesgloseHtml($artsCat, $almacenesConsulta, $almacenesNombres, $cUmeRaw)}
            </div>";
            }

            $bloqueDesgloseHtml = "
    <tr>
        <td style='padding:12px 14px 4px 14px;border-top:1px solid #eeeeee;background-color:#fcfcfd;'>
            {$subtablasHtml}
        </td>
    </tr>";
        } elseif ($esPorCategoria) {
            $bloqueDetalleHtml = "
    <tr>
        <td style='padding:9px 14px;background-color:#fafafa;border-bottom:1px solid #eeeeee;'>
            <div style='font-size:12px;color:#555555;line-height:1.6;'>
                <div>
                    <strong style='color:#333333;display:inline-block;min-width:155px;'>Artículos en la categoría:</strong> {$cantArticulos}
                </div>
            </div>
        </td>
    </tr>";
            $bloqueDesgloseHtml = "
    <tr>
        <td style='padding:12px 14px 14px 14px;border-top:1px solid #eeeeee;background-color:#fcfcfd;'>
            {$this->construirTablaDesgloseHtml($articulosDesglose, $almacenesConsulta, $almacenesNombres, $unidad)}
        </td>
    </tr>";
        } else {
            $bloqueDetalleHtml = "
    <tr>
        <td style='padding:9px 14px;background-color:#fafafa;border-bottom:1px solid #eeeeee;'>
            <div style='font-size:12px;color:#555555;line-height:1.6;'>
                <div style='margin-bottom:3px;'>
                    <strong style='color:#333333;display:inline-block;min-width:85px;'>Categoría:</strong> {$categoriaHtml}
                </div>
                <div style='margin-bottom:3px;'>
                    <strong style='color:#333333;display:inline-block;min-width:85px;'>Familia:</strong> {$famNombreHtml}
                </div>
                <div>
                    <strong style='color:#333333;display:inline-block;min-width:85px;'>Tipo familia:</strong> {$tfaNombreHtml}
                </div>
            </div>
        </td>
    </tr>";
            $bloqueDesgloseHtml = '';
        }

        $html = "
<table
    role='presentation'
    width='100%'
    cellpadding='0'
    cellspacing='0'
    border='0'
    style='
        width:100%;
        max-width:100%;
        table-layout:fixed;
        border:1px solid #dddddd;
        border-collapse:collapse;
        margin-bottom:15px;
        background-color:#ffffff;
    '
>
    <tr>
        <td style='
            padding:14px;
            background-color:#f3f4f6;
            overflow-wrap:anywhere;
            word-break:break-word;
        '>
            <div style='font-size:12px;color:#666666;'>
                {$etiquetaCodigo}
            </div>

            <div style='
                font-size:16px;
                font-weight:bold;
                color:#222222;
                margin-top:4px;
                overflow-wrap:anywhere;
                word-break:break-word;
            '>
                {$tituloPrincipalHtml}
            </div>

            <div style='
                font-size:14px;
                color:#333333;
                margin-top:5px;
                overflow-wrap:anywhere;
                word-break:break-word;
            '>
                {$subtituloPrincipalHtml}
            </div>
        </td>
    </tr>
{$bloqueDetalleHtml}

    <tr>
        <td style='padding:12px 14px 10px 14px;'>
            <div style='font-size:13px;color:#666666;'>
                {$etiquetaStockActual}
            </div>
            <div style='
                font-size:16px;
                font-weight:bold;
                color:#c62828;
                margin-top:3px;
                overflow-wrap:anywhere;
            '>
                {$stockFormato} {$unidadHtml}
            </div>
        </td>
    </tr>

    <tr>
        <td style='padding:0 14px 10px 14px;'>
            <div style='font-size:13px;color:#666666;'>
                Stock mínimo configurado
            </div>
            <div style='font-size:14px;color:#222222;margin-top:3px;'>
                {$minimoFormato} {$unidadHtml}
            </div>
        </td>
    </tr>

    <tr>
        <td style='padding:0 14px 10px 14px;'>
            <div style='font-size:13px;color:#666666;'>
                Stock a reponer
            </div>
            <div style='
                font-size:15px;
                font-weight:bold;
                color:#b71c1c;
                margin-top:3px;
                overflow-wrap:anywhere;
            '>
                {$faltanteValorHtml}
            </div>
        </td>
    </tr>

    <tr>
        <td style='padding:0 14px 14px 14px;'>
            <div style='font-size:13px;color:#666666;'>
                Prom. Costo
            </div>
            <div style='font-size:14px;font-weight:bold;color:#1e293b;margin-top:3px;'>
                {$costoDolarHtml}
            </div>
        </td>
    </tr>
{$bloqueDesgloseHtml}
</table>
";

        if ($esGrupo) {
            $bloquesCatsTexto = [];
            foreach ($categoriasGrupo as $catG) {
                $cCodRaw = trim((string) ($catG['lin_codigo'] ?? ''));
                $cNomRaw = trim((string) ($catG['nombre'] ?? ''));
                $cUmeRaw = trim((string) ($catG['unidad_medida'] ?? '')) ?: $unidad;
                $cStockRaw = (float) ($catG['stock_actual'] ?? 0.0);
                $cCostoRaw = isset($catG['costo_dolar']) && $catG['costo_dolar'] !== null
                    ? (float) $catG['costo_dolar']
                    : null;
                $artsCat = $mapaDesgloseGlobal[$cCodRaw] ?? [];
                $desgloseCatTxt = $this->construirDesgloseTexto(
                    $artsCat,
                    $almacenesConsulta,
                    $almacenesNombres,
                    $cUmeRaw
                );
                $bloquesCatsTexto[] =
                    "Categoría [{$cCodRaw}] {$cNomRaw} (Stock: "
                    . self::formatearCantidadDesglose($cStockRaw, $cUmeRaw)
                    . " | Prom. Costo: " . self::formatearCostoDolar($cCostoRaw) . ")\n"
                    . $desgloseCatTxt;
            }
            $texto =
                "Grupo con stock bajo: {$grupoNombre}\n"
                . "Categorías en el grupo: " . count($categoriasGrupo) . "\n"
                . "Total de artículos: {$cantArticulos}\n"
                . "Stock físico consolidado del grupo: {$stockFormato} {$unidad}\n"
                . "Stock mínimo: {$minimoFormato} {$unidad}\n"
                . "Stock a reponer: {$faltanteValorTexto}\n"
                . "Prom. Costo: {$costoDolarTexto}\n"
                . implode("\n", $bloquesCatsTexto);
        } elseif ($esPorCategoria) {
            $desgloseTexto = $this->construirDesgloseTexto(
                $articulosDesglose,
                $almacenesConsulta,
                $almacenesNombres,
                $unidad
            );
            $texto =
                "Código categoría: {$codigo}\n"
                . "Categoría: {$descripcion}\n"
                . "Artículos en la categoría: {$cantArticulos}\n"
                . "Stock físico consolidado: {$stockFormato} {$unidad}\n"
                . "Stock mínimo: {$minimoFormato} {$unidad}\n"
                . "Stock a reponer: {$faltanteValorTexto}\n"
                . "Prom. Costo: {$costoDolarTexto}\n"
                . $desgloseTexto;
        } else {
            $texto =
                "Código: {$codigo}\n"
                . "Descripción: {$descripcion}\n"
                . "Categoría: " . ($categoria !== '' ? $categoria : '-') . "\n"
                . "Familia: " . ($famNombre !== '' ? $famNombre : '-') . "\n"
                . "Tipo familia: " . ($tfaNombre !== '' ? $tfaNombre : '-') . "\n"
                . "Stock actual: {$stockFormato} {$unidad}\n"
                . "Stock mínimo: {$minimoFormato} {$unidad}\n"
                . "Stock a reponer: {$faltanteValorTexto}\n"
                . "Prom. Costo: {$costoDolarTexto}\n";
        }

        return [
            'html' => $html,
            'texto' => $texto,
        ];
    }

    private static function formatearCantidadDesglose(float $valor, string $unidad = ''): string
    {
        $fmt = number_format($valor, 0, '.', ',');
        return $unidad !== '' ? "{$fmt} {$unidad}" : $fmt;
    }

    private static function formatearCostoDolar(?float $valor, string $vacio = '-'): string
    {
        if ($valor === null || $valor <= 0.0) {
            return $vacio;
        }

        return '$' . number_format($valor, 3, '.', ',');
    }

    /**
     * Determina la unidad común del pie de totales replicando la lógica del modal.
     *
     * @param array<int, array<string, mixed>> $articulosDesglose
     */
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

        if ($unidadCategoria !== '' && $unidadCategoria !== 'MIX') {
            return $unidadCategoria;
        }

        return '';
    }

    /**
     * Construye la tabla HTML inline del desglose de artículos de una categoría para el correo.
     *
     * @param array<int, array<string, mixed>> $articulosDesglose
     * @param string[]                         $almacenesConsulta
     * @param array<string, string>            $almacenesNombres
     */
private function construirTablaDesgloseHtml(
        array $articulosDesglose,
        array $almacenesConsulta,
        array $almacenesNombres,
        string $unidadCategoria
    ): string {
        $totalDesglose = count($articulosDesglose);
        $numColumnas = 4 + (count($almacenesConsulta) * 2);

        $thAlmacenesHtml = '';
        foreach ($almacenesConsulta as $codAlm) {
            $nombreAlm = trim((string) ($almacenesNombres[$codAlm] ?? ''));
            $codAlmHtml = self::esc($codAlm);
            if ($nombreAlm !== '') {
                $nombreAlmHtml = self::esc($nombreAlm);
                $etiquetaTh = "<span style='display:block;font-weight:bold;color:#ffffff;'>{$nombreAlmHtml}</span>"
                    . "<span style='display:block;font-weight:normal;color:#cbd5e1;font-size:10px;'>({$codAlmHtml})</span>";
            } else {
                $etiquetaTh = "Stock {$codAlmHtml}";
            }

            $thAlmacenesHtml .= "
                    <th style='padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;vertical-align:bottom;'>
                        {$etiquetaTh}
                    </th>
                    <th style='padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;vertical-align:bottom;'>
                        <span style='display:block;font-weight:bold;color:#ffffff;'>Prom. Costo</span>
                        <span style='display:block;font-weight:normal;color:#cbd5e1;font-size:10px;'>({$codAlmHtml})</span>
                    </th>";
        }

        if ($totalDesglose === 0) {
            $tbodyHtml = "
                <tr>
                    <td colspan='{$numColumnas}' style='padding:12px 10px;text-align:center;font-size:12px;color:#64748b;font-style:italic;'>
                        No hay artículos activos incluidos en esta categoría.
                    </td>
                </tr>";
            $tfootHtml = '';
        } else {
            $totalesPorAlm = array_fill_keys($almacenesConsulta, 0.0);
            $costoSumaPorAlm = array_fill_keys($almacenesConsulta, 0.0);
            $costoCntPorAlm = array_fill_keys($almacenesConsulta, 0);
            $sumaTotalVisible = 0.0;
            $sumaCostoVisible = 0.0;
            $cntCostoVisible = 0;
            $tbodyHtml = '';

            foreach ($articulosDesglose as $art) {
                $artCod = trim((string) ($art['art_codigo'] ?? $art['codigo'] ?? ''));
                $artNom = trim((string) ($art['art_nombre'] ?? $art['nombre'] ?? ''));
                $ume = trim((string) ($art['unidad_medida'] ?? ''));
                $stockPorAlm = is_array($art['stock_por_almacen'] ?? null) ? $art['stock_por_almacen'] : [];
                $costoPorAlm = is_array($art['costo_dolar_por_almacen'] ?? null) ? $art['costo_dolar_por_almacen'] : [];
                $costoSumaAlmArr = is_array($art['costo_dolar_suma_por_almacen'] ?? null) ? $art['costo_dolar_suma_por_almacen'] : [];
                $costoCntAlmArr = is_array($art['costo_dolar_cnt_por_almacen'] ?? null) ? $art['costo_dolar_cnt_por_almacen'] : [];
                $stockTotalArt = (float) ($art['stock_actual'] ?? 0.0);
                $sumaTotalVisible += $stockTotalArt;
                $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                    ? (float) $art['costo_dolar']
                    : null;
                $sumaCostoVisible += (float) ($art['costo_dolar_suma'] ?? 0.0);
                $cntCostoVisible += (int) ($art['costo_dolar_cnt'] ?? 0);

                $celdasAlmHtml = '';

                foreach ($almacenesConsulta as $codAlm) {
                    $rawAlm = $stockPorAlm[$codAlm] ?? 0.0;
                    $valAlm = is_array($rawAlm) ? (float) ($rawAlm['valor'] ?? 0.0) : (float) $rawAlm;
                    $totalesPorAlm[$codAlm] += $valAlm;
                    $colorVal = $valAlm <= 0 ? '#94a3b8' : '#1e293b';
                    $txtAlm = self::esc(self::formatearCantidadDesglose($valAlm, $ume));

                    $valCostoAlm = null;
                    if (is_array($rawAlm) && isset($rawAlm['costo_dolar']) && $rawAlm['costo_dolar'] !== null) {
                        $valCostoAlm = (float) $rawAlm['costo_dolar'];
                    } elseif (isset($costoPorAlm[$codAlm]) && $costoPorAlm[$codAlm] !== null) {
                        $valCostoAlm = (float) $costoPorAlm[$codAlm];
                    }
                    $costoSumaPorAlm[$codAlm] += (float) ($costoSumaAlmArr[$codAlm] ?? (is_array($rawAlm) ? ($rawAlm['costo_dolar_suma'] ?? 0.0) : 0.0));
                    $costoCntPorAlm[$codAlm] += (int) ($costoCntAlmArr[$codAlm] ?? (is_array($rawAlm) ? ($rawAlm['costo_dolar_cnt'] ?? 0) : 0));

                    $txtCostoAlm = self::esc(self::formatearCostoDolar($valCostoAlm));
                    $colorCostoAlm = ($valCostoAlm === null || $valCostoAlm <= 0.0) ? '#94a3b8' : '#1e293b';

                    $celdasAlmHtml .= "
                    <td style='padding:6px 8px;text-align:right;font-size:11.5px;color:{$colorVal};white-space:nowrap;border-bottom:1px solid #e2e8f0;'>
                        {$txtAlm}
                    </td>
                    <td style='padding:6px 8px;text-align:right;font-size:11.5px;color:{$colorCostoAlm};white-space:nowrap;border-bottom:1px solid #e2e8f0;'>
                        {$txtCostoAlm}
                    </td>";
                }

                $colorTotalArt = $stockTotalArt <= 0 ? '#94a3b8' : '#0f172a';
                $txtTotalArt = self::esc(self::formatearCantidadDesglose($stockTotalArt, $ume));
                $txtCostoArt = self::esc(self::formatearCostoDolar($costoArt));
                $colorCostoArt = ($costoArt === null || $costoArt <= 0.0) ? '#94a3b8' : '#1e293b';
                $artCodHtml = self::esc($artCod !== '' ? $artCod : '-');
                $artNomHtml = self::esc($artNom !== '' ? $artNom : '-');

                $tbodyHtml .= "
                <tr>
                    <td style='padding:6px 8px;font-family:Consolas,monospace;font-size:11.5px;font-weight:bold;color:#1e293b;white-space:nowrap;border-bottom:1px solid #e2e8f0;'>
                        {$artCodHtml}
                    </td>
                    <td style='padding:6px 8px;font-size:11.5px;color:#1e293b;word-break:break-word;border-bottom:1px solid #e2e8f0;'>
                        {$artNomHtml}
                    </td>
                    {$celdasAlmHtml}
                    <td style='padding:6px 8px;text-align:right;font-size:11.5px;font-weight:bold;color:{$colorTotalArt};white-space:nowrap;border-bottom:1px solid #e2e8f0;'>
                        {$txtTotalArt}
                    </td>
                    <td style='padding:6px 8px;text-align:right;font-size:11.5px;color:{$colorCostoArt};white-space:nowrap;border-bottom:1px solid #e2e8f0;'>
                        {$txtCostoArt}
                    </td>
                </tr>";
            }

            $unidadFooter = self::resolverUnidadFooter($articulosDesglose, $unidadCategoria);
            $tdTotalesAlmHtml = '';
            foreach ($almacenesConsulta as $codAlm) {
                $txtSumAlm = self::esc(self::formatearCantidadDesglose($totalesPorAlm[$codAlm], $unidadFooter));
                $promCostoAlm = $costoCntPorAlm[$codAlm] > 0
                    ? ($costoSumaPorAlm[$codAlm] / $costoCntPorAlm[$codAlm])
                    : null;
                $txtCostoAlmFooter = self::esc(self::formatearCostoDolar($promCostoAlm));
                $tdTotalesAlmHtml .= "
                    <td style='padding:7px 8px;text-align:right;font-size:11.5px;font-weight:bold;color:#0f172a;white-space:nowrap;'>
                        {$txtSumAlm}
                    </td>
                    <td style='padding:7px 8px;text-align:right;font-size:11.5px;font-weight:bold;color:#0f172a;white-space:nowrap;'>
                        {$txtCostoAlmFooter}
                    </td>";
            }

            $etiquetaTotal = $totalDesglose === 1 ? '1 artículo' : "{$totalDesglose} artículos";
            $txtGranTotal = self::esc(self::formatearCantidadDesglose($sumaTotalVisible, $unidadFooter));
            $promCostoFooter = $cntCostoVisible > 0 ? ($sumaCostoVisible / $cntCostoVisible) : null;
            $txtCostoFooter = self::esc(self::formatearCostoDolar($promCostoFooter));

            $tfootHtml = "
            <tfoot>
                <tr style='border-top:2px solid #cbd5e1;'>
                    <td colspan='2' style='padding:7px 8px;font-size:11.5px;font-weight:bold;color:#0f172a;'>
                        TOTAL ({$etiquetaTotal})
                    </td>
                    {$tdTotalesAlmHtml}
                    <td style='padding:7px 8px;text-align:right;font-size:11.5px;font-weight:bold;color:#0f172a;white-space:nowrap;'>
                        {$txtGranTotal}
                    </td>
                    <td style='padding:7px 8px;text-align:right;font-size:11.5px;font-weight:bold;color:#0f172a;white-space:nowrap;'>
                        {$txtCostoFooter}
                    </td>
                </tr>
            </tfoot>";
        }

        return "
            <div style='font-size:12px;font-weight:bold;color:#334155;margin-bottom:8px;'>
                Artículos ({$totalDesglose})
            </div>
            <div style='width:100%;overflow-x:auto;'>
                <table
                    role='table'
                    width='100%'
                    cellpadding='0'
                    cellspacing='0'
                    border='0'
                    style='width:100%;table-layout:auto;border-collapse:collapse;border:1px solid #e2e8f0;font-size:11.5px;'
                >
                    <thead>
                        <tr style='background-color:#1f2229;'>
                            <th style='padding:7px 8px;text-align:left;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;'>
                                Código
                            </th>
                            <th style='padding:7px 8px;text-align:left;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;min-width:160px;'>
                                Artículo
                            </th>
                            {$thAlmacenesHtml}
                            <th style='padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;'>
                                Stock Total
                            </th>
                            <th style='padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;'>
                                Prom. Costo
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {$tbodyHtml}
                    </tbody>
                    {$tfootHtml}
                </table>
            </div>";
    }

    /**
     * Construye el resumen en texto plano del desglose de artículos de una categoría.
     *
     * @param array<int, array<string, mixed>> $articulosDesglose
     * @param string[]                         $almacenesConsulta
     * @param array<string, string>            $almacenesNombres
     */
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
            $stockPorAlm = is_array($art['stock_por_almacen'] ?? null) ? $art['stock_por_almacen'] : [];
            $costoPorAlm = is_array($art['costo_dolar_por_almacen'] ?? null) ? $art['costo_dolar_por_almacen'] : [];
            $costoSumaAlmArr = is_array($art['costo_dolar_suma_por_almacen'] ?? null) ? $art['costo_dolar_suma_por_almacen'] : [];
            $costoCntAlmArr = is_array($art['costo_dolar_cnt_por_almacen'] ?? null) ? $art['costo_dolar_cnt_por_almacen'] : [];
            $stockTotalArt = (float) ($art['stock_actual'] ?? 0.0);
            $sumaTotal += $stockTotalArt;
            $costoArt = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                ? (float) $art['costo_dolar']
                : null;
            $sumaCosto += (float) ($art['costo_dolar_suma'] ?? 0.0);
            $cntCosto += (int) ($art['costo_dolar_cnt'] ?? 0);

            $partesAlm = [];
            foreach ($almacenesConsulta as $codAlm) {
                $rawAlm = $stockPorAlm[$codAlm] ?? 0.0;
                $valAlm = is_array($rawAlm) ? (float) ($rawAlm['valor'] ?? 0.0) : (float) $rawAlm;
                $totalesPorAlm[$codAlm] += $valAlm;
                $valCostoAlm = null;
                if (is_array($rawAlm) && isset($rawAlm['costo_dolar']) && $rawAlm['costo_dolar'] !== null) {
                    $valCostoAlm = (float) $rawAlm['costo_dolar'];
                } elseif (isset($costoPorAlm[$codAlm]) && $costoPorAlm[$codAlm] !== null) {
                    $valCostoAlm = (float) $costoPorAlm[$codAlm];
                }
                $costoSumaPorAlm[$codAlm] += (float) ($costoSumaAlmArr[$codAlm] ?? (is_array($rawAlm) ? ($rawAlm['costo_dolar_suma'] ?? 0.0) : 0.0));
                $costoCntPorAlm[$codAlm] += (int) ($costoCntAlmArr[$codAlm] ?? (is_array($rawAlm) ? ($rawAlm['costo_dolar_cnt'] ?? 0) : 0));
                $nomAlm = trim((string) ($almacenesNombres[$codAlm] ?? ''));
                $etiquetaAlm = $nomAlm !== '' ? "{$nomAlm} ({$codAlm})" : $codAlm;
                $partesAlm[] = "{$etiquetaAlm}: " . self::formatearCantidadDesglose($valAlm, $ume)
                    . ' (Prom. Costo: ' . self::formatearCostoDolar($valCostoAlm) . ')';
            }

            $partesAlm[] = 'Total: ' . self::formatearCantidadDesglose($stockTotalArt, $ume);
            $partesAlm[] = 'Prom. Costo: ' . self::formatearCostoDolar($costoArt);
            $lineas[] = "  - [{$artCod}] {$artNom} | " . implode(' | ', $partesAlm);
        }

        $unidadFooter = self::resolverUnidadFooter($articulosDesglose, $unidadCategoria);
        $partesTotal = [];
        foreach ($almacenesConsulta as $codAlm) {
            $nomAlm = trim((string) ($almacenesNombres[$codAlm] ?? ''));
            $etiquetaAlm = $nomAlm !== '' ? "{$nomAlm} ({$codAlm})" : $codAlm;
            $promCostoAlm = $costoCntPorAlm[$codAlm] > 0
                ? ($costoSumaPorAlm[$codAlm] / $costoCntPorAlm[$codAlm])
                : null;
            $partesTotal[] = "{$etiquetaAlm}: " . self::formatearCantidadDesglose($totalesPorAlm[$codAlm], $unidadFooter)
                . ' (Prom. Costo: ' . self::formatearCostoDolar($promCostoAlm) . ')';
        }
        $partesTotal[] = 'Total: ' . self::formatearCantidadDesglose($sumaTotal, $unidadFooter);
        $promCostoTotal = $cntCosto > 0 ? ($sumaCosto / $cntCosto) : null;
        $partesTotal[] = 'Prom. Costo: ' . self::formatearCostoDolar($promCostoTotal);

        $etiquetaTotal = $total === 1 ? '1 artículo' : "{$total} artículos";
        $lineas[] = "  TOTAL ({$etiquetaTotal}): " . implode(' | ', $partesTotal);

        return implode("\n", $lineas) . "\n";
    }

    /**
     * Resuelve los almacenes físicos de consulta y sus nombres descriptivos para plantillas de correo.
     *
     * @return array{0: string[], 1: array<string, string>}
     */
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

    /**
     * Construye el bloque HTML de aviso de artículos nuevos pendientes para incrustar en el correo de alerta.
     *
     * @param array<int, array<string, mixed>> $articulosNuevos
     * @param string[]                         $almacenesConsulta
     * @param array<string, string>            $almacenesNombres
     */
    private function construirSeccionArticulosNuevosHtml(
        array $articulosNuevos,
        array $almacenesConsulta,
        array $almacenesNombres
    ): string {
        if (empty($articulosNuevos)) {
            return '';
        }

        $total = count($articulosNuevos);
        $subtitulo = $total === 1
            ? 'Se detectó 1 artículo nuevo en categorías monitoreadas.'
            : "Se detectaron {$total} artículos nuevos en categorías monitoreadas.";

        $tablaHtml = $this->construirTablaPendientesEmailHtml(
            $articulosNuevos,
            $almacenesConsulta,
            $almacenesNombres
        );

        return "
        <div style='
            margin-top:22px;
            border:1px solid #f59e0b;
            border-radius:6px;
            overflow:hidden;
            background-color:#ffffff;
        '>
            <div style='
                padding:11px 14px;
                background-color:#fffbeb;
                border-bottom:1px solid #fde68a;
            '>
                <div style='font-size:13.5px;font-weight:bold;color:#92400e;'>
                    NUEVOS ARTÍCULOS DETECTADOS (PENDIENTES DE REVISIÓN)
                </div>
                <div style='margin-top:3px;font-size:12px;color:#b45309;'>
                    {$subtitulo} No suman al stock mínimo configurado hasta su aprobación o exclusión en el panel web.
                </div>
            </div>
            <div style='padding:10px 12px;'>
                {$tablaHtml}
            </div>
        </div>";
    }

    /**
     * Renderiza la tabla HTML inline de artículos nuevos pendientes reutilizable en correos combinados o exclusivos.
     *
     * @param array<int, array<string, mixed>> $articulosNuevos
     * @param string[]                         $almacenesConsulta
     * @param array<string, string>            $almacenesNombres
     */
    private function construirTablaPendientesEmailHtml(
        array $articulosNuevos,
        array $almacenesConsulta,
        array $almacenesNombres
    ): string {
        $thAlmacenesHtml = '';
        foreach ($almacenesConsulta as $codAlm) {
            $nombreAlm = trim((string) ($almacenesNombres[$codAlm] ?? ''));
            $codAlmHtml = self::esc($codAlm);
            if ($nombreAlm !== '') {
                $nombreAlmHtml = self::esc($nombreAlm);
                $etiquetaTh = "<span style='display:block;font-weight:bold;color:#ffffff;'>{$nombreAlmHtml}</span>"
                    . "<span style='display:block;font-weight:normal;color:#cbd5e1;font-size:10px;'>({$codAlmHtml})</span>";
            } else {
                $etiquetaTh = "Stock {$codAlmHtml}";
            }

            $thAlmacenesHtml .= "
                    <th style='padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;vertical-align:bottom;'>
                        {$etiquetaTh}
                    </th>
                    <th style='padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;vertical-align:bottom;'>
                        <span style='display:block;font-weight:bold;color:#ffffff;'>Prom. Costo</span>
                        <span style='display:block;font-weight:normal;color:#cbd5e1;font-size:10px;'>({$codAlmHtml})</span>
                    </th>";
        }

        $filasHtml = '';
        foreach ($articulosNuevos as $art) {
            $grupoNombre = trim((string) ($art['grupo_nombre'] ?? ''));
            $grupoHtml = $grupoNombre !== ''
                ? self::esc($grupoNombre)
                : "<span style='color:#94a3b8;'>-</span>";

            $linCod = trim((string) ($art['lin_codigo'] ?? ''));
            $linNom = trim((string) ($art['lin_nombre'] ?? ''));
            $catTxt = $linNom !== '' ? "{$linNom} ({$linCod})" : $linCod;
            $catHtml = self::esc($catTxt);

            $artCodHtml = self::esc(trim((string) ($art['art_codigo'] ?? '')));
            $artNomHtml = self::esc(trim((string) ($art['art_nombre'] ?? '')));
            $ume = trim((string) ($art['unidad_medida'] ?? ''));
            $fechaDetHtml = self::esc(trim((string) ($art['fecha_deteccion'] ?? '')));
            $stockPorAlm = is_array($art['stock_por_almacen'] ?? null) ? $art['stock_por_almacen'] : [];
            $costoPorAlm = is_array($art['costo_dolar_por_almacen'] ?? null) ? $art['costo_dolar_por_almacen'] : [];
            $stockTotal = (float) ($art['stock_actual'] ?? 0.0);

            $celdasAlmHtml = '';
            foreach ($almacenesConsulta as $codAlm) {
                $valAlm = (float) ($stockPorAlm[$codAlm] ?? 0.0);
                $colorVal = $valAlm <= 0 ? '#94a3b8' : '#1e293b';
                $txtAlm = self::esc(self::formatearCantidadDesglose($valAlm, $ume));
                $valCostoAlm = isset($costoPorAlm[$codAlm]) && $costoPorAlm[$codAlm] !== null
                    ? (float) $costoPorAlm[$codAlm]
                    : null;
                $txtCostoAlm = self::esc(self::formatearCostoDolar($valCostoAlm));
                $colorCostoAlm = ($valCostoAlm === null || $valCostoAlm <= 0.0) ? '#94a3b8' : '#1e293b';
                $celdasAlmHtml .= "
                    <td style='padding:6px 8px;text-align:right;font-size:11.5px;color:{$colorVal};white-space:nowrap;border-bottom:1px solid #e2e8f0;'>
                        {$txtAlm}
                    </td>
                    <td style='padding:6px 8px;text-align:right;font-size:11.5px;color:{$colorCostoAlm};white-space:nowrap;border-bottom:1px solid #e2e8f0;'>
                        {$txtCostoAlm}
                    </td>";
            }

            $stockTotalTxt = self::esc(self::formatearCantidadDesglose($stockTotal, $ume));
            $colorTotal = $stockTotal <= 0 ? '#64748b' : '#0f172a';
            $costoPend = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                ? (float) $art['costo_dolar']
                : null;
            $costoPendTxt = self::esc(self::formatearCostoDolar($costoPend));
            $colorCostoPend = ($costoPend === null || $costoPend <= 0.0) ? '#94a3b8' : '#1e293b';

            $filasHtml .= "
                <tr>
                    <td style='padding:6px 8px;font-size:11.5px;color:#334155;border-bottom:1px solid #e2e8f0;'>{$grupoHtml}</td>
                    <td style='padding:6px 8px;font-size:11.5px;color:#0f172a;font-weight:600;border-bottom:1px solid #e2e8f0;'>{$catHtml}</td>
                    <td style='padding:6px 8px;font-family:Consolas,monospace;font-size:11.5px;color:#334155;white-space:nowrap;border-bottom:1px solid #e2e8f0;'>{$artCodHtml}</td>
                    <td style='padding:6px 8px;font-size:11.5px;color:#1e293b;border-bottom:1px solid #e2e8f0;'>{$artNomHtml}</td>
                    {$celdasAlmHtml}
                    <td style='padding:6px 8px;text-align:right;font-size:11.5px;font-weight:bold;color:{$colorTotal};white-space:nowrap;border-bottom:1px solid #e2e8f0;'>{$stockTotalTxt}</td>
                    <td style='padding:6px 8px;text-align:right;font-size:11.5px;color:{$colorCostoPend};white-space:nowrap;border-bottom:1px solid #e2e8f0;'>{$costoPendTxt}</td>
                    <td style='padding:6px 8px;font-size:11px;color:#64748b;white-space:nowrap;border-bottom:1px solid #e2e8f0;'>{$fechaDetHtml}</td>
                </tr>";
        }

        return "
        <div style='overflow-x:auto;'>
            <table width='100%' cellpadding='0' cellspacing='0' style='border-collapse:collapse;width:100%;border:1px solid #cbd5e1;'>
                <thead>
                    <tr>
                        <th style='padding:7px 8px;text-align:left;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;'>Grupo</th>
                        <th style='padding:7px 8px;text-align:left;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;'>Categoría</th>
                        <th style='padding:7px 8px;text-align:left;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;'>Código</th>
                        <th style='padding:7px 8px;text-align:left;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;min-width:160px;'>Artículo</th>
                        {$thAlmacenesHtml}
                        <th style='padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;'>Stock Total</th>
                        <th style='padding:7px 8px;text-align:right;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;'>Prom. Costo</th>
                        <th style='padding:7px 8px;text-align:left;font-size:11px;font-weight:bold;color:#ffffff;background-color:#1f2229;border-bottom:2px solid #334155;white-space:nowrap;'>Detectado</th>
                    </tr>
                </thead>
                <tbody>
                    {$filasHtml}
                </tbody>
            </table>
        </div>";
    }

    /**
     * Genera el bloque en texto plano para artículos nuevos pendientes.
     *
     * @param array<int, array<string, mixed>> $articulosNuevos
     * @param string[]                         $almacenesConsulta
     */
    private function construirSeccionArticulosNuevosTexto(
        array $articulosNuevos,
        array $almacenesConsulta,
        bool $soloContenido = false
    ): string {
        if (empty($articulosNuevos)) {
            return '';
        }

        $lineas = [];
        if (!$soloContenido) {
            $lineas[] = '';
            $lineas[] = '====================================';
            $lineas[] = 'NUEVOS ARTÍCULOS DETECTADOS (PENDIENTES DE REVISIÓN): ' . count($articulosNuevos);
            $lineas[] = 'Nota: No suman en el stock mínimo hasta ser aprobados o excluidos en el sistema.';
            $lineas[] = '------------------------------------';
        }

        foreach ($articulosNuevos as $art) {
            $grupoNombre = trim((string) ($art['grupo_nombre'] ?? ''));
            $linCod = trim((string) ($art['lin_codigo'] ?? ''));
            $linNom = trim((string) ($art['lin_nombre'] ?? ''));
            $artCod = trim((string) ($art['art_codigo'] ?? ''));
            $artNom = trim((string) ($art['art_nombre'] ?? ''));
            $ume = trim((string) ($art['unidad_medida'] ?? ''));
            $fechaDet = trim((string) ($art['fecha_deteccion'] ?? ''));
            $stockPorAlm = is_array($art['stock_por_almacen'] ?? null) ? $art['stock_por_almacen'] : [];
            $costoPorAlm = is_array($art['costo_dolar_por_almacen'] ?? null) ? $art['costo_dolar_por_almacen'] : [];
            $stockTotal = (float) ($art['stock_actual'] ?? 0.0);

            $desgloseAlms = [];
            foreach ($almacenesConsulta as $codAlm) {
                $valCostoAlm = isset($costoPorAlm[$codAlm]) && $costoPorAlm[$codAlm] !== null
                    ? (float) $costoPorAlm[$codAlm]
                    : null;
                $desgloseAlms[] = "{$codAlm}: " . self::formatearCantidadDesglose((float) ($stockPorAlm[$codAlm] ?? 0.0), $ume)
                    . ' (Prom. Costo: ' . self::formatearCostoDolar($valCostoAlm) . ')';
            }

            $costoPend = isset($art['costo_dolar']) && $art['costo_dolar'] !== null
                ? (float) $art['costo_dolar']
                : null;
            $prefijoGrupo = $grupoNombre !== '' ? "Grupo: {$grupoNombre} | " : '';
            $lineas[] = "- {$prefijoGrupo}Categoría: {$linNom} ({$linCod}) | {$artCod} - {$artNom}";
            $lineas[] = '  Stock Total: ' . self::formatearCantidadDesglose($stockTotal, $ume)
                . ' [' . implode(' | ', $desgloseAlms) . ']'
                . ' | Prom. Costo: ' . self::formatearCostoDolar($costoPend)
                . ($fechaDet !== '' ? " | Detectado: {$fechaDet}" : '');
        }

        return implode("\n", $lineas);
    }

    private function construirFooterHtml(): string
    {
        $logoImgHtml = '';

        if (is_file($this->rutaLogoFooter)) {
            $logoImgHtml = "
        <img
            src='cid:tecnofilm'
            alt='Tecnofilm'
            width='260'
            style='display:inline-block;max-width:260px;width:100%;height:auto;border:0;'
        >";
        } else {
            error_log('Logo del footer no encontrado: ' . $this->rutaLogoFooter);
        }

        return "
    <div style='
        border-top:1px solid #e2e8f0;
        padding:18px 12px;
        text-align:center;
        background-color:#ffffff;
    '>
        {$logoImgHtml}
        <p style='
            margin:" . ($logoImgHtml !== '' ? '12px' : '0') . " 0 0 0;
            font-size:11.5px;
            color:#888888;
            line-height:1.4;
        '>
            Este es un correo automático, no mande una respuesta por aquí.
        </p>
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
                $textoCantidad = $cantGrupos === 1
                    ? '1 grupo requiere atención'
                    : "{$cantGrupos} grupos requieren atención";
                $textoIntro = 'Se detectaron los siguientes grupos con un stock físico consolidado igual o inferior al mínimo.';
            } elseif ($cantGrupos > 0 && $cantCategoriasSueltas > 0) {
                $textoCantidad = "{$cantGrupos} " . ($cantGrupos === 1 ? 'grupo' : 'grupos')
                    . " y {$cantCategoriasSueltas} " . ($cantCategoriasSueltas === 1 ? 'categoría' : 'categorías')
                    . ' requieren atención';
                $textoIntro = 'Se detectaron los siguientes grupos y categorías con un stock físico consolidado igual o inferior al mínimo.';
            } else {
                $textoCantidad = $cantidad === 1
                    ? '1 categoría requiere atención'
                    : "{$cantidad} categorías requieren atención";
                $textoIntro = 'Se detectaron las siguientes categorías con un stock físico consolidado igual o inferior al mínimo.';
            }
            $anchoMaximo = '980px';
        } else {
            $textoCantidad = $cantidad === 1
                ? '1 artículo requiere atención'
                : "{$cantidad} artículos requieren atención";
            $textoIntro = 'Se detectaron los siguientes artículos con un stock físico igual o inferior al mínimo.';
            $anchoMaximo = '640px';
        }

        $nombreAlmacenHtml = self::esc($nombreAlmacen);
        $etiquetaAlmacenes = function_exists('getEtiquetaAlmacenes') ? getEtiquetaAlmacenes($almCodigo) : $almCodigo;
        $prefijoAlmacen = (function_exists('esAlmacenCompuesto') && esAlmacenCompuesto($almCodigo)) ? 'Almacenes' : 'Almacén';
        $almCodigoHtml = self::esc($etiquetaAlmacenes);
        $footerHtml = $this->construirFooterHtml();

        return "
<div style='
    width:100%;
    max-width:{$anchoMaximo};
    margin:0 auto;
    font-family:Arial,Helvetica,sans-serif;
    box-sizing:border-box;
    color:#333333;
'>

    <div style='
        background-color:#c62828;
        color:#ffffff;
        padding:22px 14px;
        text-align:center;
        box-sizing:border-box;
    '>
        <h2 style='
            margin:0;
            font-size:21px;
        '>
            ALERTA DE STOCK MÍNIMO
        </h2>

        <div style='
            margin-top:8px;
            font-size:15px;
            font-weight:bold;
            letter-spacing:0.02em;
            text-transform:uppercase;
        '>
            {$prefijoAlmacen}: {$almCodigoHtml} - {$nombreAlmacenHtml}
        </div>

        <p style='
            margin:8px 0 0 0;
            font-size:13.5px;
            opacity:0.95;
        '>
            {$textoCantidad}.
        </p>
    </div>

    <div style='
        padding:18px 12px;
        background-color:#ffffff;
        box-sizing:border-box;
    '>

        <p style='
            font-size:14px;
            line-height:1.5;
            margin:0 0 18px 0;
        '>
            {$textoIntro}
        </p>

        {$tarjetasHtml}

        {$seccionExtraHtml}

        <p style='
            margin-top:20px;
            font-size:12px;
            color:#777777;
        '>
            Fecha de generación: {$fecha}
        </p>

    </div>
{$footerHtml}
</div>";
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
            $pieAccion = $esPorCategoria
                ? 'Se requiere gestionar la reposición de estas categorías.'
                : 'Se requiere gestionar la reposición de estos artículos.';
        }

        return
            "ALERTA DE STOCK MÍNIMO - {$nombreAlmacen} ({$prefijoAlmacen} {$etiquetaAlmacenes})\n"
            . "====================================\n"
            . "{$etiquetaCant}: {$cantidad}\n"
            . "Fecha: {$fecha}\n"
            . "====================================\n\n"
            . implode("\n------------------------------------\n", $lineasTexto)
            . ($seccionExtraTexto !== '' ? "\n{$seccionExtraTexto}" : '')
            . "\n{$pieAccion}\n\n"
            . "Este es un correo automático, no mande una respuesta por aquí.";
    }

    /**
     * Envía un correo mediante SMTP de Microsoft 365 / Outlook.
     */
    public function enviarCorreo(
        string|array $destinatarios,
        string $asunto,
        string $cuerpoHtml,
        string $cuerpoTexto = ''
    ): bool {
        $listaDestinatarios = $this->normalizarDestinatarios(
            $destinatarios
        );

        if (empty($listaDestinatarios)) {
            throw new RuntimeException(
                'No hay destinatarios especificados para el envío.'
            );
        }

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();

            $mail->Host = $this->host;
            $mail->SMTPAuth = true;

            $mail->Username = $this->username;
            $mail->Password = $this->password;

            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $this->port;

            $mail->CharSet = 'UTF-8';
            $mail->Timeout = 20;
            $mail->SMTPDebug = 0;

            // No desactivar la validación de certificados TLS.
            $mail->setFrom(
                $this->fromEmail,
                $this->fromName
            );

            foreach ($listaDestinatarios as $correo) {

                if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException(
                        "Dirección de correo no válida: {$correo}"
                    );
                }

                $mail->addAddress($correo);
            }

            $mail->isHTML(true);

            $mail->Subject = $asunto;
            $mail->Body = $cuerpoHtml;

            $mail->AltBody = $cuerpoTexto !== ''
                ? $cuerpoTexto
                : strip_tags($cuerpoHtml);

            // Logo embebido: el cid debe coincidir con src='cid:tecnofilm'.
            if (is_file($this->rutaLogoFooter)) {
                $mail->addEmbeddedImage(
                    $this->rutaLogoFooter,
                    'tecnofilm',
                    basename($this->rutaLogoFooter)
                );
            }

            $mail->send();

            return true;

        } catch (PHPMailerException $e) {

            throw new RuntimeException(
                'Error al enviar correo mediante Microsoft 365 / Outlook: '
                . $mail->ErrorInfo,
                0,
                $e
            );
        }
    }
}