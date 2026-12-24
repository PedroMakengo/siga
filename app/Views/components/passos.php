<?php
/**
 * Passos da marcação: a estrada que o candongueiro percorre. Verde é feito, azul é o passo actual.
 *
 * @var int $numero 1 a 4, ou 5 quando a marcação está feita
 */
$feitos = $numero > 4;
$proximo = $numero + 1;
?>
<div class="passos" data-numero="<?= $numero ?>">
<?php if (!$feitos): ?>
  <div class="passos-topo">
    <div>
      <h1 class="conta-titulo" tabindex="-1"><?= e(t("marcar.passo{$numero}")) ?></h1>
      <p><?= e($numero === 4 ? t('marcar.ultimo') : t('marcar.proximo', ['passo' => t("marcar.passo{$proximo}")])) ?></p>
    </div>
    <p class="passos-conta"><span aria-hidden="true"><strong><?= $numero ?></strong>/4</span><span class="sr-only"><?= e(t('marcar.conta', ['n' => $numero])) ?></span></p>
  </div>
<?php else: ?>
  <p class="sr-only"><?= e(t('marcar.feitos')) ?></p>
<?php endif ?>
  <div class="passos-estrada" aria-hidden="true">
    <div class="passos-carro"><?= componente('candongueiro') ?></div>
    <div class="passos-barra"><?php for ($i = 1; $i <= 4; $i++): ?><span<?= $i < $numero ? ' data-feito' : ($i === $numero ? ' data-actual' : '') ?>></span><?php endfor ?></div>
  </div>
</div>
