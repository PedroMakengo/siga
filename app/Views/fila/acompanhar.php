<?php
/**
 * @var string $token
 * @var array<string, mixed> $senha
 */
?>
<div class="contentor max-w-md space-y-6 py-10 text-center sm:py-16" id="acompanhar" data-token="<?= e($token) ?>">
  <div>
    <h1 class="text-muted-foreground"><?= e(t('senha.titulo')) ?></h1>
    <p class="titulo text-8xl tabular-nums" data-numero></p>
    <?php if ($senha['servico'] !== null): ?><p class="mt-2" data-servico></p><?php endif ?>
    <p class="text-sm text-muted-foreground" data-posto></p>
  </div>
  <div class="rounded-2xl bg-primary p-8 text-primary-foreground" aria-live="polite" aria-atomic="true">
    <p class="text-2xl font-semibold" data-situacao></p>
    <p class="mt-1" data-detalhe></p>
  </div>
  <p class="text-sm text-muted-foreground"><?= e(t('senha.nota')) ?></p>
  <p class="text-sm text-aviso" data-sem-ligacao role="status" hidden><?= e(t('fila.sem_ligacao')) ?></p>
</div>
<?= componente('senha-dados', ['senha' => $senha]) ?>
