<?php
/**
 * Passo 2: só para ler.
 *
 * @var array<string, mixed> $posto
 * @var array<string, mixed> $servico
 */
$documentos = $servico['documentos_necessarios'];
$endereco = url('marcar') . "?posto={$posto['id']}&servico={$servico['id']}";
?>
<section class="quadro passo">
<?php if ($documentos === []): ?>
  <p><?= e(t('marcar.sem_documentos')) ?></p>
<?php else: ?>
  <h2><?= e(t('marcar.levar', ['servico' => $servico['nome']])) ?></h2>
  <ul class="levar-folhas">
<?php foreach ($documentos as $documento): ?>
    <li><?= icone('file-text') ?><span><?= e($documento) ?></span></li>
<?php endforeach ?>
  </ul>
<?php endif ?>
  <dl class="passo-factos">
    <div><dt><?= e(t('marcar.duracao')) ?></dt><dd><?= e(t('servico.minutos', ['n' => $servico['duracao_min']])) ?></dd></div>
<?php if ($servico['custo_indicativo'] !== null): ?>
    <div><dt><?= e(t('marcar.custo')) ?></dt><dd><?= e(number_format((float) $servico['custo_indicativo'], 2, ',', ' ')) ?> Kz</dd></div>
<?php endif ?>
<?php if ((int) $servico['idade_minima'] > 0): ?>
    <div><dt><?= e(t('marcar.idade')) ?></dt><dd><?= e(t('marcar.anos', ['n' => (int) $servico['idade_minima']])) ?></dd></div>
<?php endif ?>
  </dl>
</section>
<?= componente('passo-botoes', ['anterior' => "{$endereco}&passo=1", 'seguinte' => "{$endereco}&passo=3"]) ?>
