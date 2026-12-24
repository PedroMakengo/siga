<?php
/**
 * Reagendar e cancelar. A página tem de incluir o componente `cancelar-marcacao`.
 *
 * @var array<string, mixed> $m com pode_cancelar e pode_reagendar
 */
use App\Shared\Formatos;

$confirmada = $m['estado'] === 'CONFIRMADA';
$quando = Formatos::dia($m['data']) . ', ' . substr($m['hora'], 0, 5);
?>
<?php if ($confirmada): ?>
<div class="flex flex-wrap gap-2">
<?php if ($m['pode_reagendar']): ?>
  <?= componente('button', ['texto' => t('marcacao.reagendar'), 'href' => url('marcar') . "?reagendar={$m['id']}", 'variante' => 'outline']) ?>
<?php else: ?>
  <?= componente('button', ['texto' => t('marcacao.reagendar'), 'variante' => 'outline', 'atributos' => ['disabled' => true]]) ?>
<?php endif ?>
  <?= componente('button', ['texto' => t('marcacao.cancelar'), 'variante' => 'outline', 'atributos' => ['disabled' => !$m['pode_cancelar'], 'data-abrir' => 'cancelar-marcacao',
      'data-api' => "marcacoes/{$m['id']}/cancelar", 'data-titulo' => t('marcacao.cancelar_titulo', ['servico' => $m['servico'], 'quando' => $quando])]]) ?>
</div>
<?php if (!$m['pode_cancelar']): ?>
<p class="text-sm text-muted-foreground"><?= e(t('marcacao.contacte_posto')) ?><?= $m['posto_telefone'] === null ? '' : ' ' . e($m['posto_telefone']) ?></p>
<?php elseif (!$m['pode_reagendar']): ?>
<p class="text-sm text-muted-foreground"><?= e(t('marcacao.max_reagendamentos')) ?></p>
<?php endif ?>
<?php endif ?>
