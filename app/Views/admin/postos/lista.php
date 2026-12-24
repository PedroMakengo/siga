<?php
/**
 * @var App\Shared\Pagina $pagina
 * @var array<string, string> $filtros
 * @var array<string, int> $contas por estado, com os outros filtros
 * @var bool $global
 */
$provincias = require dirname(__DIR__, 4) . '/config/provincias.php';
$para = static fn (string $estado): string => url('admin/postos') . (($q = http_build_query(array_filter(['estado' => $estado] + $filtros, static fn (string $v): bool => $v !== ''))) === '' ? '' : "?{$q}");
$escondidos = static fn (array $nomes): string => implode('', array_map(static fn (string $n): string => $filtros[$n] === '' ? '' : '<input type="hidden" name="' . $n . '" value="' . e($filtros[$n]) . '">', $nomes));
$configuracao = require dirname(__DIR__, 4) . '/config/tipos.php';
$filtrar = $global || implode('', $filtros) !== '' || $contas[''] > 10;
?>
<?php if ($global): ?>
<div class="agenda-topo">
  <?= componente('separadores', ['etiqueta' => t('admin.postos'), 'activo' => 'admin/postos', 'itens' => ['admin/postos' => t('admin.postos'), 'admin/entidades' => t('entidade.titulo')]]) ?>
  <?= componente('button', ['texto' => t('posto.novo'), 'href' => url('admin/postos/novo'), 'icone' => 'plus', 'atributos' => ['class' => 'ml-auto']]) ?>
</div>
<?php endif ?>
<?php if ($filtrar): ?>
<div class="equipa-filtros">
  <form class="agenda-pesquisa" role="search">
    <?= $escondidos(['tipo', 'provincia', 'estado']) ?>
    <?= icone('search') ?>
    <input type="search" class="input" name="q" value="<?= e($filtros['q']) ?>" autocomplete="off" aria-label="<?= e(t('filtro.pesquisar')) ?>" placeholder="<?= e(t('posto.pesquisa_ajuda')) ?>">
  </form>
  <nav class="agenda-estados" aria-label="<?= e(t('admin.estado')) ?>">
<?php foreach (['' => 'posto.filtro_todos', 'activos' => 'posto.filtro_activos', 'inactivos' => 'posto.filtro_inactivos'] as $estado => $texto): ?>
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
    <select class="select" name="provincia" aria-label="<?= e(t('campo.provincia')) ?>">
<?php foreach (['' => t('metricas.todas_provincias')] + array_combine($provincias, $provincias) as $valor => $texto): ?>
      <option value="<?= e($valor) ?>"<?= $valor === $filtros['provincia'] ? ' selected' : '' ?>><?= e($texto) ?></option>
<?php endforeach ?>
    </select>
    <button type="submit" class="btn" data-variant="outline"><?= e(t('filtro.aplicar')) ?></button>
  </form>
</div>
<?php endif ?>
<section class="quadro<?= $filtrar ? ' mt-4' : '' ?>" aria-label="<?= e(t('admin.postos')) ?>">
<?php if ($pagina->linhas === []): ?>
  <p class="fila-vazia"><?= e(t('posto.nenhum')) ?></p>
<?php else: ?>
  <ul class="utentes-lista postos-lista">
<?php foreach ($pagina->linhas as $posto): ?>
    <li>
      <span class="relatorio-icone" title="<?= e(t("tipo.{$posto['tipo']}")) ?>"><?= icone($configuracao[$posto['tipo']]['icone']) ?></span>
      <p class="fila-quem"><a href="<?= e(url("admin/postos/{$posto['id']}")) ?>"><?= e($posto['nome']) ?></a><small><?= e(t("tipo.{$posto['tipo']}") . ' · ' . $posto['codigo']) ?></small></p>
      <p class="fila-quem equipa-lugar"><?= e("{$posto['municipio']}, {$posto['provincia']}") ?><small><?= e($posto['entidade']) ?></small></p>
<?php if ((int) $posto['activo'] !== 1): ?>
      <span class="badge text-aviso" data-variant="outline"><?= e(t('posto.inactivo')) ?></span>
<?php endif ?>
      <p class="utentes-faltas"><?= e(t('posto.n_servicos', ['n' => $posto['servicos']])) ?><br><?= e(t('posto.n_balcoes', ['n' => $posto['balcoes']])) ?></p>
      <?= icone('chevron-right') ?>
    </li>
<?php endforeach ?>
  </ul>
  <div class="mt-4"><?= componente('paginacao', ['pagina' => $pagina, 'caminho' => 'admin/postos', 'filtros' => $filtros]) ?></div>
<?php endif ?>
</section>
<script type="module" src="<?= e(asset('js/core/filtros.js')) ?>"></script>
