<?php /** Talão da senha, em papel de 80 mm. É preenchido por js/fila/talao.js. */ ?>
<div class="talao" id="talao">
  <p class="font-semibold" data-talao="posto"></p>
  <p data-talao="servico"></p>
  <p class="talao-numero" data-talao="numero"></p>
  <p data-prioritario><?= e(t('fila.prioritario')) ?></p>
  <p data-pede-prioridade><?= e(t('fila.pediu_prioridade')) ?></p>
  <p data-lugar data-primeira="<?= e(t('fila.primeira')) ?>" data-n="<?= e(t('fila.lugar')) ?>" data-n-tempo="<?= e(t('fila.lugar_tempo')) ?>"></p>
  <img alt="<?= e(t('fila.qr_acompanhar')) ?>" width="140" height="140">
  <p class="text-xs"><?= e(t('fila.acompanhe')) ?></p>
  <p class="text-xs" data-talao="emitida"></p>
</div>
