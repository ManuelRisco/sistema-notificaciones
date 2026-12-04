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
$listaGrupos = $listaGrupos ?? [];
$idGrupo = $idGrupo ?? null;
?>
<?php if ($mostrarSelectorGrupo): ?>
<!-- Grupo (solo Materia Prima) -->
<div class="campo">
    <label for="id_grupo">Grupo (opcional)</label>
    <select id="id_grupo" name="id_grupo">
        <option value="">Sin grupo (evaluación individual)</option>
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
        placeholder="—"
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
        placeholder="—"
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
        placeholder="—"
    >
</div>
<?php endif; ?>

<!-- Stock mínimo -->
<div class="campo">
    <label for="stock_minimo">Stock mínimo</label>
    <div class="campo-con-sufijo">
        <input
            type="number"
            id="stock_minimo"
            name="stock_minimo"
            min="0"
            max="999999999.99999"
            step="0.00001"
            required
            <?= $placeholderStockMinimo !== '' ? 'placeholder="' . h($placeholderStockMinimo) . '"' : '' ?>
            value="<?= h($stockMinimo) ?>"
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
    <a href="index.php" class="btn btn-secundario">
        Cancelar
    </a>
</div>
