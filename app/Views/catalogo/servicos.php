<?php
/**
 * @var array<string, list<array<string, mixed>>> $categorias
 * @var array<string, int> $tipos
 * @var string|null $tipo
 * @var string $q
 */
$todos = array_merge(...array_values($categorias));
$placas = [];
foreach (array_keys($categorias) as $i => $categoria) {
    $placas["categoria-{$i}"] = $categoria;
}
$n = 0;
?>
<?= componente('faixa', [
    'titulo' => t('nav.servicos'),
    'texto' => t('catalogo.servicos_texto'),
    'placas' => count($placas) > 6 ? [] : $placas,
    'depois' => componente('pesquisa', ['q' => $q, 'ajuda' => t('catalogo.servicos_pesquisa'), 'resultados' => true, 'extra' => $tipo === null ? null : '<input type="hidden" name="tipo" value="' . e($tipo) . '">']),
]) ?>
<div class="contentor capitulo" id="resultados">
  <?= componente('filtro-tipos', ['tipos' => $tipos, 'tipo' => $tipo, 'caminho' => 'servicos', 'filtros' => ['q' => $q], 'ancora' => '#resultados']) ?>
<?php if ($q !== ''): ?>
  <p class="resultados"><?= e(t('catalogo.resultados', ['q' => $q])) ?> <a href="<?= e(url('servicos')) ?>#resultados"><?= e(t('catalogo.ver_todos')) ?></a></p>
<?php endif ?>
<?php if ($todos === []): ?>
  <?= componente('alert', ['titulo' => t($q === '' && $tipo === null ? 'catalogo.sem_servicos' : 'catalogo.sem_resultados')]) ?>
<?php else: ?>
  <div class="arquivo" data-arquivo>
    <div class="arquivo-lista">
<?php foreach (array_values($categorias) as $i => $servicos): ?>
      <section id="categoria-<?= $i ?>" aria-labelledby="titulo-<?= $i ?>">
        <h2 id="titulo-<?= $i ?>" class="titulo-grande" data-surge><?= e($servicos[0]['categoria']) ?></h2>
        <ul>
<?php foreach ($servicos as $servico): ?>
          <li><a href="<?= e(url("servicos/{$servico['slug']}")) ?>" data-servico="<?= $n ?>"<?= $n === 0 ? ' data-escolhido' : '' ?>>
            <span class="arquivo-nome"><?= e($servico['nome']) ?></span>
            <span class="arquivo-leve"><?= e($servico['documentos_necessarios'] === [] ? t('servico.minutos', ['n' => $servico['duracao_min']]) : t('catalogo.leve', ['documentos' => implode(', ', $servico['documentos_necessarios'])])) ?></span>
            <?= icone('arrow-right') ?>
          </a></li>
<?php $n++; endforeach ?>
        </ul>
      </section>
<?php endforeach ?>
    </div>
    <div class="arquivo-pasta">
<?php foreach ($todos as $i => $servico): ?>
      <article data-ficha="<?= $i ?>"<?= $i === 0 ? '' : ' hidden' ?>>
        <h3><?= e($servico['nome']) ?></h3>
        <?= componente('pasta', ['servico' => $servico, 'marcar' => true]) ?>
      </article>
<?php endforeach ?>
    </div>
  </div>
<?php endif ?>
</div>
<?= componente('seguir', ['antes' => t('seguir.servicos'), 'titulo' => t('seguir.servicos_titulo'), 'href' => url('postos')]) ?>
<script type="module" src="<?= e(asset('js/site/servicos.js')) ?>"></script>
