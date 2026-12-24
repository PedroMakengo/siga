<?php
/**
 * @var string|null $segredo só na primeira vez
 * @var string|null $qr
 */
?>
<form class="grid gap-5" data-api="admin/auth/codigo" data-seguinte="<?= e(url('admin')) ?>" novalidate>
  <h1 class="text-xl font-semibold"><?= e(t('admin.codigo_titulo')) ?></h1>
<?php if ($segredo !== null): ?>
  <p><?= e(t('admin.codigo_associar')) ?></p>
  <img src="<?= e($qr) ?>" alt="<?= e(t('admin.codigo_qr')) ?>" width="200" height="200" class="rounded-md bg-white">
  <p class="text-sm"><?= e(t('admin.codigo_manual')) ?> <code class="block font-mono break-all"><?= e(chunk_split($segredo, 4, ' ')) ?></code></p>
<?php else: ?>
  <p><?= e(t('admin.codigo_texto')) ?></p>
<?php endif ?>
  <?= componente('campo', ['nome' => 'codigo', 'etiqueta' => t('campo.codigo'), 'atributos' => ['inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 7, 'autofocus' => true]]) ?>
  <?= componente('enviar', ['texto' => t('admin.codigo_confirmar')]) ?>
</form>
