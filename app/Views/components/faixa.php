<?php
/**
 * Abertura ilustrada das páginas do site: a mesma estrada da página inicial, a outra hora do dia.
 *
 * @var string $titulo
 * @var string|null $texto
 * @var string|null $antes HTML por cima do título (ligação para trás)
 * @var string|null $depois HTML por baixo do texto
 * @var string|null $momento 'manha' (o normal), 'tarde' ou 'noite'
 * @var array<string, string>|null $placas âncora e texto das placas à beira da estrada
 * @var bool|null $aberto posto no fim da estrada, com as luzes acesas ou não
 */
$placas ??= [];
?>
<header class="faixa" data-momento="<?= e($momento ?? 'manha') ?>" data-cenario>
  <div class="faixa-ceu" aria-hidden="true"><span class="faixa-astro"></span><?= componente('horizonte') ?></div>
  <div class="contentor faixa-texto">
<?php if (isset($antes)): ?>
    <p class="faixa-antes"><?= $antes ?></p>
<?php endif ?>
    <h1<?= mb_strlen($titulo) > 14 ? ' class="faixa-longo"' : '' ?>><?= e($titulo) ?></h1>
<?php if (isset($texto)): ?>
    <p class="faixa-resumo"><?= e($texto) ?></p>
<?php endif ?>
<?php if (isset($depois)): ?>
    <div class="faixa-depois"><?= $depois ?></div>
<?php endif ?>
  </div>
  <div class="contentor faixa-estrada">
<?php if (count($placas) > 1): ?>
    <nav class="faixa-placas" aria-label="<?= e(t('app.nesta_pagina')) ?>">
<?php foreach ($placas as $ancora => $placa): ?>
      <a href="#<?= e($ancora) ?>"><?= e($placa) ?></a>
<?php endforeach ?>
    </nav>
<?php endif ?>
<?php if (isset($aberto)): ?>
    <div class="faixa-posto" aria-hidden="true"><?= componente('edificio', ['aberto' => $aberto, 'sinal' => true]) ?></div>
<?php endif ?>
  </div>
  <div class="faixa-carro" data-carro aria-hidden="true"><?= componente('candongueiro') ?></div>
</header>
