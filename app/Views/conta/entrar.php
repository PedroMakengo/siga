<?php /** @var string $seguinte */ ?>
    <header class="entrada-abre">
      <h1 class="titulo text-3xl" data-title><?= e(t('auth.entrar_titulo')) ?></h1>
      <p class="entrada-dispensa mt-2 text-muted-foreground"><?= e(t('auth.entrar_texto')) ?></p>
    </header>
    <section>
      <form class="grid gap-5" data-api="auth/login" data-seguinte="<?= e($seguinte) ?>" novalidate>
        <?= componente('campo', ['nome' => 'email', 'etiqueta' => t('campo.email'), 'tipo' => 'email', 'atributos' => ['autocomplete' => 'username', 'required' => true]]) ?>
        <?= componente('campo', ['nome' => 'senha', 'etiqueta' => t('campo.senha'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'current-password', 'required' => true]]) ?>
        <?= componente('caixa', ['nome' => 'lembrar', 'html' => e(t('auth.lembrar'))]) ?>
        <?= componente('enviar', ['texto' => t('nav.entrar')]) ?>
      </form>
      <div class="mt-4 flex flex-wrap justify-between gap-x-6 gap-y-2 text-sm">
        <p><a class="underline" href="<?= e(url('recuperar-senha')) ?>"><?= e(t('auth.esqueceu')) ?></a></p>
        <p><?= e(t('auth.sem_conta')) ?> <a class="underline" href="<?= e(url('registo')) ?>"><?= e(t('auth.registe_se')) ?></a></p>
        <p class="w-full"><?= e(t('auth.e_equipa')) ?> <a class="underline" href="<?= e(url('admin/entrar')) ?>"><?= e(t('auth.e_equipa_entrar')) ?></a></p>
      </div>
      <div class="entrada-dispensa mt-6 flex flex-wrap items-center gap-2 border-t pt-5">
        <?= componente('button', ['texto' => t('auth.nacional'), 'icone' => 'id-card', 'variante' => 'outline', 'atributos' => ['disabled' => true]]) ?>
        <span class="badge" data-variant="secondary"><?= e(t('auth.brevemente')) ?></span>
      </div>
    </section>
