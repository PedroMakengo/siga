<?php
/**
 * Passo 3: o dia e a hora.
 *
 * @var array<string, mixed> $posto
 * @var array<string, mixed> $servico
 * @var list<array{id: int, nome: string, especialidade: ?string, fotografia: ?string}> $medicos
 * @var int|null $medico o que vem no endereço
 * @var array<string, mixed>|null $existente marcação que o utente já tem deste serviço
 */
use App\Shared\Formatos;
?>
<?php if ($existente !== null): ?>
<div class="quadro grid gap-3" role="note">
  <p class="flex gap-3"><?= icone('triangle-alert', 'mt-1 size-4 shrink-0 text-aviso') ?><span><?= e(t('marcar.ja_tem', ['servico' => $existente['servico'], 'data' => Formatos::dia($existente['data']), 'hora' => substr($existente['hora'], 0, 5), 'posto' => $existente['posto']])) ?></span></p>
  <?= componente('marcacao-accoes', ['m' => $existente]) ?>
</div>
<?php endif ?>
<section class="quadro passo">
  <p class="passo-escolhido"><strong><?= e($servico['nome']) ?></strong> <?= e($posto['nome']) ?></p>
  <?= componente('escolha-medico', ['medicos' => $medicos, 'escolhido' => $medico]) ?>
  <?= componente('calendario', ['posto' => (int) $posto['id'], 'servico' => (int) $servico['id'], 'periodos' => true]) ?>
  <p role="alert" class="text-destructive empty:hidden" data-falta="<?= e(t('marcar.falta_hora')) ?>"></p>
</section>
<?= componente('passo-botoes', ['anterior' => url('marcar') . "?posto={$posto['id']}&servico={$servico['id']}", 'reservar' => true]) ?>
<?= componente('cancelar-marcacao') ?>
