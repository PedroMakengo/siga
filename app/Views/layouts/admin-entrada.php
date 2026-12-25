<?php
/**
 * Páginas do backoffice sem menu: login, código e mudança de senha. A mesma estrutura da entrada dos utentes.
 *
 * @var string $titulo
 * @var string $conteudo HTML já montado pela view
 */
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<?= componente('cabeca', ['titulo' => $titulo, 'csrfUrl' => url('api/v1/admin/auth/csrf'), 'loginUrl' => url('admin/entrar')]) ?>
  <script src="<?= e(asset('js/admin/entrada.js')) ?>" type="module"></script>
</head>
<body>
  <a href="#conteudo" class="btn sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"><?= e(t('app.saltar')) ?></a>
  <div class="entrada entrada-equipa">
    <?= componente('turno') ?>
    <div class="entrada-coluna">
      <div class="entrada-topo">
        <a href="<?= e(url()) ?>" class="marca"><?= componente('marca') ?></a>
        <?= componente('botao-tema') ?>
      </div>
      <main id="conteudo" class="entrada-corpo" tabindex="-1">
<?= $conteudo ?>
      </main>
    </div>
  </div>
  <ol id="toaster" class="toaster" role="list" aria-label="<?= e(t('app.notificacoes')) ?>"></ol>
</body>
</html>
