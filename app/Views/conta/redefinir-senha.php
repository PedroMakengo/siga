<?php /** @var string $token */ ?>
  <form class="grid gap-5" data-api="auth/redefinir-senha" data-mostrar="senha-mudada" novalidate>
    <h1 class="titulo text-3xl"><?= e(t('redefinir.titulo')) ?></h1>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <?= componente('campo', ['nome' => 'senha', 'etiqueta' => t('campo.senha_nova'), 'tipo' => 'password', 'ajuda' => t('registo.senha_ajuda'), 'atributos' => ['autocomplete' => 'new-password', 'required' => true]]) ?>
    <?= componente('campo', ['nome' => 'senha_confirmacao', 'etiqueta' => t('campo.senha_confirmacao'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'new-password', 'required' => true]]) ?>
    <?= componente('enviar', ['texto' => t('redefinir.botao')]) ?>
    <p class="text-sm"><a class="underline" href="<?= e(url('recuperar-senha')) ?>"><?= e(t('redefinir.novo_link')) ?></a></p>
  </form>
  <section id="senha-mudada" class="grid justify-items-start gap-4" tabindex="-1" hidden>
    <?= icone('circle-check', 'size-8 text-sucesso') ?>
    <h1 class="text-2xl font-semibold"><?= e(t('redefinir.feito')) ?></h1>
    <?= componente('button', ['texto' => t('nav.entrar'), 'href' => url('entrar')]) ?>
  </section>
