  <form class="grid gap-5" data-api="auth/recuperar-senha" data-mostrar="pedido-feito" novalidate>
    <h1 class="titulo text-3xl"><?= e(t('recuperar.titulo')) ?></h1>
    <p><?= e(t('recuperar.texto')) ?></p>
    <?= componente('campo', ['nome' => 'email', 'etiqueta' => t('campo.email'), 'tipo' => 'email', 'atributos' => ['autocomplete' => 'email', 'required' => true]]) ?>
    <?= componente('enviar', ['texto' => t('recuperar.botao')]) ?>
  </form>
  <section id="pedido-feito" class="grid justify-items-start gap-4" tabindex="-1" hidden>
    <?= icone('mail', 'size-8 text-primary') ?>
    <h1 class="text-2xl font-semibold"><?= e(t('registo.feito_titulo')) ?></h1>
    <p><?= e(t('recuperar.feito')) ?></p>
  </section>
  <p class="mt-6 text-sm"><a class="underline" href="<?= e(url('entrar')) ?>"><?= e(t('recuperar.voltar')) ?></a></p>
