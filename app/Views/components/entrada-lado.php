<?php /** Painel azul ao lado dos formulários de conta, só em ecrãs largos. */ ?>
<aside class="entrada-lado">
  <?= componente('foto', ['nome' => 'telemovel', 'larguras' => [900, 1600], 'alt' => '', 'classe' => 'entrada-foto', 'tamanhos' => '60vw']) ?>
  <div class="relative">
    <p class="entrada-titulo"><?= e(t('inicio.titulo')) ?></p>
    <ul class="mt-6 space-y-3">
<?php foreach (['calendar-check' => t('entrada.1'), 'file-text' => t('entrada.2'), 'ticket' => t('entrada.3')] as $icone => $frase): ?>
      <li class="flex gap-3"><?= icone($icone, 'mt-0.5 size-5 shrink-0') ?><?= e($frase) ?></li>
<?php endforeach ?>
    </ul>
  </div>
</aside>
