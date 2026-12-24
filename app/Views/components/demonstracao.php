<?php /** O visitante chama uma senha no balcão e vê o painel e o telemóvel a mudar (js/site/demonstracao.js). */ ?>
<section class="demo" aria-labelledby="demo" data-demo data-textos="<?= e(json_encode([
    'chamar' => t('balcao.chamar'), 'repetir' => t('inicio.demo_repetir'), 'faltam' => t('inicio.faltam'), 'falta_uma' => t('inicio.falta_uma'), 'vez' => t('inicio.senha_vez'),
    'balcao' => t('balcao.numero_n', ['n' => 1]), 'aviso' => t('inicio.demo_aviso'),
], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
  <div class="contentor-largo">
    <div class="demo-topo" data-surge>
      <h2 id="demo" class="titulo-grande"><?= e(t('inicio.demo')) ?></h2>
      <p class="texto-grande"><?= e(t('inicio.demo_texto')) ?></p>
    </div>
    <div class="demo-grelha" data-surge>
      <div class="demo-balcao">
        <?= componente('foto', ['nome' => 'secretaria', 'larguras' => [600, 1400], 'alt' => '', 'tamanhos' => '(min-width: 64rem) 40vw, 100vw']) ?>
        <div class="demo-comando">
          <p><?= e(t('inicio.demo_no_balcao')) ?></p>
          <p class="demo-atender"><span data-atender>F001</span></p>
          <button type="button" class="btn demo-chamar" data-chamar><?= icone('megaphone') ?><span><?= e(t('balcao.chamar')) ?></span></button>
        </div>
      </div>
      <svg class="demo-fio" viewBox="0 0 120 400" preserveAspectRatio="none" fill="none" aria-hidden="true">
        <path pathLength="1" d="M0 300C70 300 50 100 120 100"/><path pathLength="1" d="M0 300C60 300 60 320 120 320"/>
        <path class="pulso" pathLength="1" d="M0 300C70 300 50 100 120 100"/><path class="pulso" pathLength="1" d="M0 300C60 300 60 320 120 320"/>
      </svg>
      <div class="demo-tv">
        <p class="demo-legenda"><?= e(t('inicio.demo_na_sala')) ?></p>
        <p class="demo-numero" aria-hidden="true">F00<span class="rolo"><span data-rolo><i>1</i><i>2</i><i>3</i></span></span></p>
        <p class="demo-destino" data-destino><?= e(t('balcao.numero_n', ['n' => 1])) ?></p>
      </div>
      <div class="demo-movel" data-movel>
        <p class="demo-legenda"><?= e(t('inicio.demo_no_telemovel')) ?></p>
        <p class="demo-minha">F003</p>
        <p class="demo-estado" data-estado><?= e(t('inicio.faltam', ['n' => 2])) ?></p>
        <div class="demo-fila" aria-hidden="true"><i></i><i></i><i></i></div>
      </div>
    </div>
    <p class="sr-only" role="status" data-aviso></p>
  </div>
</section>
