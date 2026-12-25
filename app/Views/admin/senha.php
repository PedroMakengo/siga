<?php /** @var bool $inicial */ ?>
<header class="entrada-abre">
  <h1 class="titulo text-3xl"><?= e(t('admin.senha_titulo')) ?></h1>
<?php if ($inicial): ?>
  <p class="mt-2 text-muted-foreground"><?= e(t('admin.mudar_senha_primeiro')) ?></p>
<?php endif ?>
</header>
<form class="grid gap-5" data-api="admin/auth/senha" data-seguinte="<?= e(url('admin')) ?>" novalidate>
  <?= componente('campo', ['nome' => 'senha_actual', 'etiqueta' => t('campo.senha_actual'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'current-password', 'required' => true]]) ?>
  <?= componente('campo', ['nome' => 'senha_nova', 'etiqueta' => t('campo.senha_nova'), 'tipo' => 'password', 'ajuda' => t('admin.senha_ajuda'), 'atributos' => ['autocomplete' => 'new-password', 'required' => true]]) ?>
  <?= componente('campo', ['nome' => 'senha_confirmacao', 'etiqueta' => t('campo.senha_confirmacao'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'new-password', 'required' => true]]) ?>
  <?= componente('enviar', ['texto' => t('seguranca.mudar_senha')]) ?>
</form>
