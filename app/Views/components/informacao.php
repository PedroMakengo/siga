<?php /** Ajuda de cada passo. @var list<string> $textos @var string|null $html */ ?>
<aside class="quadro informacao" aria-labelledby="informacao">
  <h2 id="informacao"><?= icone('info') ?><?= e(t('marcar.informacao')) ?></h2>
<?php foreach ($textos as $texto): ?>
  <p><?= e($texto) ?></p>
<?php endforeach ?>
  <?= $html ?? '' ?>
</aside>
