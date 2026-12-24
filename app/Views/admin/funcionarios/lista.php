<?php
/**
 * @var App\Shared\Pagina $pagina
 * @var array<string, string> $filtros
 * @var array<string, int> $contas activos e inactivos, com os outros filtros
 * @var array<int, string> $perfis
 * @var array<int, string> $postos
 */
$para = static fn (string $estado): string => url('admin/funcionarios') . (($q = http_build_query(array_filter(['estado' => $estado] + $filtros, static fn (string $v): bool => $v !== ''))) === '' ? '' : "?{$q}");
$escondidos = static function (array $nomes) use ($filtros): string {
    return implode('', array_map(static fn (string $n): string => $filtros[$n] === '' ? '' : '<input type="hidden" name="' . $n . '" value="' . e($filtros[$n]) . '">', $nomes));
};
$listas = ['perfil_id' => [t('funcionario.perfil'), ['' => t('funcionario.todos_perfis')] + $perfis]];
if (count($postos) > 1) {
    $listas['posto_id'] = [t('campo.posto'), ['' => t('metricas.todos_postos')] + $postos];
}
?>
<div class="agenda-topo">
  <form class="agenda-pesquisa" role="search">
    <?= $escondidos(['perfil_id', 'posto_id', 'estado']) ?>
    <?= icone('search') ?>
    <input type="search" class="input" name="q" value="<?= e($filtros['q']) ?>" autocomplete="off" aria-label="<?= e(t('filtro.pesquisar')) ?>" placeholder="<?= e(t('funcionario.pesquisa_ajuda')) ?>">
  </form>
  <?= componente('button', ['texto' => t('funcionario.novo'), 'icone' => 'plus', 'href' => url('admin/funcionarios/novo')]) ?>
</div>
<div class="equipa-filtros">
  <nav class="agenda-estados" aria-label="<?= e(t('admin.estado')) ?>">
<?php foreach (['' => 'activos', 'inactivos' => 'inactivos'] as $estado => $nome): ?>
    <a href="<?= e($para($estado)) ?>"<?= ($filtros['estado'] === 'inactivos') === ($estado === 'inactivos') ? ' aria-current="true"' : '' ?>><?= e(t("funcionario.{$nome}")) ?> <span><?= $contas[$nome] ?></span></a>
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
<section class="quadro mt-4" aria-label="<?= e(t('admin.funcionarios')) ?>">
<?php if ($pagina->linhas === []): ?>
  <p class="fila-vazia"><?= e(t('funcionario.nenhum')) ?></p>
<?php else: ?>
  <ul class="utentes-lista equipa-lista">
<?php foreach ($pagina->linhas as $f): ?>
    <li>
      <?= componente('iniciais', ['nome' => $f['nome']]) ?>
      <p class="fila-quem"><a href="<?= e(url("admin/funcionarios/{$f['id']}")) ?>"><?= e($f['nome']) ?></a><small><?= e($f['email']) ?></small></p>
      <p class="fila-quem equipa-lugar"><?= e($f['perfil']) ?><small><?= e($f['ambito'] === 'GLOBAL' ? t('metricas.todos_postos') : ($f['postos'] ?? '–')) ?></small></p>
<?php if ($f['balcao'] !== null): ?>
      <span class="badge text-sucesso" data-variant="outline"><?= e(t('funcionario.no_balcao', ['n' => $f['balcao']])) ?></span>
<?php elseif ((int) $f['activo'] === 1 && (int) $f['deve_mudar_senha'] === 1): ?>
      <span class="badge text-aviso" data-variant="outline"><?= e(t('funcionario.senha_provisoria')) ?></span>
<?php endif ?>
      <p class="utentes-faltas"><span class="sr-only"><?= e(t('utente.ultimo_login')) ?>: </span><?= e($f['ultimo_login_em'] === null ? t('funcionario.nunca_entrou') : date('d/m/Y', (int) strtotime($f['ultimo_login_em']))) ?></p>
      <?= icone('chevron-right') ?>
    </li>
<?php endforeach ?>
  </ul>
  <div class="mt-4"><?= componente('paginacao', ['pagina' => $pagina, 'caminho' => 'admin/funcionarios', 'filtros' => $filtros]) ?></div>
<?php endif ?>
</section>
<script type="module" src="<?= e(asset('js/core/filtros.js')) ?>"></script>
