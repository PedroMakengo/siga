<?php
/**
 * Páginas do backoffice sem menu: login, código e mudança de senha.
 *
 * @var string $titulo
 * @var string $conteudo HTML já montado pela view
 */
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<?= componente('cabeca', ['titulo' => $titulo, 'csrfUrl' => url('api/v1/admin/auth/csrf'), 'loginUrl' => url('admin/entrar')]) ?>
</head>
<body class="flex min-h-dvh flex-col bg-muted">
  <header class="flex items-center justify-between p-4">
    <p class="flex items-center gap-2 font-semibold"><?= componente('marca', ['sufixo' => t('admin.backoffice')]) ?></p>
    <?= componente('botao-tema') ?>
  </header>
  <main id="conteudo" class="mx-auto w-full max-w-md flex-1 px-4 py-8">
    <div class="card"><section>
<?= $conteudo ?>
    </section></div>
  </main>
  <ol id="toaster" class="toaster" role="list" aria-label="<?= e(t('app.notificacoes')) ?>"></ol>
</body>
</html>
