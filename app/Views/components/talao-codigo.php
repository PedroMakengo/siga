<?php
/**
 * O talão com o código QR que se mostra na recepção.
 *
 * @var array<string, mixed> $m
 * @var string $qr
 */
?>
<div class="talao-codigo">
  <img src="<?= e($qr) ?>" alt="<?= e(t('marcacao.qr')) ?>" width="240" height="240">
  <div class="talao-corte">
    <p><?= e(t('marcacao.codigo')) ?></p>
    <p class="talao-letras"><?= e($m['codigo']) ?></p>
    <p><?= e(t('marcacao.mostre')) ?></p>
  </div>
</div>
