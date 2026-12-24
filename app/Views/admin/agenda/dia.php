<?php
/**
 * As marcações de um dia por ordem de hora, ou os resultados de uma pesquisa em todos os dias.
 *
 * @var array{posto: int, data: string, hoje: string, agora: string, servico: ?int, medico: ?int, estado: ?string, q: ?string} $f
 * @var array<int, string> $postos
 * @var array<int, string> $servicos
 * @var array<int, string> $medicos
 * @var App\Shared\Pagina $pagina
 * @var array<string, int> $resumo
 * @var array<string, int> $dias dia => quantas marcações, de segunda a domingo
 */
use App\Modules\Marcacao\Services\AgendaService;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Formatos;

$pesquisa = $f['q'] !== null;
$filtros = array_map(strval(...), ['posto_id' => $f['posto'], 'data' => $f['data'], 'servico_id' => $f['servico'], 'medico_id' => $f['medico'], 'estado' => $f['estado'], 'q' => $f['q']]);
$para = static fn (array $mais): string => url('admin/agenda?' . http_build_query(array_filter($mais + ['posto_id' => $f['posto'], 'data' => $f['data'], 'servico_id' => $f['servico'], 'medico_id' => $f['medico'], 'estado' => $f['estado']], static fn (mixed $v): bool => $v !== null)));
$algumaMuda = false;
// A linha das horas só faz sentido no dia de hoje e entre duas marcações desta página.
$falta = !$pesquisa && $f['data'] === $f['hoje'] && $pagina->actual === 1;
$ultima = '';
?>
<?= componente('agenda-cabeca', ['vista' => 'dia', 'titulo' => $pesquisa ? t('agenda.resultados', ['q' => $f['q']]) : Formatos::dia($f['data'])] + compact('f', 'postos', 'servicos', 'medicos')) ?>
<?php if ($pesquisa): ?>
<p class="mt-1 text-sm text-muted-foreground"><?= e(t('agenda.em_todos_os_dias')) ?></p>
<?php else: ?>
<nav class="agenda-dias" aria-label="<?= e(t('agenda.semana')) ?>">
<?php foreach ($dias as $d => $n): $texto = t('agenda.n_marcacoes', ['n' => $n]); $semana = date('N', (int) strtotime($d)); ?>
  <a href="<?= e($para(['data' => $d, 'estado' => null])) ?>"<?= $d === $f['data'] ? ' aria-current="date"' : '' ?><?= $d === $f['hoje'] ? ' data-hoje' : '' ?> aria-label="<?= e(Formatos::dia($d) . ', ' . $texto) ?>"><span><?= e(mb_substr(t("dia.{$semana}"), 0, 3)) ?></span><strong><?= date('j', (int) strtotime($d)) ?></strong><small><?= $n === 0 ? '–' : $n ?></small></a>
<?php endforeach ?>
</nav>
<?php endif ?>
<section class="quadro mt-4" aria-label="<?= e(t('agenda.marcacoes')) ?>">
<?php if (count($resumo) > 1 || $f['estado'] !== null): ?>
  <nav class="agenda-estados" aria-label="<?= e(t('admin.estado')) ?>">
    <a href="<?= e($para(['estado' => null])) ?>"<?= $f['estado'] === null ? ' aria-current="true"' : '' ?>><?= e(t('filtro.todos')) ?> <span><?= array_sum($resumo) ?></span></a>
<?php foreach ($resumo + ($f['estado'] === null ? [] : [$f['estado'] => 0]) as $estado => $n): ?>
    <a href="<?= e($para(['estado' => $estado])) ?>"<?= $f['estado'] === $estado ? ' aria-current="true"' : '' ?>><?= e(t("estado.{$estado}")) ?> <span><?= $n ?></span></a>
<?php endforeach ?>
  </nav>
<?php endif ?>
<?php if ($pagina->linhas === []): ?>
  <p class="fila-vazia"><?= e(t($pesquisa ? 'agenda.nada_encontrado' : ($f['estado'] === null && $f['servico'] === null && $f['medico'] === null ? 'agenda.vazia' : 'agenda.vazia_filtros'))) ?></p>
<?php else: ?>
  <ol class="agenda-lista">
<?php foreach ($pagina->linhas as $i => $m):
    $accoes = AgendaService::accoes($m, $f['hoje'], funcionario_actual() ?? []);
    $algumaMuda = $algumaMuda || $accoes['mudar'];
    $hora = substr($m['hora'], 0, 5);
    $passou = $falta && $hora > $f['agora'];
    if ($passou): $falta = false; if ($i > 0): $ultima = ''; ?>
    <li class="agenda-agora"><span><?= e(t('agenda.agora', ['hora' => $f['agora']])) ?></span></li>
<?php endif; endif ?>
    <li<?= $m['estado'] === 'CANCELADA' ? ' data-cancelada' : '' ?>>
      <p class="agenda-hora<?= !$pesquisa && $hora === $ultima ? ' sr-only' : '' ?>"><?php if ($pesquisa): ?><small><?= date('d/m/Y', (int) strtotime($m['data'])) ?></small> <?php endif ?><?= e($hora) ?></p>
      <p class="fila-quem"><a href="<?= e(url("admin/agenda/{$m['id']}")) ?>"><?= e($m['nome']) ?></a><small><?= e(Formatos::consulta($m)) ?></small><small class="agenda-codigo"><?= e($m['codigo']) ?><span><?= e(Formatos::documentoOculto((string) $m['documento'])) ?></span></small></p>
      <?= componente('estado-marcacao', ['estado' => EstadoMarcacao::from($m['estado'])]) ?>
      <div class="agenda-accoes">
<?php if ($accoes['checkin']): ?>
        <a class="btn" data-size="sm" href="<?= e(url("admin/recepcao?posto_id={$f['posto']}&codigo={$m['codigo']}")) ?>" aria-label="<?= e(t('agenda.checkin') . " {$m['codigo']}") ?>"><?= e(t('agenda.checkin')) ?></a>
<?php endif ?>
<?php if ($accoes['mudar'] || $accoes['comprovativo']): ?>
        <button type="button" class="btn" data-variant="ghost" data-size="icon-sm" popovertarget="menu-<?= $m['id'] ?>" aria-label="<?= e(t('agenda.mais', ['codigo' => $m['codigo']])) ?>"><?= icone('ellipsis-vertical') ?></button>
        <div id="menu-<?= $m['id'] ?>" class="agenda-menu" popover>
<?php if ($accoes['mudar']): ?>
          <a href="<?= e(url("admin/agenda/{$m['id']}/reagendar")) ?>"><?= icone('calendar-days') ?><?= e(t('agenda.reagendar')) ?></a>
<?php endif ?>
          <a target="_blank" href="<?= e(url("admin/agenda/{$m['id']}/comprovativo.pdf")) ?>"><?= icone('printer') ?><?= e(t('agenda.comprovativo')) ?></a>
<?php if ($accoes['mudar']): ?>
          <button type="button" data-perigo data-abrir="form-cancelar" data-api="admin/agenda/<?= $m['id'] ?>/cancelar" data-titulo="<?= e(t('agenda.cancelar_titulo', ['codigo' => $m['codigo']])) ?>"><?= icone('calendar-x') ?><?= e(t('agenda.cancelar')) ?></button>
<?php endif ?>
        </div>
<?php endif ?>
      </div>
    </li>
<?php $ultima = $hora; endforeach ?>
  </ol>
  <?= $pesquisa || $pagina->ultima() > 1 ? '<div class="mt-4">' . componente('paginacao', ['pagina' => $pagina, 'caminho' => 'admin/agenda', 'filtros' => $filtros]) . '</div>' : '' ?>
<?php endif ?>
</section>
<?= $algumaMuda ? componente('cancelar-no-posto') : '' ?>
<script type="module" src="<?= e(asset('js/admin/agenda.js')) ?>"></script>
