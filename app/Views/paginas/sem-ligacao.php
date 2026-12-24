<?php /** Guardada pelo service worker (public/sw.js). Não pode ter nada da sessão. */ ?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(t('offline.titulo')) ?> · <?= e(t('app.nome')) ?></title>
  <link rel="icon" href="<?= e(url('assets/img/icone-64.png')) ?>" type="image/png">
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
  <script src="<?= e(url('assets/js/core/tema.js')) ?>"></script>
</head>
<body>
  <main class="contentor flex flex-col items-start gap-4 py-20">
    <?= icone('wifi-off', 'size-8 text-muted-foreground') ?>
    <h1 class="text-2xl font-semibold"><?= e(t('offline.titulo')) ?></h1>
    <p><?= e(t('offline.texto')) ?></p>
    <div class="flex flex-wrap gap-2">
      <a class="btn" href=""><?= e(t('offline.tentar')) ?></a>
      <a class="btn" data-variant="outline" href="<?= e(url('conta/marcacoes')) ?>"><?= e(t('offline.marcacoes')) ?></a>
    </div>
    <p class="max-w-prose text-muted-foreground"><?= e(t('offline.guardadas')) ?></p>
  </main>
</body>
</html>
