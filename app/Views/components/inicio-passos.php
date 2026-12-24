<?php
/**
 * "Do telemóvel ao balcão": quatro cenas que o scroll faz avançar e recuar (js/site/passos.js).
 * As figuras são decorativas; o que importa está escrito na lista.
 */
$passos = [
    [t('inicio.passo1'), t('inicio.passo1_texto')],
    [t('inicio.passo2'), t('inicio.passo2_texto')],
    [t('inicio.passo3'), t('inicio.passo3_texto')],
    [t('inicio.passo4'), t('inicio.passo4_texto')],
];
?>
<section class="pista" aria-labelledby="como" data-passos>
  <div class="pista-ecra">
    <?= componente('sona', ['colunas' => 9, 'linhas' => 5, 'classe' => 'pista-sona']) ?>
    <div class="contentor-largo pista-grelha">
      <div class="pista-texto">
        <h2 id="como" class="pista-titulo"><?= e(t('inicio.como')) ?></h2>
        <ol class="pista-lista">
<?php foreach ($passos as $i => [$titulo, $texto]): ?>
          <li<?= $i === 0 ? ' data-activo' : '' ?>>
            <h3><?= e($titulo) ?></h3>
            <p><?= e($texto) ?></p>
          </li>
<?php endforeach ?>
        </ol>
        <div class="pista-botoes" role="group" aria-label="<?= e(t('inicio.passos_ir')) ?>">
<?php foreach ($passos as $i => [$titulo]): ?>
          <button type="button" data-ir="<?= $i ?>" aria-label="<?= e($titulo) ?>"<?= $i === 0 ? ' aria-current="step"' : '' ?>><span></span></button>
<?php endforeach ?>
        </div>
      </div>

      <div class="palco-caixa" aria-hidden="true">
        <div class="palco">
          <div class="tv" data-m="tv">
            <div class="tv-ecra">
              <span class="tv-clarao" data-m="tv-clarao"></span>
              <p class="tv-senha">F00<span class="rolo"><span data-m="rolo"><i>1</i><i>2</i><i>3</i></span></span></p>
              <p class="tv-balcao"><?= e(t('balcao.numero_n', ['n' => 1])) ?></p>
            </div>
            <span class="onda" data-m="onda"></span><span class="onda" data-m="onda"></span><span class="onda" data-m="onda"></span>
          </div>

          <div class="leitor" data-m="leitor">
            <div class="leitor-vidro"><span class="leitor-feixe" data-m="feixe"></span></div>
            <p><?= e(t('inicio.recepcao')) ?><span class="leitor-luz"><span data-m="luz"></span></span></p>
            <span class="leitor-ranhura"></span>
          </div>
          <div class="senha-papel" data-m="talao">
            <span><?= e(t('inicio.senha_exemplo')) ?></span>
            <strong>F003</strong>
            <span><?= e(t('inicio.exemplo_servico')) ?></span>
          </div>

          <div class="flutua" data-m="telemovel"><div data-m="treme">
            <div class="telemovel">
              <div class="telemovel-ecra">
                <div class="ec ec-dia" data-m="ec1">
                  <p class="ec-topo"><?= e(t('nav.marcar')) ?></p>
                  <p class="ec-sub"><?= e(t('inicio.exemplo_servico')) ?><br><?= e(t('inicio.exemplo_posto')) ?></p>
                  <p class="ec-mes"><?= e(t('inicio.exemplo_mes')) ?></p>
                  <div class="ec-dias">
<?php foreach (['S', 'T', 'Q', 'Q', 'S', 'S', 'D'] as $d): ?><b><?= $d ?></b><?php endforeach ?>
<?= str_repeat('<i></i>', 4) ?>
<?php for ($d = 1; $d <= 31; $d++): $semana = ($d + 3) % 7; ?><i<?= $semana > 4 || $d < 6 || in_array($d, [8, 13, 20], true) ? ' class="fora"' : '' ?>><?= $d === 14 ? '<em data-m="dia"></em>' : '' ?><span><?= $d ?></span></i><?php endfor ?>
                  </div>
                  <div class="ec-horas" data-m="horas"><i>08:30</i><i>09:00</i><i><em data-m="hora"></em><span>09:30</span></i><i>10:00</i></div>
                  <p class="ec-botao" data-m="botao"><?= e(t('marcar.passo4')) ?></p>
                </div>
                <div class="ec ec-codigo" data-m="ec2">
                  <span class="ec-certo" data-m="certo"><?= icone('check') ?></span>
                  <p class="ec-topo"><?= e(t('inicio.exemplo_marcado')) ?></p>
                  <p class="ec-sub"><?= e(t('inicio.exemplo_quando')) ?></p>
                </div>
                <div class="ec ec-senha" data-m="ec4">
                  <span class="ec-coral" data-m="coral"></span>
                  <p class="ec-sub"><?= e(t('inicio.senha_exemplo')) ?></p>
                  <p class="ec-numero">F003</p>
                  <div class="ec-estado"><p data-m="falta"><?= e(t('inicio.faltam', ['n' => 2])) ?></p><p data-m="falta1"><?= e(t('inicio.falta_uma')) ?></p><p data-m="vez"><?= e(t('inicio.senha_vez')) ?><small><?= e(t('balcao.numero_n', ['n' => 1])) ?></small></p></div>
                </div>
              </div>
              <div class="telemovel-qr" data-m="qr"><?= componente('qr-exemplo') ?><span class="telemovel-feixe" data-m="feixe2"></span></div>
              <span class="dedo" data-m="dedo"></span>
            </div>
          </div></div>

          <div class="levar" data-m="levar1"><span data-m="visto"><?= icone('check') ?></span><?= e(t('inicio.exemplo_doc1')) ?></div>
          <div class="levar levar-2" data-m="levar2"><span data-m="visto"><?= icone('check') ?></span><?= e(t('inicio.exemplo_doc2')) ?></div>
        </div>
      </div>
    </div>
  </div>
</section>
