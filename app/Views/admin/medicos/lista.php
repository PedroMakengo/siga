<?php
/**
 * @var App\Shared\Pagina $pagina
 * @var array<string, string> $filtros
 * @var array{activos: int, inactivos: int} $contas
 * @var array<int, string> $servicos consultas que se marcam com médico
 * @var array<int, string> $postos
 */
$para = static fn (string $estado): string => url('admin/medicos') . (($q = http_build_query(array_filter(['estado' => $estado] + $filtros, static fn (string $v): bool => $v !== ''))) === '' ? '' : "?{$q}");
$escondidos = static fn (array $nomes): string => implode('', array_map(static fn (string $n): string => $filtros[$n] === '' ? '' : '<input type="hidden" name="' . $n . '" value="' . e($filtros[$n]) . '">', $nomes));
$listas = ['servico_id' => [t('metricas.servico'), ['' => t('metricas.todos_servicos')] + $servicos]];
if (count($postos) > 1) {
    $listas['posto_id'] = [t('campo.posto'), ['' => t('metricas.todos_postos')] + $postos];
}
$limpo = implode('', $filtros) === '';
?>
<div class="agenda-topo">
  <form class="agenda-pesquisa" role="search">
    <?= $escondidos(['servico_id', 'posto_id', 'estado']) ?>
    <?= icone('search') ?>
    <input type="search" class="input" name="q" value="<?= e($filtros['q']) ?>" autocomplete="off" aria-label="<?= e(t('filtro.pesquisar')) ?>" placeholder="<?= e(t('medico.pesquisa_ajuda')) ?>">
  </form>
  <?= componente('button', ['texto' => t('medico.novo'), 'icone' => 'plus', 'href' => url('admin/medicos/novo')]) ?>
</div>
<div class="equipa-filtros">
  <nav class="agenda-estados" aria-label="<?= e(t('admin.estado')) ?>">
<?php foreach (['' => 'activos', 'inactivos' => 'inactivos'] as $estado => $nome): ?>
    <a href="<?= e($para($estado)) ?>"<?= ($filtros['estado'] === 'inactivos') === ($estado === 'inactivos') ? ' aria-current="true"' : '' ?>><?= e(t("medico.{$nome}")) ?> <span><?= $contas[$nome] ?></span></a>
<?php endforeach ?>
  </nav>
  <form class="agenda-filtros" data-filtros aria-label="<?= e(t('agenda.filtros')) ?>">
    <?= $escondidos(['q', 'estado']) ?>
<?php foreach ($listas as $nome => [$etiqueta, $opcoes]): ?>
    <select class="select" name="<?= $nome ?>" aria-label="<?= e($etiqueta) ?>">
<?php foreach ($opcoes as $valor => $texto): ?>
      <option value="<?= e((string) $valor) ?>"<?= (string) $valor === $filtros[$nome] ? ' selected' : '' ?>><?= e($texto) ?></option>
<?php endforeach ?>
    </select>
<?php endforeach ?>
    <button type="submit" class="btn" data-variant="outline"><?= e(t('filtro.aplicar')) ?></button>
  </form>
</div>
<section class="quadro mt-4" aria-label="<?= e(t('admin.medicos')) ?>">
<?php if ($pagina->linhas === []): ?>
  <p class="fila-vazia"><?= e(t($limpo ? 'medico.nenhum' : 'medico.nenhum_filtros')) ?></p>
<?php else: ?>
  <ul class="utentes-lista equipa-lista medicos-lista">
<?php foreach ($pagina->linhas as $m): ?>
    <li>
      <?= componente('retrato', ['nome' => $m['nome'], 'fotografia' => $m['fotografia']]) ?>
      <p class="fila-quem"><a href="<?= e(url("admin/medicos/{$m['id']}")) ?>"><?= e($m['nome']) ?></a><small><?= e($m['especialidade'] ?? '–') ?></small></p>
      <p class="fila-quem equipa-lugar"><?= e($m['postos'] ?? '–') ?><small><?= e($m['servicos'] ?? '–') ?></small></p>
<?php if ((int) $m['activo'] === 1 && $m['postos'] === null): ?>
      <span class="badge text-aviso" data-variant="outline"><?= e(t('medico.sem_horario')) ?></span>
<?php endif ?>
      <?= icone('chevron-right') ?>
    </li>
<?php endforeach ?>
  </ul>
  <div class="mt-4"><?= componente('paginacao', ['pagina' => $pagina, 'caminho' => 'admin/medicos', 'filtros' => $filtros]) ?></div>
<?php endif ?>
</section>
<script type="module" src="<?= e(asset('js/core/filtros.js')) ?>"></script>
