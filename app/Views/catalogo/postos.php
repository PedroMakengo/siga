<?php
/**
 * @var list<array<string, mixed>> $postos
 * @var array<string, int> $tipos
 * @var string|null $tipo
 * @var list<string> $provincias
 * @var string $q
 * @var string $provincia
 */
$filtro = implode(', ', array_filter([$q, $provincia], static fn (string $v): bool => $v !== ''));
?>
<?= componente('faixa', [
    'titulo' => t('nav.postos'),
    'texto' => t('catalogo.postos_texto'),
    'momento' => 'tarde',
    'aberto' => true,
    'depois' => componente('pesquisa', ['q' => $q, 'ajuda' => t('catalogo.postos_pesquisa'), 'resultados' => true, 'extra' => '<div class="min-w-44">'
        . componente('campo', ['nome' => 'provincia', 'etiqueta' => t('campo.provincia'), 'valor' => $provincia, 'opcoes' => ['' => t('filtro.todas')] + array_combine($provincias, $provincias)]) . '</div>' . ($tipo === null ? '' : '<input type="hidden" name="tipo" value="' . e($tipo) . '">')]),
]) ?>
<div class="contentor capitulo" id="resultados">
  <?= componente('filtro-tipos', ['tipos' => $tipos, 'tipo' => $tipo, 'caminho' => 'postos', 'filtros' => ['q' => $q, 'provincia' => $provincia], 'ancora' => '#resultados']) ?>
<?php if ($filtro !== ''): ?>
  <p class="resultados"><?= e(t('catalogo.resultados', ['q' => $filtro])) ?> <a href="<?= e(url('postos')) ?>#resultados"><?= e(t('catalogo.ver_todos')) ?></a></p>
<?php endif ?>
<?php if ($postos === []): ?>
  <?= componente('alert', ['titulo' => t($filtro === '' && $tipo === null ? 'catalogo.sem_postos' : 'catalogo.sem_resultados')]) ?>
<?php else: ?>
  <section class="rota" aria-labelledby="rota" data-onde data-percorre>
    <div class="rota-mapa"><div class="mapa-caixa"><?= componente('mapa-angola', ['provincias' => array_count_values(array_column($postos, 'provincia'))]) ?></div></div>
    <div class="min-w-0">
      <h2 id="rota" class="titulo-grande" data-surge><?= e(t('catalogo.escolha_paragem')) ?></h2>
      <?= componente('paragens', ['postos' => $postos]) ?>
    </div>
  </section>
<?php endif ?>
</div>
<?= componente('seguir', ['antes' => t('seguir.postos'), 'titulo' => t('seguir.postos_titulo'), 'href' => url('marcar')]) ?>
<?php if ($postos !== []): ?><script type="module" src="<?= e(asset('js/site/mapa.js')) ?>"></script><?php endif ?>

