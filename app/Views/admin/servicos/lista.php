<?php
/**
 * @var App\Shared\Pagina $pagina
 * @var array<string, string> $filtros
 * @var array<string, int> $contas por estado, com os outros filtros
 * @var array<int, string> $categorias
 */
$para = static fn (string $estado): string => url('admin/servicos') . (($q = http_build_query(array_filter(['estado' => $estado] + $filtros, static fn (string $v): bool => $v !== ''))) === '' ? '' : "?{$q}");
$escondidos = static fn (array $nomes): string => implode('', array_map(static fn (string $n): string => $filtros[$n] === '' ? '' : '<input type="hidden" name="' . $n . '" value="' . e($filtros[$n]) . '">', $nomes));
$limite = static fn (int $n): string => $n === 0 ? t('servico.semana_livre') : t('servico.n_semana', ['n' => $n]);
?>
<div class="agenda-topo">
  <?= componente('separadores', ['etiqueta' => t('admin.servicos'), 'activo' => 'admin/servicos', 'itens' => ['admin/servicos' => t('admin.servicos'), 'admin/categorias' => t('categoria.titulo')]]) ?>
  <?= componente('button', ['texto' => t('servico.novo'), 'href' => url('admin/servicos/novo'), 'icone' => 'plus', 'atributos' => ['class' => 'ml-auto']]) ?>
</div>
<div class="equipa-filtros">
  <form class="agenda-pesquisa" role="search">
    <?= $escondidos(['tipo', 'categoria_id', 'estado']) ?>
    <?= icone('search') ?>
    <input type="search" class="input" name="q" value="<?= e($filtros['q']) ?>" autocomplete="off" aria-label="<?= e(t('filtro.pesquisar')) ?>" placeholder="<?= e(t('servico.pesquisa_ajuda')) ?>">
  </form>
  <nav class="agenda-estados" aria-label="<?= e(t('admin.estado')) ?>">
<?php foreach (['' => 'servico.filtro_todos', 'activos' => 'servico.filtro_activos', 'inactivos' => 'servico.filtro_inactivos'] as $estado => $texto): ?>
    <a href="<?= e($para($estado)) ?>"<?= $filtros['estado'] === $estado ? ' aria-current="true"' : '' ?>><?= e(t($texto)) ?> <span><?= $contas[$estado] ?></span></a>
<?php endforeach ?>
  </nav>
  <form class="agenda-filtros" data-filtros aria-label="<?= e(t('agenda.filtros')) ?>">
    <?= $escondidos(['q', 'estado']) ?>
    <select class="select" name="tipo" aria-label="<?= e(t('tipo.titulo')) ?>">
<?php foreach (['' => t('tipo.todos')] + array_combine(tipos(), array_map(static fn (string $n): string => t("tipo.{$n}"), tipos())) as $valor => $texto): ?>
      <option value="<?= e($valor) ?>"<?= $valor === $filtros['tipo'] ? ' selected' : '' ?>><?= e($texto) ?></option>
<?php endforeach ?>
    </select>
    <select class="select" name="categoria_id" aria-label="<?= e(t('campo.categoria_id')) ?>">
<?php foreach (['' => t('servico.todas_categorias')] + $categorias as $valor => $texto): ?>
      <option value="<?= e((string) $valor) ?>"<?= (string) $valor === $filtros['categoria_id'] ? ' selected' : '' ?>><?= e($texto) ?></option>
<?php endforeach ?>
    </select>
    <button type="submit" class="btn" data-variant="outline"><?= e(t('filtro.aplicar')) ?></button>
  </form>
</div>
<section class="quadro mt-4" aria-label="<?= e(t('admin.servicos')) ?>">
<?php if ($pagina->linhas === []): ?>
  <p class="fila-vazia"><?= e(t('servico.nenhum')) ?></p>
<?php else: ?>
  <ul class="utentes-lista postos-lista">
<?php foreach ($pagina->linhas as $servico): ?>
    <li>
      <span class="relatorio-icone servico-letra" title="<?= e(t('campo.letra_senha')) ?>"><?= e($servico['letra_senha']) ?></span>
      <p class="fila-quem"><a href="<?= e(url("admin/servicos/{$servico['id']}")) ?>"><?= e($servico['nome']) ?></a><small><?= e($servico['codigo']) ?></small></p>
      <p class="fila-quem equipa-lugar"><?= e(t("tipo.{$servico['tipo']}") . ': ' . $servico['categoria']) ?><small><?= e(t('servico.minutos', ['n' => $servico['duracao_min']]) . ' · ' . $limite((int) $servico['limite_semanal'])) ?></small></p>
<?php if ((int) $servico['activo'] !== 1): ?>
      <span class="badge text-aviso" data-variant="outline"><?= e(t('servico.inactivo')) ?></span>
<?php endif ?>
      <p class="utentes-faltas"><?= e(t('entidade.n_postos', ['n' => $servico['postos']])) ?></p>
      <?= icone('chevron-right') ?>
    </li>
<?php endforeach ?>
  </ul>
  <div class="mt-4"><?= componente('paginacao', ['pagina' => $pagina, 'caminho' => 'admin/servicos', 'filtros' => $filtros]) ?></div>
<?php endif ?>
</section>
<script type="module" src="<?= e(asset('js/core/filtros.js')) ?>"></script>
