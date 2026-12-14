<?php
/**
 * Panel de métricas y resumen general para el almacén activo.
 * Espera la variable $totales con las claves: total, disponibles, no_disponibles,
 * con_stock, sin_stock, correo_enviado, correo_no_enviado, no_encontrados.
 */
?>
<section class="resumen" aria-label="Resumen de configuraciones">
    <div class="resumen-grupo resumen-total">
        <span class="resumen-grupo-titulo">Total registros</span>
        <div class="resumen-total-valor">
            <strong id="resumen-total-count"><?= (int) $totales['total'] ?></strong>
        </div>
    </div>

    <div class="resumen-grupo">
        <span class="resumen-grupo-titulo">Disponibilidad</span>
        <div class="resumen-items">
            <div class="resumen-item">
                <span>Disponibles</span>
                <strong id="resumen-disp-count"><?= (int) $totales['disponibles'] ?></strong>
            </div>
            <div class="resumen-item">
                <span>No disponibles</span>
                <strong id="resumen-nodisp-count"><?= (int) $totales['no_disponibles'] ?></strong>
            </div>
        </div>
    </div>

    <div class="resumen-grupo">
        <span class="resumen-grupo-titulo">Stock</span>
        <div class="resumen-items">
            <div class="resumen-item resumen-item-ok">
                <span>Con stock</span>
                <strong id="resumen-constock-count"><?= (int) $totales['con_stock'] ?></strong>
            </div>
            <div class="resumen-item resumen-item-peligro">
                <span>Sin stock</span>
                <strong id="resumen-sinstock-count"><?= (int) $totales['sin_stock'] ?></strong>
            </div>
        </div>
    </div>

    <div class="resumen-grupo">
        <span class="resumen-grupo-titulo">Correo</span>
        <div class="resumen-items">
            <div class="resumen-item">
                <span>Enviados</span>
                <strong id="resumen-correo-count"><?= (int) $totales['correo_enviado'] ?></strong>
            </div>
        </div>
    </div>

    <div class="resumen-grupo resumen-grupo-alerta" id="resumen-grupo-catalogo" style="<?= (int) $totales['no_encontrados'] > 0 ? '' : 'display: none;' ?>">
        <span class="resumen-grupo-titulo">Catálogo</span>
        <div class="resumen-items">
            <div class="resumen-item resumen-item-peligro">
                <span>No encontrados</span>
                <strong id="resumen-noencontrados-count"><?= (int) $totales['no_encontrados'] ?></strong>
            </div>
        </div>
    </div>

    <?php if (!empty($esPorCategoria)): ?>
        <?php $totalPendResumen = (int) ($pendientesInfo['total'] ?? 0); ?>
        <div class="resumen-grupo resumen-grupo-alerta resumen-grupo-clicable" id="resumen-grupo-pendientes" style="<?= $totalPendResumen > 0 ? '' : 'display: none;' ?>" title="Ver detalle informativo de artículos nuevos por revisar">
            <span class="resumen-grupo-titulo">Artículos nuevos</span>
            <div class="resumen-items">
                <div class="resumen-item resumen-item-alerta">
                    <span>Por revisar</span>
                    <strong id="resumen-pendientes-count"><?= $totalPendResumen ?></strong>
                </div>
            </div>
        </div>
    <?php endif; ?>
</section>

