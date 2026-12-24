<?php
/**
 * Página sem sessão nem base de dados, para funcionar mesmo quando algo falhou.
 *
 * @var int $estado
 * @var string $mensagem
 * @var array<string, string> $detalhes
 */
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(t('erro.titulo')) ?> · <?= e(t('app.nome')) ?></title>
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <script src="<?= e(asset('js/core/tema.js')) ?>"></script>
</head>
<body>
  <main class="contentor flex min-h-dvh flex-col items-start justify-center gap-4">
    <p class="text-sm text-muted-foreground"><?= $estado ?></p>
    <h1 class="text-2xl font-semibold"><?= e(t('erro.titulo')) ?></h1>
    <p><?= e($mensagem) ?></p>
<?php if (isset($detalhes['id_pedido'])): ?>
    <p class="text-sm text-muted-foreground"><?= e(t('erro.referencia')) ?> <code><?= e($detalhes['id_pedido']) ?></code></p>
<?php endif ?>
<?php if (isset($detalhes['depuracao'])): ?>
    <pre class="max-w-full overflow-x-auto rounded-md bg-muted p-4 text-sm"><?= e($detalhes['depuracao']) ?></pre>
<?php endif ?>
    <?= componente('button', ['texto' => t('brevemente.voltar'), 'href' => url(), 'variante' => 'outline']) ?>
  </main>
</body>
</html>
