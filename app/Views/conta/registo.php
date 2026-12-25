<?php /** Só o essencial: o documento pede-se ao confirmar a primeira marcação. */ ?>
<form id="form-registo" class="grid gap-5" data-api="auth/registo" data-mostrar="registo-feito" novalidate>
  <header class="registo-topo">
    <h1 class="titulo text-3xl"><?= e(t('registo.titulo')) ?></h1>
    <p class="entrada-dispensa mt-2 text-muted-foreground"><?= e(t('registo.texto')) ?></p>
  </header>
  <?= componente('campo', ['nome' => 'nome_completo', 'etiqueta' => t('campo.nome_completo'), 'atributos' => ['autocomplete' => 'name', 'required' => true]]) ?>
  <?= componente('campo', ['nome' => 'telemovel', 'etiqueta' => t('campo.telemovel'), 'tipo' => 'tel', 'atributos' => ['autocomplete' => 'tel', 'inputmode' => 'tel', 'required' => true]]) ?>
  <?= componente('campo', ['nome' => 'email', 'etiqueta' => t('campo.email'), 'tipo' => 'email', 'atributos' => ['autocomplete' => 'email', 'required' => true]]) ?>
  <div class="registo-senha">
    <?= componente('campo', ['nome' => 'senha', 'etiqueta' => t('campo.senha'), 'tipo' => 'password', 'ajuda' => t('registo.senha_ajuda'), 'atributos' => ['autocomplete' => 'new-password', 'required' => true]]) ?>
    <div id="forca-senha" class="forca" aria-live="polite"
         data-fraca="<?= e(t('registo.forca_fraca')) ?>" data-media="<?= e(t('registo.forca_media')) ?>" data-forte="<?= e(t('registo.forca_forte')) ?>">
      <span class="forca-barra" data-barra></span><span data-texto></span>
    </div>
  </div>
  <?= componente('caixa', ['nome' => 'aceita_termos', 'html' => t('registo.termos', [
      'termos' => '<a class="underline" target="_blank" href="' . e(url('legal')) . '">' . e(t('registo.termos_nome')) . '</a>',
      'privacidade' => '<a class="underline" target="_blank" href="' . e(url('privacidade')) . '">' . e(t('rodape.privacidade')) . '</a>',
  ])]) ?>
  <?= componente('enviar', ['texto' => t('registo.titulo')]) ?>
  <p class="registo-entrar text-sm"><?= e(t('registo.ja_tem')) ?> <a class="underline" href="<?= e(url('entrar')) ?>"><?= e(t('nav.entrar')) ?></a></p>
</form>

<section id="registo-feito" class="grid justify-items-start gap-4" tabindex="-1" hidden>
  <?= icone('mail', 'size-8 text-primary') ?>
  <h1 class="titulo text-3xl"><?= e(t('registo.feito_titulo')) ?></h1>
  <p class="min-w-0 max-w-full break-words"><?= e(t('registo.feito_texto')) ?> <strong data-copia="email"></strong></p>
  <p class="text-muted-foreground"><?= e(t('registo.feito_ajuda')) ?></p>
  <?= componente('button', ['texto' => t('registo.reenviar'), 'variante' => 'outline', 'atributos' => ['data-reenviar' => true, 'data-espera' => t('registo.reenviar_espera'), 'data-feito' => t('registo.reenviado')]]) ?>
</section>
<script type="module" src="<?= e(asset('js/conta/registo.js')) ?>"></script>
