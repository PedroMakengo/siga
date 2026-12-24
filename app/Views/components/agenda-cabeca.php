<?php
/**
 * Vista, pesquisa, filtros e navegação da agenda (js/admin/agenda.js).
 *
 * @var string $vista dia | semana
 * @var string $titulo
 * @var array{posto: int, data: string, hoje: string, agora: string, servico: ?int, medico: ?int, estado: ?string, q: ?string} $f
 * @var array<int, string> $postos
 * @var array<int, string> $servicos
 * @var array<int, string> $medicos vazio se não houver, ou se quem está a ver for médico
 */
$semana = $vista === 'semana';
$permissoes = funcionario_actual()['permissoes'] ?? [];
$endereco = static fn (array $mais): string => 'admin/agenda?' . http_build_query(array_filter($mais + ['vista' => $semana ? 'semana' : null, 'posto_id' => $f['posto'], 'data' => $f['data'], 'servico_id' => $f['servico'], 'medico_id' => $f['medico'], 'estado' => $semana ? null : $f['estado']], static fn (mixed $v): bool => $v !== null));
$itens = [$endereco(['vista' => null]) => t('agenda.dia'), $endereco(['vista' => 'semana', 'estado' => null]) => t('agenda.semana')];
$mover = static fn (int $n): string => $endereco(['data' => date('Y-m-d', (int) strtotime("{$f['data']} " . sprintf('%+d', $semana ? 7 * $n : $n) . ' days'))]);
$seta = static fn (int $n, string $texto, string $icone): string => '<a class="btn" data-variant="outline" data-size="icon" href="' . e(url($mover($n))) . '" title="' . e(t($texto)) . '" aria-label="' . e(t($texto)) . '">' . icone($icone) . '</a>';
?>
<div class="agenda-topo">
  <?= componente('separadores', ['etiqueta' => t('admin.agenda'), 'activo' => $f['q'] === null ? array_keys($itens)[(int) $semana] : '', 'itens' => $itens]) ?>
  <form class="agenda-pesquisa" role="search">
    <input type="hidden" name="posto_id" value="<?= $f['posto'] ?>"><input type="hidden" name="data" value="<?= e($f['data']) ?>">
    <?= icone('search') ?>
    <input type="search" class="input" name="q" value="<?= e($f['q'] ?? '') ?>" minlength="3" autocomplete="off" aria-label="<?= e(t('agenda.pesquisa')) ?>" placeholder="<?= e(t('agenda.pesquisa_ajuda')) ?>">
  </form>
<?php if (in_array('marcacoes.criar_por_utente', $permissoes, true)): ?>
  <?= componente('button', ['texto' => t('nova.titulo'), 'icone' => 'plus', 'href' => url("admin/agenda/nova?posto_id={$f['posto']}")]) ?>
<?php endif ?>
</div>
<div class="agenda-navega">
<?php if ($f['q'] === null): ?>
  <div class="agenda-setas"><?= $seta(-1, $semana ? 'agenda.semana_anterior' : 'agenda.dia_anterior', 'chevron-left') ?><?= $seta(1, $semana ? 'agenda.semana_seguinte' : 'agenda.dia_seguinte', 'chevron-right') ?></div>
<?php endif ?>
  <h2><?= e($titulo) ?></h2>
<?php if ($f['q'] === null && $f['data'] !== $f['hoje']): ?>
  <a class="btn" data-variant="outline" data-size="sm" href="<?= e(url($endereco(['data' => $f['hoje']]))) ?>"><?= e(t('agenda.hoje')) ?></a>
<?php endif ?>
  <form class="agenda-filtros" data-filtros aria-label="<?= e(t('agenda.filtros')) ?>">
<?php foreach (['vista' => $semana ? 'semana' : null, 'estado' => $semana ? null : $f['estado'], 'q' => $f['q']] as $nome => $valor): if ($valor !== null): ?>
    <input type="hidden" name="<?= $nome ?>" value="<?= e($valor) ?>">
<?php endif; endforeach ?>
<?php if (count($postos) > 1): ?>
    <select class="select" name="posto_id" aria-label="<?= e(t('campo.posto')) ?>">
<?php foreach ($postos as $id => $nome): ?>
      <option value="<?= $id ?>"<?= $id === $f['posto'] ? ' selected' : '' ?>><?= e($nome) ?></option>
<?php endforeach ?>
    </select>
<?php else: ?>
    <input type="hidden" name="posto_id" value="<?= $f['posto'] ?>">
<?php endif ?>
    <select class="select" name="servico_id" aria-label="<?= e(t('metricas.servico')) ?>">
<?php foreach (['' => t('metricas.todos_servicos')] + $servicos as $id => $nome): ?>
      <option value="<?= e((string) $id) ?>"<?= $id === ($f['servico'] ?? '') ? ' selected' : '' ?>><?= e($nome) ?></option>
<?php endforeach ?>
    </select>
<?php if ($medicos !== []): ?>
    <select class="select" name="medico_id" aria-label="<?= e(t('medico.medico')) ?>">
<?php foreach (['' => t('medico.todos')] + $medicos as $id => $nome): ?>
      <option value="<?= e((string) $id) ?>"<?= $id === ($f['medico'] ?? '') ? ' selected' : '' ?>><?= e($nome) ?></option>
<?php endforeach ?>
    </select>
<?php endif ?>
    <input type="<?= $f['q'] === null ? 'date' : 'hidden' ?>" class="input" name="data" value="<?= e($f['data']) ?>" aria-label="<?= e(t('campo.data')) ?>">
    <button type="submit" class="btn" data-variant="outline"><?= e(t('filtro.aplicar')) ?></button>
<?php if (!$semana && $f['q'] === null && in_array('relatorios.exportar', $permissoes, true)): ?>
    <a class="btn" data-variant="outline" data-size="icon" href="<?= e(url('api/v1/admin/relatorios/agenda.pdf?' . http_build_query(['posto_id' => $f['posto'], 'data' => $f['data']]))) ?>" title="<?= e(t('agenda.pdf')) ?>" aria-label="<?= e(t('agenda.pdf')) ?>"><?= icone('download') ?></a>
<?php endif ?>
  </form>
</div>
