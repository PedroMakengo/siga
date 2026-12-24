<?php
/**
 * @var string $titulo
 * @var string|null $texto
 * @var string|null $tipo info | aviso | erro | sucesso
 */
[$icone, $cor] = match ($tipo ?? 'info') {
    'aviso' => ['triangle-alert', 'text-aviso'],
    'erro' => ['circle-alert', 'text-destructive'],
    'sucesso' => ['circle-check', 'text-sucesso'],
    default => ['info', ''],
};
?>
<div class="alert">
  <?= icone($icone, "size-4 {$cor}") ?>
  <h2><?= e($titulo) ?></h2>
<?php if (isset($texto)): ?>
  <section><p><?= e($texto) ?></p></section>
<?php endif ?>
</div>
