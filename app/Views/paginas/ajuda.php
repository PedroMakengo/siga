<?php
/** @var array<string, int> $p parâmetros em vigor */
$capitulos = [
    'marcar' => ['noite', t('ajuda.grupo_marcar'), [1 => 'comecar', 2 => 'marcar', 3 => 'semana', 4 => 'mudar']],
    'no-dia' => ['manha', t('ajuda.grupo_no_posto'), [5 => 'levar', 6 => 'atraso', 7 => 'faltar']],
    'conta' => ['tarde', t('ajuda.grupo_conta'), [8 => 'correio', 9 => 'semrede', 10 => 'eliminar']],
];
?>
<?= componente('faixa', ['titulo' => t('ajuda.titulo'), 'texto' => t('ajuda.texto'), 'momento' => 'noite', 'placas' => array_map(static fn (array $c): string => $c[1], $capitulos)]) ?>
<?php foreach ($capitulos as $id => [$momento, $titulo, $perguntas]): ?>
<section class="conversa" id="<?= $id ?>" data-momento="<?= $momento ?>" aria-labelledby="titulo-<?= $id ?>" data-conversa>
  <div class="contentor">
    <h2 id="titulo-<?= $id ?>" data-surge><?= e($titulo) ?></h2>
    <div class="conversa-perguntas">
<?php foreach ($perguntas as $n => $cena): ?>
      <details name="<?= $id ?>"<?= $n === array_key_first($perguntas) ? ' open' : '' ?>>
        <summary><?= e(t("ajuda.p{$n}")) ?><?= icone('plus') ?></summary>
        <?= componente('cena', ['nome' => $cena, 'p' => $p]) ?>
        <p><?= e(t("ajuda.r{$n}", $p)) ?></p>
      </details>
<?php endforeach ?>
    </div>
  </div>
</section>
<?php endforeach ?>
<div class="contentor capitulo">
  <div class="ainda" data-surge>
    <p><?= e(t('ajuda.contacto')) ?></p>
    <a class="ligacao-seta" href="<?= e(url('postos')) ?>"><?= e(t('inicio.ver_postos')) ?><?= icone('arrow-right') ?></a>
  </div>
</div>
<?= componente('seguir', ['antes' => t('seguir.ajuda'), 'titulo' => t('seguir.ajuda_titulo'), 'href' => url('marcar')]) ?>
<script type="module" src="<?= e(asset('js/site/ajuda.js')) ?>"></script>
