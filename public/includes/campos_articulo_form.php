<?php

declare(strict_types=1);

/**
 * Campos comunes y botones de acción para crear.php y editar.php.
 *
 * Variables esperadas:
 * - string $categoria
 * - string $famNombre
 * - string $tfaNombre
 * - string $stockMinimo
 * - int    $disponible
 * - string $textoBotonGuardar
 * Variables opcionales:
 * - string   $unidadMedida
 * - string   $placeholderStockMinimo
 * - bool     $ocultarClasificacion
 * - bool     $mostrarSelectorGrupo
 * - array    $listaGrupos
 * - int|null $idGrupo
 */
$unidadMedida = $unidadMedida ?? '';
$placeholderStockMinimo = $placeholderStockMinimo ?? '';
$ocultarClasificacion = $ocultarClasificacion ?? false;
$mostrarSelectorGrupo = $mostrarSelectorGrupo ?? false;
$mostrarSelectorArticulosCategoria = $mostrarSelectorArticulosCategoria ?? $mostrarSelectorGrupo;
$listaGrupos = $listaGrupos ?? [];
$idGrupo = $idGrupo ?? null;
?>
<?php if ($mostrarSelectorArticulosCategoria): ?>
<!-- Selección de artículos a contar dentro de la categoría (solo Materia Prima) -->
<div class="campo" id="bloque-articulos-categoria" style="display: none;">
    <input type="hidden" id="articulos_seleccion_enviada" name="articulos_seleccion_enviada" value="0">
    <input type="hidden" id="articulos_seleccion_json" name="articulos_seleccion_json" value="[]">
    <div class="form-articulos-header">
        <label for="filtro-articulos-cat-form">Artículos a contar en esta categoría</label>
        <div class="form-articulos-acciones">
            <button type="button" id="btn-form-arts-todos" class="btn-art-estado btn-art-excluir">Todos</button>
            <button type="button" id="btn-form-arts-ninguno" class="btn-art-estado btn-art-excluir">Ninguno</button>
        </div>
    </div>
    <div id="form-articulos-resumen" class="form-articulos-resumen"></div>
    <input
        type="search"
        id="filtro-articulos-cat-form"
        class="form-articulos-buscador"
        placeholder="Filtrar artículo por código o nombre..."
        autocomplete="off"
    >
    <div id="lista-articulos-cat-form" class="form-articulos-lista"></div>
</div>
<?php endif; ?>

<?php if ($mostrarSelectorGrupo): ?>
<!-- Grupo (solo Materia Prima) -->
<div class="campo">
    <label for="id_grupo">Grupo (opcional)</label>
    <select id="id_grupo" name="id_grupo">
        <option value="">No aplica</option>
        <?php foreach ($listaGrupos as $grpOpt): ?>
            <option
                value="<?= (int) $grpOpt['id_grupo'] ?>"
                data-stock-minimo="<?= h(normalizarStock($grpOpt['stock_minimo'] ?? 0)) ?>"
                <?= $idGrupo === (int) $grpOpt['id_grupo'] ? 'selected' : '' ?>
            >
                <?= h($grpOpt['nombre']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <small id="aviso-stock-grupo" class="campo-ayuda-grupo" style="display:none;">
        El stock mínimo se controla directamente desde el grupo seleccionado.
    </small>
</div>
<?php endif; ?>

<?php if (!$ocultarClasificacion): ?>
<!-- Categoría -->
<div class="campo">
    <label for="art_categoria">Categoría</label>
    <input
        type="text"
        id="art_categoria"
        name="categoria"
        value="<?= h($categoria) ?>"
        autocomplete="off"
        readonly
        placeholder="-"
    >
</div>

<!-- Familia -->
<div class="campo">
    <label for="art_familia">Familia</label>
    <input
        type="text"
        id="art_familia"
        name="fam_nombre"
        value="<?= h($famNombre) ?>"
        autocomplete="off"
        readonly
        placeholder="-"
    >
</div>

<!-- Tipo familia -->
<div class="campo">
    <label for="art_tipo_familia">Tipo familia</label>
    <input
        type="text"
        id="art_tipo_familia"
        name="tfa_nombre"
        value="<?= h($tfaNombre) ?>"
        autocomplete="off"
        readonly
        placeholder="-"
    >
</div>
<?php endif; ?>

<!-- Stock mínimo -->
<div class="campo">
    <label for="stock_minimo">Stock mínimo</label>
    <div class="campo-con-sufijo">
        <?php
        $stockMinimoVista = $stockMinimo !== ''
            ? number_format((float) str_replace(',', '', $stockMinimo), 0, '.', ',')
            : '';
        ?>
        <input
            type="text"
            inputmode="numeric"
            id="stock_minimo"
            name="stock_minimo"
            maxlength="11"
            autocomplete="off"
            required
            <?= $placeholderStockMinimo !== '' ? 'placeholder="' . h($placeholderStockMinimo) . '"' : '' ?>
            value="<?= h($stockMinimoVista) ?>"
        >
        <span id="sufijo-unidad-minimo" class="sufijo-unidad"><?= h($unidadMedida) ?></span>
    </div>
</div>

<!-- Disponibilidad -->
<div class="campo">
    <label for="disponible">Disponibilidad</label>
    <select id="disponible" name="disponible">
        <option value="1" <?= $disponible === 1 ? 'selected' : '' ?>>Activo</option>
        <option value="0" <?= $disponible === 0 ? 'selected' : '' ?>>Inactivo</option>
    </select>
</div>

<div class="acciones">
    <button type="submit" class="btn btn-primario">
        <?= h($textoBotonGuardar) ?>
    </button>
    <a href="<?= h(urlPublic('index.php')) ?>" class="btn btn-secundario">
        Cancelar
    </a>
</div>
