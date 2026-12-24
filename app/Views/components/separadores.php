<?php
/**
 * Navegação entre páginas do mesmo módulo.
 *
 * @var array<string, string> $itens url => texto
 * @var string $activo url da página aberta
 * @var string $etiqueta
 */
?>
<div class="overflow-x-auto">
  <nav class="tabs" aria-label="<?= e($etiqueta) ?>">
<?php foreach ($itens as $caminho => $texto): ?>
    <a href="<?= e(url($caminho)) ?>"<?= $caminho === $activo ? ' aria-current="page"' : '' ?>><?= e($texto) ?></a>
<?php endforeach ?>
  </nav>
</div>
