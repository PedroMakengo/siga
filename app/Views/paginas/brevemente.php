<section class="contentor flex flex-col items-start gap-4 py-20">
  <?= icone('construction', 'size-8 text-muted-foreground') ?>
  <h1 class="text-2xl font-semibold"><?= e(t('brevemente.titulo')) ?></h1>
  <p class="text-muted-foreground"><?= e(t('brevemente.texto')) ?></p>
  <?= componente('button', ['texto' => t('brevemente.voltar'), 'href' => url(), 'variante' => 'outline']) ?>
</section>
