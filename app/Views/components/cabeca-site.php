<?php /** O que todas as páginas públicas têm no <head>. @var string $titulo */ ?>
<?= componente('cabeca', ['titulo' => $titulo, 'csrfUrl' => url('api/v1/auth/csrf'), 'loginUrl' => url('entrar')]) ?>
  <meta name="description" content="<?= e(t('app.resumo')) ?>">
  <meta name="theme-color" content="#031a40">
  <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('img/icone-192.png')) ?>">
  <script src="<?= e(asset('js/conta/pwa.js')) ?>" type="module"></script>
  <script src="<?= e(asset('js/site/movimento.js')) ?>" type="module"></script>
  <script src="<?= e(asset('js/site/cenario.js')) ?>" type="module"></script>
