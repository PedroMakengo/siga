<?php
/**
 * Com que médico (RF-74). Fica antes do calendário, que muda com a escolha (marcar/calendario.js).
 *
 * @var list<array{id: int, nome: string, especialidade: ?string, fotografia: ?string}> $medicos
 * @var int|null $escolhido
 */
$escolhido ??= null;
$ids = array_column($medicos, 'id');
$escolhido = count($ids) === 1 ? $ids[0] : (in_array($escolhido, $ids, true) ? $escolhido : null);
?>
<?php if ($medicos !== []): ?>
<fieldset class="medicos" data-medicos>
  <legend><?= e(t('medico.escolher')) ?></legend>
  <div>
<?php if (count($medicos) > 1): ?>
    <label><input type="radio" name="medico" value=""<?= $escolhido === null ? ' checked' : '' ?>><span class="conta-iniciais"><?= icone('users') ?></span><span><strong><?= e(t('medico.primeiro')) ?></strong><small><?= e(t('medico.primeiro_texto')) ?></small></span></label>
<?php endif ?>
<?php foreach ($medicos as $m): ?>
    <label><input type="radio" name="medico" value="<?= $m['id'] ?>" data-nome="<?= e($m['nome']) ?>"<?= $m['id'] === $escolhido ? ' checked' : '' ?>><?= componente('retrato', ['nome' => $m['nome'], 'fotografia' => $m['fotografia']]) ?><span><strong><?= e($m['nome']) ?></strong><?php if ($m['especialidade'] !== null): ?><small><?= e($m['especialidade']) ?></small><?php endif ?></span></label>
<?php endforeach ?>
  </div>
</fieldset>
<?php endif ?>
