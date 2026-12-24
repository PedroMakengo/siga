<?php /** @var string $token */ ?>
  <?php /* Um clique, em vez de confirmar logo ao abrir: há programas de email que visitam os links sozinhos. */ ?>
  <form id="form-verificar" class="grid justify-items-start gap-4" data-api="auth/verificar-email" data-mostrar="verificado">
    <h1 class="titulo text-3xl"><?= e(t('verificar.titulo')) ?></h1>
    <p><?= e(t('verificar.texto')) ?></p>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <?= componente('enviar', ['texto' => t('verificar.botao')]) ?>
  </form>
  <section id="verificado" class="grid justify-items-start gap-4" tabindex="-1" hidden>
    <?= icone('circle-check', 'size-8 text-sucesso') ?>
    <h1 class="text-2xl font-semibold"><?= e(t('verificar.feito')) ?></h1>
    <?= componente('button', ['texto' => t('verificar.continuar'), 'href' => url('entrar')]) ?>
  </section>
