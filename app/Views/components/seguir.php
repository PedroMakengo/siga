<?php
/**
 * Fim de um capítulo do site: a estrada leva à página seguinte.
 *
 * @var string $antes
 * @var string $titulo
 * @var string $href
 */
?>
<a class="seguir" href="<?= e($href) ?>" data-segue>
  <span class="contentor seguir-texto" data-surge>
    <span class="seguir-antes"><?= e($antes) ?></span>
    <span class="seguir-titulo"><?= e($titulo) ?>&nbsp;<?= icone('arrow-right') ?></span>
  </span>
  <span class="seguir-estrada" aria-hidden="true">
    <span class="seguir-posto"><?= componente('edificio', ['aberto' => true]) ?></span>
    <span class="seguir-carro" data-carro><?= componente('candongueiro') ?></span>
  </span>
</a>
