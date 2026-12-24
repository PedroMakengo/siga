<?php
/**
 * @var array<string, mixed> $servico
 * @var list<array<string, mixed>> $postos
 */
$factos = [t('servico.duracao') => t('servico.minutos', ['n' => $servico['duracao_min']])];
if ($servico['custo_indicativo'] !== null) {
    $factos[t('catalogo.custo')] = (float) $servico['custo_indicativo'] === 0.0 ? t('catalogo.gratuito') : number_format((float) $servico['custo_indicativo'], 2, ',', '.') . ' Kz';
}
if ($servico['idade_minima'] !== null) {
    $factos[t('campo.idade_minima')] = t('catalogo.anos', ['n' => $servico['idade_minima']]);
}
$factos[t('catalogo.limite')] = match ($servico['limite_semanal']) {
    0 => t('servico.sem_limite'),
    1 => t('catalogo.limite_um'),
    default => t('catalogo.limite_varios', ['n' => $servico['limite_semanal']]),
};
$factos[t('catalogo.sem_marcacao')] = t($servico['permite_walkin'] ? 'catalogo.walkin_sim' : 'catalogo.walkin_nao');
?>
<?= componente('faixa', [
    'titulo' => $servico['nome'],
    'texto' => $servico['descricao'],
    'antes' => '<a href="' . e(url('servicos')) . '">' . e(t('nav.servicos')) . '</a> · <a href="' . e(url('servicos') . "?tipo={$servico['tipo']}#resultados") . '">' . e(t("tipo.{$servico['tipo']}")) . '</a> · ' . e($servico['categoria']),
    ]) ?>
<div class="contentor capitulo">
  <div class="pormenor">
    <section aria-labelledby="factos">
      <h2 id="factos" class="titulo-grande" data-surge><?= e(t('servico.antes')) ?></h2>
      <dl class="factos" data-surge>
<?php foreach ($factos as $nome => $valor): ?>
        <div><dt><?= e($nome) ?></dt><dd><?= e($valor) ?></dd></div>
<?php endforeach ?>
      </dl>
    </section>
    <section aria-labelledby="documentos">
      <h2 id="documentos" class="pormenor-titulo"><?= e(t('servico.documentos')) ?></h2>
      <?= componente('pasta', ['servico' => $servico, 'marcar' => $postos !== [], 'completa' => true]) ?>
    </section>
  </div>
  <section aria-labelledby="onde" class="mt-24">
    <h2 id="onde" class="titulo-grande" data-surge><?= e(t('catalogo.onde')) ?></h2>
<?php if ($postos === []): ?>
    <p class="mt-3 text-muted-foreground"><?= e(t('catalogo.servico_sem_postos')) ?></p>
<?php else: ?>
    <?= componente('paragens', ['postos' => $postos]) ?>
<?php endif ?>
  </section>
</div>
