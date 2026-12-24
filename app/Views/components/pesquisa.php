<?php
/**
 * Pesquisa do catálogo público.
 *
 * @var string $q
 * @var string $ajuda
 * @var string|null $extra outros campos, já em HTML
 * @var bool|null $resultados salta para #resultados ao pesquisar
 */
?>
<form class="pesquisa flex flex-wrap items-end gap-3"<?= ($resultados ?? false) ? ' action="#resultados"' : '' ?> role="search">
  <div class="min-w-0 flex-1 basis-60 sm:max-w-sm"><?= componente('campo', ['nome' => 'q', 'etiqueta' => t('filtro.pesquisar'), 'tipo' => 'search', 'valor' => $q, 'atributos' => ['placeholder' => $ajuda]]) ?></div>
  <?= $extra ?? '' ?>
  <?= componente('button', ['texto' => t('filtro.pesquisar'), 'variante' => 'outline', 'icone' => 'search', 'atributos' => ['type' => 'submit']]) ?>
</form>
