<?php
/**
 * @var string $titulo
 * @var string $conteudo HTML já montado pela view
 */
$utente = utente_actual();
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<?= componente('cabeca-site', ['titulo' => $titulo]) ?>
  <script src="<?= e(asset('js/site/cabecalho.js')) ?>" type="module"></script>
</head>
<body class="flex min-h-dvh flex-col">
  <a href="#conteudo" class="btn sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"><?= e(t('app.saltar')) ?></a>

<?= componente('cabecalho', ['utente' => $utente]) ?>

<?= componente('email-por-verificar', ['utente' => $utente]) ?>
  <p id="sem-ligacao" class="border-b bg-muted px-4 py-3 text-center text-sm" role="status" hidden><?= e(t('offline.aviso')) ?></p>
  <main id="conteudo" class="flex-1" tabindex="-1">
<?= $conteudo ?>
  </main>

<?= componente('rodape', ['utente' => $utente]) ?>

  <ol id="toaster" class="toaster" role="list" aria-label="<?= e(t('app.notificacoes')) ?>"></ol>
</body>
</html>
