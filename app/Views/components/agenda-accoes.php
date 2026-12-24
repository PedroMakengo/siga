<?php
/**
 * @var array<string, mixed> $m marcação com id, codigo e data
 * @var array{checkin: bool, mudar: bool, comprovativo: bool} $accoes
 * @var int $posto
 */
$ligacao = static fn (string $texto, string $caminho, ?string $variante = 'outline'): string => componente('button', ['texto' => t($texto), 'href' => url($caminho), 'variante' => $variante, 'tamanho' => 'sm', 'atributos' => ['aria-label' => t($texto) . " {$m['codigo']}"]]);
?>
<div class="flex flex-wrap justify-end gap-2">
<?php if ($accoes['checkin']): ?>
  <?= $ligacao('agenda.checkin', "admin/recepcao?posto_id={$posto}&codigo={$m['codigo']}", null) ?>
<?php endif ?>
<?php if ($accoes['mudar']): ?>
  <?= $ligacao('agenda.reagendar', "admin/agenda/{$m['id']}/reagendar") ?>
  <?= componente('button', ['texto' => t('admin.cancelar'), 'variante' => 'outline', 'tamanho' => 'sm', 'atributos' => ['data-abrir' => 'form-cancelar', 'data-api' => "admin/agenda/{$m['id']}/cancelar", 'data-titulo' => t('agenda.cancelar_titulo', ['codigo' => $m['codigo']]), 'aria-label' => t('admin.cancelar') . " {$m['codigo']}"]]) ?>
<?php endif ?>
<?php if ($accoes['comprovativo']): ?>
  <a class="btn" data-variant="outline" data-size="icon-sm" target="_blank" href="<?= e(url("admin/agenda/{$m['id']}/comprovativo.pdf")) ?>" title="<?= e(t('agenda.comprovativo')) ?>" aria-label="<?= e(t('agenda.comprovativo') . " {$m['codigo']}") ?>"><?= icone('printer') ?></a>
<?php endif ?>
</div>
