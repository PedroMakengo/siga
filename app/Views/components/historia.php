<?php
/**
 * «Antes de marcar»: as perguntas mais comuns contadas por ordem, da marcação ao dia do atendimento.
 * Com movimento é uma viagem de candongueiro (js/site/historia.js); sem ele, uma lista com as cenas já terminadas.
 *
 * @var array<string, int> $p parâmetros em vigor
 */
$cenas = [
    'marcar' => [t('inicio.marco_marcar', $p), t('ajuda.p2'), t('ajuda.r2', $p)],
    'mudar' => [t('inicio.marco_mudar'), t('ajuda.p4'), t('ajuda.r4', $p)],
    'faltar' => [t('inicio.marco_faltar'), t('ajuda.p7'), t('ajuda.r7', $p)],
    'levar' => [t('inicio.marco_levar'), t('ajuda.p5'), t('ajuda.r5', $p)],
    'atraso' => [t('inicio.marco_atraso'), t('ajuda.p6'), t('ajuda.r6', $p)],
];
?>
<section class="historia" aria-labelledby="historia" data-historia>
  <div class="historia-ecra">
    <div class="historia-ceu" aria-hidden="true">
      <span class="historia-noite" data-h="noite"></span>
      <span class="historia-astro" data-h="astro"></span>
      <?= componente('horizonte') ?>
    </div>
    <div class="historia-faixa" data-h="faixa">
      <div class="historia-abre">
        <h2 id="historia"><?= e(t('inicio.duvidas')) ?></h2>
        <p><?= e(t('inicio.duvidas_texto')) ?></p>
        <a class="ligacao-seta" href="<?= e(url('ajuda')) ?>"><?= e(t('inicio.ver_ajuda')) ?><?= icone('arrow-right') ?></a>
      </div>
      <ol class="historia-cenas">
<?php foreach ($cenas as $nome => [$marco, $pergunta, $resposta]): ?>
        <li class="cena">
          <p class="cena-marco"><?= e($marco) ?></p>
          <?= componente('cena', ['nome' => $nome, 'p' => $p]) ?>
          <div class="cena-texto">
            <h3><?= e($pergunta) ?></h3>
            <p><?= e($resposta) ?></p>
          </div>
        </li>
<?php endforeach ?>
      </ol>
      <svg class="historia-estrada" data-h="estrada" aria-hidden="true"><path class="estrada-chao"/><path class="estrada-linha"/></svg>
      <div class="historia-posto" data-h="posto" aria-hidden="true"><?= componente('edificio', ['aberto' => true, 'sinal' => true]) ?></div>
    </div>
    <div class="historia-feita" data-h="feita" aria-hidden="true"><svg class="historia-estrada"><path class="estrada-feita"/></svg></div>
    <?= componente('candongueiro') ?>
  </div>
</section>
