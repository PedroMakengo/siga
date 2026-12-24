<?php
/**
 * Caixa de selecção com etiqueta e erro.
 *
 * @var string $nome
 * @var string $html etiqueta já em HTML, porque pode ter ligações
 * @var bool|null $marcada
 * @var string|null $id quando há duas com o mesmo nome na página
 */
$id = 'campo-' . ($id ?? $nome);
?>
<div data-campo="<?= e($nome) ?>" class="text-sm">
  <label class="flex min-h-11 items-center gap-3" for="<?= e($id) ?>">
    <input type="checkbox" class="input" id="<?= e($id) ?>" name="<?= e($nome) ?>" aria-describedby="<?= e($id) ?>-erro"<?= ($marcada ?? false) ? ' checked' : '' ?>>
    <span><?= $html ?></span>
  </label>
  <div role="alert" id="<?= e($id) ?>-erro" data-erro class="text-destructive"></div>
</div>
