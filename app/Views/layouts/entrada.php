<?php
/**
 * Entrar, criar conta e recuperar a senha: um ecrã só para isso, sem o cabeçalho nem o rodapé do site.
 *
 * @var string $titulo
 * @var string $conteudo HTML já montado pela view
 */
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<?= componente('cabeca-site', ['titulo' => $titulo]) ?>
</head>
<body>
  <a href="#conteudo" class="btn sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"><?= e(t('app.saltar')) ?></a>
  <div class="entrada">
    <?= componente('entrada-lado') ?>
    <div class="entrada-coluna">
      <div class="entrada-topo">
        <a href="<?= e(url()) ?>" class="marca"><?= componente('marca') ?></a>
        <?= componente('botao-tema') ?>
      </div>
      <p id="sem-ligacao" class="rounded-xl bg-muted px-4 py-3 text-sm" role="status" hidden><?= e(t('offline.aviso')) ?></p>
      <main id="conteudo" class="entrada-corpo" tabindex="-1">
<?= $conteudo ?>
      </main>
    </div>
  </div>
  <ol id="toaster" class="toaster" role="list" aria-label="<?= e(t('app.notificacoes')) ?>"></ol>
</body>
</html>
