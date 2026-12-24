<?php
/**
 * A pasta com os documentos que um serviço pede; as folhas caem lá dentro quando aparece.
 *
 * @var array<string, mixed> $servico
 * @var bool $marcar
 * @var bool|null $completa mostra todos os documentos
 */
$folhas = ($completa ?? false) ? $servico['documentos_necessarios'] : array_slice($servico['documentos_necessarios'], 0, 4);
?>
<div class="pasta">
<?php if ($folhas !== []): ?>
  <ul class="pasta-folhas" aria-label="<?= e(t('servico.documentos')) ?>">
<?php foreach ($folhas as $folha): ?>
    <li><?= icone('file-text') ?><span><?= e($folha) ?></span></li>
<?php endforeach ?>
  </ul>
<?php endif ?>
  <div class="pasta-frente">
    <p class="pasta-tempo"><strong><?= (int) $servico['duracao_min'] ?></strong> <?= e(t('inicio.minutos_balcao')) ?></p>
<?php if ($folhas === []): ?>
    <p class="pasta-vazia"><?= e(t('catalogo.sem_documentos')) ?></p>
<?php endif ?>
<?php if ($marcar): ?>
    <a class="btn" href="<?= e(url('marcar') . '?servico=' . (int) $servico['id']) ?>"><?= e(t('nav.marcar')) ?><span class="sr-only">: <?= e($servico['nome']) ?></span><?= icone('arrow-right') ?></a>
<?php endif ?>
  </div>
</div>
