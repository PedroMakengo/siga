<?php
/**
 * @var string|null $segredo só na primeira vez
 * @var string|null $qr
 */
?>
<header class="entrada-abre">
  <h1 class="titulo text-3xl"><?= e(t('admin.codigo_titulo')) ?></h1>
  <p class="mt-2 text-muted-foreground"><?= e(t($segredo !== null ? 'admin.codigo_associar' : 'admin.codigo_texto')) ?></p>
</header>
<form class="grid gap-5" data-api="admin/auth/codigo" data-seguinte="<?= e(url('admin')) ?>" novalidate>
<?php if ($segredo !== null): ?>
  <div class="codigo-associar">
    <img src="<?= e($qr) ?>" alt="<?= e(t('admin.codigo_qr')) ?>" width="200" height="200">
    <p class="text-sm text-muted-foreground"><?= e(t('admin.codigo_manual')) ?> <code><?= e(trim(chunk_split($segredo, 4, ' '))) ?></code></p>
  </div>
<?php endif ?>
  <?= componente('campo', ['nome' => 'codigo', 'etiqueta' => t('campo.codigo'), 'atributos' => ['inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 7, 'autofocus' => true]]) ?>
  <?= componente('enviar', ['texto' => t('admin.codigo_confirmar')]) ?>
</form>
