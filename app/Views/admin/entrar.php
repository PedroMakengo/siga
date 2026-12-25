<?php /** @var string $seguinte */ ?>
<header class="entrada-abre">
  <h1 class="titulo text-3xl"><?= e(t('admin.entrar_titulo')) ?></h1>
  <p class="mt-2 text-muted-foreground"><?= e(t('admin.entrar_texto')) ?></p>
</header>
<form class="grid gap-5" data-api="admin/auth/login" data-seguinte="<?= e($seguinte) ?>" novalidate>
  <?= componente('campo', ['nome' => 'email', 'etiqueta' => t('campo.email'), 'tipo' => 'email', 'atributos' => ['autocomplete' => 'username', 'required' => true]]) ?>
  <?= componente('campo', ['nome' => 'senha', 'etiqueta' => t('campo.senha'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'current-password', 'required' => true]]) ?>
  <?= componente('enviar', ['texto' => t('nav.entrar')]) ?>
</form>
<div class="mt-5 flex flex-wrap justify-between gap-x-6 gap-y-2 text-sm">
  <p class="text-muted-foreground"><?= e(t('admin.sem_acesso')) ?></p>
  <p><?= e(t('admin.e_utente')) ?> <a class="underline" href="<?= e(url('entrar')) ?>"><?= e(t('admin.e_utente_entrar')) ?></a></p>
</div>
