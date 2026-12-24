<?php /** @var string $seguinte */ ?>
<form class="grid gap-5" data-api="admin/auth/login" data-seguinte="<?= e($seguinte) ?>" novalidate>
  <h1 class="text-xl font-semibold"><?= e(t('admin.entrar_titulo')) ?></h1>
  <?= componente('campo', ['nome' => 'email', 'etiqueta' => t('campo.email'), 'tipo' => 'email', 'atributos' => ['autocomplete' => 'username', 'required' => true]]) ?>
  <?= componente('campo', ['nome' => 'senha', 'etiqueta' => t('campo.senha'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'current-password', 'required' => true]]) ?>
  <?= componente('enviar', ['texto' => t('nav.entrar')]) ?>
  <p class="text-sm text-muted-foreground"><?= e(t('admin.sem_acesso')) ?></p>
</form>
