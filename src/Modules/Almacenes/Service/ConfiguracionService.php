<?php

declare(strict_types=1);

namespace Manue\SistemaNotificaciones\Modules\Almacenes\Service;

use Manue\SistemaNotificaciones\Modules\Almacenes\Repository\StockRepository;
use RuntimeException;

/**
 * Servicio de negocio para configuraciones de stock mínimo (artículos y categorías).
 */
class ConfiguracionService
{
    public function __construct(private StockRepository $repositorio)
    {
    }

    /**
     * Lista paginada en formato JSON puro (reutilizable por SPA/Angular o clientes API).
     */
    public function listarPaginado(string $almActivo, array $queryParams): array
    {
        $esPorCategoria = esMonitoreoPorCategoria($almActivo);
        $consulta = leerFiltrosYOrdenListado($queryParams, $esPorCategoria, true);
        $pagina = max(1, (int) ($queryParams['pagina'] ?? 1));
        $porPaginaRaw = (int) ($queryParams['por_pagina'] ?? 10);
        $porPagina = in_array($porPaginaRaw, [10, 20, 50, 100], true) ? $porPaginaRaw : 10;

        $pag = $this->repositorio->listarConfiguracionPaginada(
            $almActivo,
            $consulta['filtros'],
            $consulta['orden'],
            $pagina,
            $porPagina
        );
        $totales = $this->repositorio->obtenerTotalesConfiguracion($almActivo);
        $pendientes = $esPorCategoria
            ? $this->repositorio->contarPendientesPorEntidad($almActivo)
            : ['total' => 0, 'por_categoria' => [], 'por_grupo' => [], 'detalle' => []];

        return [
            'exito' => true,
            'alm_codigo' => $almActivo,
            'alm_nombre' => getNombreAlmacen($almActivo),
            'es_por_categoria' => $esPorCategoria,
            'pagina' => $pag['pagina'],
            'por_pagina' => $pag['por_pagina'],
            'total' => $pag['total'],
            'total_paginas' => $pag['total_paginas'],
            'totales' => $totales,
            'pendientes_info' => $pendientes,
            'items' => $pag['items'],
        ];
    }

    /**
     * Obtiene los datos necesarios para abrir el modal de crear o editar configuración.
     */
    public function obtenerDatosModal(string $empCodigo, string $almActivo, string $artParam = '', string $empParam = ''): array
    {
        $almNombre = getNombreAlmacen($almActivo);
        $esPorCategoria = esMonitoreoPorCategoria($almActivo);
        $maxLenCodigo = $esPorCategoria ? 3 : 30;
        $empConsulta = $empParam !== '' ? $empParam : $empCodigo;

        $listaGrupos = $esPorCategoria
            ? $this->repositorio->listarGrupos($empCodigo, $almActivo)
            : [];

        $registroResp = null;
        if ($artParam !== '') {
            if ($empConsulta !== $empCodigo || strlen($artParam) > $maxLenCodigo) {
                throw new RuntimeException('La identificación del registro no es válida.');
            }

            $registro = $this->repositorio->obtenerConfiguracion($empConsulta, $artParam, $almActivo);
            if ($registro === null) {
                throw new RuntimeException('El registro solicitado no existe.');
            }

            $stockActual = $registro['stock_actual'] !== null ? (float) $registro['stock_actual'] : null;
            $unidadMedida = trim((string) ($registro['unidad_medida'] ?? ''));

            $registroResp = [
                'emp_codigo' => $empConsulta,
                'art_codigo' => trim((string) $registro['art_codigo']),
                'alm_codigo' => $almActivo,
                'art_nombre' => trim((string) ($registro['art_nombre'] ?? '')),
                'unidad_medida' => $unidadMedida,
                'categoria' => trim((string) ($registro['categoria'] ?? '')),
                'fam_nombre' => trim((string) ($registro['fam_nombre'] ?? '')),
                'tfa_nombre' => trim((string) ($registro['tfa_nombre'] ?? '')),
                'stock_actual' => $stockActual,
                'stock_actual_formateado' => formatearStockCantidad($stockActual, $unidadMedida),
                'cant_articulos' => (int) ($registro['cant_articulos'] ?? 0),
                'stock_minimo' => normalizarStock($registro['stock_minimo']),
                'disponible' => (int) ($registro['disponible'] ?? 1),
                'id_grupo' => (isset($registro['id_grupo']) && $registro['id_grupo'] !== null)
                    ? (int) $registro['id_grupo']
                    : null,
                'grupo_nombre' => trim((string) ($registro['grupo_nombre'] ?? '')),
            ];
        }

        $gruposFmt = array_map(
            static fn(array $g): array => [
                'id_grupo' => (int) $g['id_grupo'],
                'nombre' => (string) $g['nombre'],
                'stock_minimo' => normalizarStock($g['stock_minimo'] ?? 0),
            ],
            $listaGrupos
        );

        return [
            'exito' => true,
            'modo' => $registroResp !== null ? 'editar' : 'crear',
            'es_por_categoria' => $esPorCategoria,
            'alm_codigo' => $almActivo,
            'alm_nombre' => $almNombre,
            'alm_etiqueta' => getEtiquetaAlmacenes($almActivo),
            'max_len_codigo' => $maxLenCodigo,
            'grupos' => $gruposFmt,
            'registro' => $registroResp,
        ];
    }

    /**
     * Crea una nueva configuración de stock mínimo (o reactiva una existente inactiva).
     */
    public function crear(string $empCodigo, string $almActivo, array $datos): array
    {
        $almNombre = getNombreAlmacen($almActivo);
        $esPorCategoria = esMonitoreoPorCategoria($almActivo);

        $artCodigo = trim((string) ($datos['art_codigo'] ?? ''));
        $stockMinimo = str_replace(',', '', trim((string) ($datos['stock_minimo'] ?? '')));
        $disponible = isset($datos['disponible']) && (string) $datos['disponible'] === '0' ? 0 : 1;
        $idGrupoRaw = ($esPorCategoria && isset($datos['id_grupo'])) ? trim((string) $datos['id_grupo']) : '';
        $idGrupo = ($idGrupoRaw !== '' && ctype_digit($idGrupoRaw) && (int) $idGrupoRaw > 0) ? (int) $idGrupoRaw : null;

        if ($esPorCategoria && $idGrupo !== null && $stockMinimo === '') {
            $stockMinimo = '0';
        }

        validarCamposConfiguracionPost($artCodigo, $stockMinimo, $esPorCategoria);

        $artNombre = $esPorCategoria
            ? $this->repositorio->obtenerNombreCategoria($artCodigo)
            : $this->repositorio->obtenerNombreArticulo($empCodigo, $artCodigo);

        if ($artNombre === '') {
            throw new RuntimeException(
                $esPorCategoria
                    ? "La categoría con código '{$artCodigo}' no existe en el catálogo maestro (mae_linea). Seleccione una categoría válida con el botón 'Buscar en catálogo'."
                    : "El artículo con código '{$artCodigo}' no existe en el catálogo maestro (mae_articulo). Seleccione un artículo válido con el botón 'Buscar en catálogo'."
            );
        }

        $disponibleExistente = $this->repositorio->obtenerDisponibleConfiguracion(
            $empCodigo,
            $almActivo,
            $artCodigo
        );

        if ($disponibleExistente !== null) {
            if ($disponibleExistente === 1) {
                throw new RuntimeException(
                    $esPorCategoria
                        ? "La categoría {$artCodigo} ({$artNombre}) ya tiene una configuración activa para la empresa {$empCodigo} y el almacén {$almActivo} ({$almNombre})."
                        : "El artículo {$artCodigo} ({$artNombre}) ya tiene una configuración activa para la empresa {$empCodigo} y el almacén {$almActivo} ({$almNombre})."
                );
            }

            $this->repositorio->actualizarStockYDisponible(
                $empCodigo,
                $artCodigo,
                $almActivo,
                $stockMinimo,
                $disponible
            );
        } else {
            $this->repositorio->insertarConfiguracion(
                $empCodigo,
                $artCodigo,
                $almActivo,
                $stockMinimo,
                $disponible
            );
        }

        if ($esPorCategoria && $idGrupo !== null) {
            $this->repositorio->asignarCategoriaAGrupo($empCodigo, $artCodigo, $almActivo, $idGrupo);
        }

        if (
            $esPorCategoria
            && $this->repositorio->tieneTablaCategoriaArticulo()
            && (string) ($datos['articulos_seleccion_enviada'] ?? '0') === '1'
        ) {
            $selJson = is_array($datos['articulos_seleccion_json'] ?? null)
                ? (string) json_encode($datos['articulos_seleccion_json'])
                : (string) ($datos['articulos_seleccion_json'] ?? '[]');
            $itemsSel = parsearSeleccionArticulosPost($selJson, $artCodigo);
            if (!empty($itemsSel)) {
                $this->repositorio->guardarSeleccionArticulosCategoria($empCodigo, $almActivo, $itemsSel);
            }
        }

        $etiqueta = $esPorCategoria ? 'para la categoría' : 'para el artículo';

        return [
            'exito' => true,
            'art_codigo' => $artCodigo,
            'art_nombre' => $artNombre,
            'mensaje' => "Configuración de stock {$etiqueta} {$artCodigo} ({$artNombre}) registrada exitosamente.",
        ];
    }

    /**
     * Actualiza una configuración existente (stock mínimo, disponibilidad, grupo y selección de artículos).
     */
    public function actualizar(string $empCodigo, string $almActivo, string $artOriginal, array $datos): array
    {
        $almNombre = getNombreAlmacen($almActivo);
        $esPorCategoria = esMonitoreoPorCategoria($almActivo);
        $maxLenCodigo = $esPorCategoria ? 3 : 30;

        $empOriginal = trim((string) ($datos['emp_original'] ?? $empCodigo));
        $almOriginal = trim((string) ($datos['alm_original'] ?? $almActivo));
        $artOrigLimpio = trim($artOriginal !== '' ? $artOriginal : (string) ($datos['art_original'] ?? ''));

        if (
            $empOriginal !== $empCodigo
            || $almOriginal !== $almActivo
            || $artOrigLimpio === ''
            || strlen($artOrigLimpio) > $maxLenCodigo
        ) {
            throw new RuntimeException('La identificación del registro no es válida.');
        }

        $artCodigo = trim((string) ($datos['art_codigo'] ?? $artOrigLimpio));
        $stockMinimo = str_replace(',', '', trim((string) ($datos['stock_minimo'] ?? '')));
        $disponible = isset($datos['disponible']) ? (int) $datos['disponible'] : 1;
        $idGrupoRaw = ($esPorCategoria && isset($datos['id_grupo'])) ? trim((string) $datos['id_grupo']) : '';
        $idGrupo = ($idGrupoRaw !== '' && ctype_digit($idGrupoRaw) && (int) $idGrupoRaw > 0) ? (int) $idGrupoRaw : null;

        $stockDeshabilitadoPorGrupo = ($esPorCategoria && $idGrupo !== null && $stockMinimo === '');

        if (!in_array($disponible, [0, 1], true)) {
            throw new RuntimeException('El valor del campo disponible no es válido.');
        }
        validarCamposConfiguracionPost($artCodigo, $stockMinimo, $esPorCategoria, $stockDeshabilitadoPorGrupo);

        $registroActual = $this->repositorio->obtenerConfiguracion($empOriginal, $artOrigLimpio, $almOriginal);
        if ($registroActual === null) {
            throw new RuntimeException('El registro que intentas modificar ya no existe.');
        }

        $artNombre = trim((string) ($registroActual['art_nombre'] ?? ''));
        $articuloCambio = ($artCodigo !== trim((string) $registroActual['art_codigo']));
        if ($articuloCambio && $artCodigo !== '') {
            $artNombre = $esPorCategoria
                ? $this->repositorio->obtenerNombreCategoria($artCodigo)
                : $this->repositorio->obtenerNombreArticulo($empOriginal, $artCodigo);
        }

        if ($artNombre === '') {
            throw new RuntimeException(
                $esPorCategoria
                    ? "La categoría con código '{$artCodigo}' no existe en el catálogo maestro (mae_linea)."
                    : "El artículo con código '{$artCodigo}' no existe en el catálogo maestro (mae_articulo)."
            );
        }

        if ($stockDeshabilitadoPorGrupo) {
            $stockMinimo = normalizarStock($registroActual['stock_minimo']);
        }

        $stockCambio = !$stockDeshabilitadoPorGrupo && (
            normalizarStock($stockMinimo) !== normalizarStock($registroActual['stock_minimo'])
        );

        $disponibleActual = (int) ($registroActual['disponible'] ?? 1);
        $disponibleCambio = ($disponible !== $disponibleActual);
        $idGrupoActual = (isset($registroActual['id_grupo']) && $registroActual['id_grupo'] !== null)
            ? (int) $registroActual['id_grupo']
            : null;
        $grupoCambio = $esPorCategoria && ($idGrupo !== $idGrupoActual);

        $itemsSeleccionArticulos = [];
        $articulosCambiaron = false;
        if (
            $esPorCategoria
            && $this->repositorio->tieneTablaCategoriaArticulo()
            && (string) ($datos['articulos_seleccion_enviada'] ?? '0') === '1'
        ) {
            $selJson = is_array($datos['articulos_seleccion_json'] ?? null)
                ? (string) json_encode($datos['articulos_seleccion_json'])
                : (string) ($datos['articulos_seleccion_json'] ?? '[]');
            $itemsSeleccionArticulos = parsearSeleccionArticulosPost($selJson, $artCodigo);
            if (!empty($itemsSeleccionArticulos)) {
                $actualesArts = $this->repositorio->listarArticulosPorCategoria($empOriginal, $almOriginal, $artCodigo);
                $mapaActualArts = [];
                foreach ($actualesArts as $artDb) {
                    $cDb = trim((string) ($artDb['art_codigo'] ?? ''));
                    if ($cDb !== '') {
                        $mapaActualArts[$cDb] = strtoupper(trim((string) ($artDb['estado_articulo'] ?? '')));
                    }
                }
                foreach ($itemsSeleccionArticulos as $itNuevo) {
                    $estPrevio = $mapaActualArts[$itNuevo['art_codigo']] ?? '';
                    if ($estPrevio !== $itNuevo['estado']) {
                        $articulosCambiaron = true;
                        break;
                    }
                }
            }
        }

        if (!$articuloCambio && !$stockCambio && !$disponibleCambio && !$grupoCambio && !$articulosCambiaron) {
            return [
                'exito' => true,
                'sin_cambios' => true,
                'mensaje' => 'No se realizaron modificaciones en el registro.',
            ];
        }

        if ($articuloCambio || $stockCambio || $disponibleCambio) {
            $this->repositorio->actualizarConfiguracion(
                $empOriginal,
                $artOrigLimpio,
                $almOriginal,
                $artCodigo,
                $stockMinimo,
                $disponible,
                $articuloCambio,
                $almNombre
            );
        }

        if ($grupoCambio) {
            $this->repositorio->asignarCategoriaAGrupo($empOriginal, $artCodigo, $almOriginal, $idGrupo);
        }

        if ($articulosCambiaron && !empty($itemsSeleccionArticulos)) {
            $this->repositorio->guardarSeleccionArticulosCategoria($empOriginal, $almOriginal, $itemsSeleccionArticulos);
        }

        $etiqueta = $esPorCategoria ? 'para la categoría' : 'para el artículo';

        return [
            'exito' => true,
            'sin_cambios' => false,
            'art_codigo' => $artCodigo,
            'art_nombre' => $artNombre,
            'mensaje' => "Configuración de stock {$etiqueta} {$artCodigo} ({$artNombre}) actualizada exitosamente.",
        ];
    }

    /**
     * Activa (reactivar) o desactiva (eliminar lógico) una configuración individual o un grupo.
     */
    public function cambiarEstado(string $empCodigo, string $almActivo, array $datos): array
    {
        $empRecibido = trim((string) ($datos['emp_codigo'] ?? $empCodigo));
        $artCodigo = trim((string) ($datos['art_codigo'] ?? ''));
        $almCodigo = trim((string) ($datos['alm_codigo'] ?? $almActivo));
        $artNombre = trim((string) ($datos['art_nombre'] ?? ''));
        $idGrupoRaw = trim((string) ($datos['id_grupo'] ?? ''));
        $idGrupo = ($idGrupoRaw !== '' && ctype_digit($idGrupoRaw) && (int) $idGrupoRaw > 0) ? (int) $idGrupoRaw : 0;
        $esGrupo = ($idGrupo > 0);
        $accion = trim((string) ($datos['accion'] ?? 'eliminar'));

        if (
            $empRecibido === ''
            || $artCodigo === ''
            || $almCodigo === ''
            || strlen($empRecibido) > 3
            || strlen($almCodigo) > 3
            || !esAlmacenSoportado($almCodigo)
        ) {
            throw new RuntimeException('La identificación del registro no es válida.');
        }

        $esPorCategoria = esMonitoreoPorCategoria($almCodigo);
        if (!$esGrupo) {
            $maxLenCodigo = $esPorCategoria ? 3 : 30;
            if (strlen($artCodigo) > $maxLenCodigo) {
                throw new RuntimeException('La identificación del registro no es válida.');
            }
        } elseif (!$esPorCategoria) {
            throw new RuntimeException('Los grupos solo están disponibles para Materia Prima.');
        }

        $nuevoEstado = ($accion === 'reactivar') ? 1 : 0;

        if ($esGrupo) {
            $filasAfectadas = $this->repositorio->actualizarDisponibleGrupo(
                $empRecibido,
                $almCodigo,
                $idGrupo,
                $nuevoEstado
            );
            if ($filasAfectadas !== 1) {
                throw new RuntimeException('No se encontró el grupo que intentas modificar.');
            }
        } else {
            if ($accion === 'reactivar') {
                if ($esPorCategoria && !$this->repositorio->existeCategoria($artCodigo)) {
                    throw new RuntimeException(
                        "No se puede reactivar la alerta porque la categoría '{$artCodigo}' no existe en el catálogo maestro (mae_linea). Puede editarla para asignarle una categoría válida."
                    );
                }
                if (!$esPorCategoria && !$this->repositorio->existeArticulo($empRecibido, $artCodigo)) {
                    throw new RuntimeException(
                        "No se puede reactivar la alerta porque el artículo '{$artCodigo}' no existe en el catálogo maestro. Puede editarlo para asignarle un código válido."
                    );
                }
            }

            $filasAfectadas = $this->repositorio->actualizarDisponible(
                $empRecibido,
                $artCodigo,
                $almCodigo,
                $nuevoEstado
            );
            if ($filasAfectadas !== 1) {
                throw new RuntimeException('No se encontró el registro que intentas modificar.');
            }

            if ($artNombre === '' && $artCodigo !== '') {
                $artNombre = $esPorCategoria
                    ? $this->repositorio->obtenerNombreCategoria($artCodigo)
                    : $this->repositorio->obtenerNombreArticulo($empRecibido, $artCodigo);
            }
        }

        $detalleArticulo = $artNombre !== '' ? " ({$artNombre})" : '';
        $etiquetaObjeto = $esGrupo
            ? 'del grupo'
            : ($esPorCategoria ? 'de la categoría' : 'del artículo');

        return [
            'exito' => true,
            'accion' => $accion,
            'art_codigo' => $artCodigo,
            'art_nombre' => $artNombre,
            'mensaje' => ($accion === 'reactivar')
                ? "Configuración {$etiquetaObjeto} {$artCodigo}{$detalleArticulo} reactivada exitosamente."
                : "Configuración {$etiquetaObjeto} {$artCodigo}{$detalleArticulo} desactivada exitosamente.",
        ];
    }
}
