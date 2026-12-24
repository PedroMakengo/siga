<?php
/**
 * @var App\Shared\Pagina|null $pagina null antes de pesquisar ou filtrar
 * @var array<string, string> $filtros
 * @var array<string, int> $contas quantas há em cada filtro
 */
use App\Shared\Formatos;

$estados = ['' => t('utente.filtro_todos'), 'suspensos' => t('utente.filtro_suspensos'), 'bloqueados' => t('utente.filtro_bloqueados')];
$para = static fn (string $estado): string => url('admin/utentes') . (($q = http_build_query(array_filter(['q' => $filtros['q'], 'estado' => $estado], static fn (string $v): bool => $v !== ''))) === '' ? '' : "?{$q}");
?>
<div class="utentes-topo">
  <form class="agenda-pesquisa" role="search">
<?php if ($filtros['estado'] !== ''): ?>
    <input type="hidden" name="estado" value="<?= e($filtros['estado']) ?>">
<?php endif ?>
    <?= icone('search') ?>
    <input type="search" class="input" name="q" value="<?= e($filtros['q']) ?>" minlength="3" autocomplete="off" aria-label="<?= e(t('filtro.pesquisar')) ?>" placeholder="<?= e(t('utente.pesquisa_ajuda')) ?>"<?= $pagina === null ? ' autofocus' : '' ?>>
  </form>
  <nav class="agenda-estados" aria-label="<?= e(t('admin.estado')) ?>">
<?php foreach ($estados as $estado => $texto): ?>
    <a href="<?= e($para($estado)) ?>"<?= $filtros['estado'] === $estado ? ' aria-current="true"' : '' ?>><?= e($texto) ?><?php if (isset($contas[$estado])): ?> <span><?= $contas[$estado] ?></span><?php endif ?></a>
<?php endforeach ?>
  </nav>
</div>
<section class="quadro mt-4" aria-label="<?= e(t('admin.utentes')) ?>">
<?php if ($pagina === null): ?>
  <p class="fila-vazia"><?= e(t('utente.comece')) ?></p>
<?php elseif ($pagina->linhas === []): ?>
  <p class="fila-vazia"><?= e(t('utente.nenhum')) ?><?php if (!App\Shared\Ambito::de(funcionario_actual())->global()): ?><br><?= e(t('utente.nenhum_texto')) ?><?php endif ?></p>
<?php else: ?>
  <ul class="utentes-lista">
<?php foreach ($pagina->linhas as $u): ?>
    <li>
      <?= componente('iniciais', ['nome' => $u['nome_completo']]) ?>
      <p class="fila-quem"><a href="<?= e(url("admin/utentes/{$u['id']}")) ?>"><?= e($u['nome_completo']) ?></a><small><?= e(Formatos::documentoOculto($u['numero_documento'])) ?></small></p>
      <p class="fila-quem utentes-contacto"><?= e($u['email'] ?? t('utente.sem_email')) ?><small><?= e(Formatos::telemovelOculto($u['telemovel'])) ?></small></p>
      <?= componente('estado-conta', ['u' => $u, 'resumido' => true]) ?>
      <p class="utentes-faltas"<?= $u['faltas'] > 0 ? ' data-tem' : '' ?>><?= e(t('utente.n_faltas', ['n' => $u['faltas']])) ?></p>
      <?= icone('chevron-right') ?>
    </li>
<?php endforeach ?>
  </ul>
  <div class="mt-4"><?= componente('paginacao', ['pagina' => $pagina, 'caminho' => 'admin/utentes', 'filtros' => $filtros]) ?></div>
<?php endif ?>
</section>
