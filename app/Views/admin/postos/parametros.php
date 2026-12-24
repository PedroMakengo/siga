<?php
/**
 * @var array<string, mixed> $posto
 * @var list<array<string, mixed>> $parametros
 */
?>
<div class="posto">
  <?= componente('posto-cabeca', compact('posto', 'separador', 'separadores', 'global', 'pronto')) ?>
  <section class="quadro posto-parametros">
    <h2><?= e(t('parametro.local_titulo')) ?></h2>
    <p class="equipa-nota"><?= e(t('parametro.local_ajuda')) ?></p>
    <?= componente('parametros', ['api' => "admin/postos/{$posto['id']}/parametros", 'parametros' => $parametros]) ?>
  </section>
</div>
