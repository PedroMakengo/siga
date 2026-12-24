<?php
/**
 * Conteúdo do <head>, igual em todos os layouts.
 *
 * @var string $titulo
 * @var string $csrfUrl
 * @var string $loginUrl
 */
?>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="csrf-url" content="<?= e($csrfUrl) ?>">
  <meta name="login-url" content="<?= e($loginUrl) ?>">
  <meta name="base-url" content="<?= e(url()) ?>">
  <title><?= e($titulo) ?> · <?= e(t('app.nome')) ?></title>
  <link rel="icon" href="<?= e(asset('img/icone-64.png')) ?>" type="image/png">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <script src="<?= e(asset('js/core/tema.js')) ?>"></script>
  <script src="<?= e(asset('js/vendor/basecoat-1.5.0.min.js')) ?>" defer></script>
  <script src="<?= e(asset('js/core/formulario.js')) ?>" type="module"></script>
