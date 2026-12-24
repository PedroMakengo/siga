<?php
/**
 * @var array<string, mixed> $posto
 * @var array<int, list<array{string, string}>> $horario
 */
?>
<div class="posto">
  <?= componente('posto-cabeca', compact('posto', 'separador', 'separadores', 'global', 'pronto')) ?>
  <form id="form-horario" class="quadro posto-form" data-api="admin/postos/<?= (int) $posto['id'] ?>/horarios" data-metodo="PUT" <?= $pronto === [] ? 'data-aviso="' . e(t('admin.guardado')) . '"' : 'data-recarregar' ?> data-horas="<?= e(t('horario.horas')) ?>" novalidate>
    <div class="posto-topo"><h2><?= e(t('horario.titulo')) ?> <small data-semana></small></h2><button type="button" class="btn" data-variant="outline" data-copiar><?= icone('copy') ?><?= e(t('horario.copiar')) ?></button></div>
    <?= componente('horario-semana', ['horario' => $horario]) ?>
    <div class="equipa-enviar"><?= componente('enviar', ['texto' => t('admin.guardar')]) ?></div>
  </form>
</div>
<script type="module" src="<?= e(asset('js/admin/horario.js')) ?>"></script>
