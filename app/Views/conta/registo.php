<?php
/** @var array<int, string> $tipos */
$etapas = [t('registo.etapa_nome'), t('registo.etapa_documento'), t('registo.etapa_contactos'), t('registo.etapa_senha')];
?>
<form id="form-registo" class="registo" data-api="auth/registo" data-mostrar="registo-feito" novalidate>
  <header class="registo-topo">
    <h1><?= e(t('registo.titulo')) ?></h1>
    <p data-contagem data-texto="<?= e(t('registo.etapa', ['total' => count($etapas)])) ?>" aria-live="polite"><?= e(t('registo.etapa', ['n' => 1, 'total' => count($etapas)])) ?></p>
  </header>
  <div class="etapas" data-etapas>
    <div class="etapas-carro" data-carro aria-hidden="true"><?= componente('candongueiro') ?></div>
    <ol>
<?php foreach ($etapas as $i => $nome): ?>
      <li<?= $i === 0 ? ' aria-current="step"' : '' ?>><?= e($nome) ?></li>
<?php endforeach ?>
    </ol>
  </div>

  <fieldset data-etapa>
    <legend class="titulo"><?= e(t('registo.quem_e')) ?></legend>
    <?= componente('campo', ['nome' => 'nome_completo', 'etiqueta' => t('campo.nome_completo'), 'ajuda' => t('registo.nome_ajuda'), 'atributos' => ['autocomplete' => 'name', 'required' => true]]) ?>
    <div class="registo-par">
      <?= componente('campo', ['nome' => 'data_nascimento', 'etiqueta' => t('campo.data_nascimento'), 'tipo' => 'date', 'atributos' => ['autocomplete' => 'bday', 'required' => true]]) ?>
      <?= componente('campo', ['nome' => 'nif', 'etiqueta' => t('campo.nif')]) ?>
    </div>
  </fieldset>
  <fieldset data-etapa hidden>
    <legend class="titulo"><?= e(t('registo.o_documento')) ?></legend>
    <?= componente('campo', ['nome' => 'tipo_documento_id', 'etiqueta' => t('campo.tipo_documento'), 'opcoes' => $tipos]) ?>
    <?= componente('campo', ['nome' => 'numero_documento', 'etiqueta' => t('campo.numero_documento'), 'atributos' => ['autocapitalize' => 'characters', 'autocomplete' => 'off', 'required' => true]]) ?>
  </fieldset>
  <fieldset data-etapa hidden>
    <legend class="titulo"><?= e(t('registo.como_avisar')) ?></legend>
    <?= componente('campo', ['nome' => 'email', 'etiqueta' => t('campo.email'), 'tipo' => 'email', 'atributos' => ['autocomplete' => 'email', 'required' => true]]) ?>
    <?= componente('campo', ['nome' => 'telemovel', 'etiqueta' => t('campo.telemovel'), 'tipo' => 'tel', 'ajuda' => t('registo.telemovel_ajuda'), 'atributos' => ['autocomplete' => 'tel', 'inputmode' => 'tel', 'required' => true]]) ?>
  </fieldset>
  <fieldset data-etapa hidden>
    <legend class="titulo"><?= e(t('registo.a_senha')) ?></legend>
    <div class="registo-senha">
      <?= componente('campo', ['nome' => 'senha', 'etiqueta' => t('campo.senha'), 'tipo' => 'password', 'ajuda' => t('registo.senha_ajuda'), 'atributos' => ['autocomplete' => 'new-password', 'required' => true]]) ?>
      <div id="forca-senha" class="forca" aria-live="polite"
           data-fraca="<?= e(t('registo.forca_fraca')) ?>" data-media="<?= e(t('registo.forca_media')) ?>" data-forte="<?= e(t('registo.forca_forte')) ?>">
        <span class="forca-barra" data-barra></span><span data-texto></span>
      </div>
    </div>
    <?= componente('campo', ['nome' => 'senha_confirmacao', 'etiqueta' => t('campo.senha_confirmacao'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'new-password', 'required' => true]]) ?>
    <?= componente('caixa', ['nome' => 'aceita_termos', 'html' => t('registo.termos', [
        'termos' => '<a class="underline" target="_blank" href="' . e(url('legal')) . '">' . e(t('registo.termos_nome')) . '</a>',
        'privacidade' => '<a class="underline" target="_blank" href="' . e(url('privacidade')) . '">' . e(t('rodape.privacidade')) . '</a>',
    ])]) ?>
  </fieldset>

  <p role="alert" data-mensagem class="text-sm text-destructive empty:hidden"></p>
  <div class="registo-botoes">
    <?= componente('button', ['texto' => t('registo.anterior'), 'variante' => 'outline', 'atributos' => ['data-anterior' => true, 'hidden' => true]]) ?>
    <?= componente('button', ['texto' => t('registo.continuar'), 'atributos' => ['type' => 'submit', 'data-continuar' => t('registo.continuar'), 'data-criar' => t('registo.titulo')]]) ?>
  </div>
  <p class="text-sm"><?= e(t('registo.ja_tem')) ?> <a class="underline" href="<?= e(url('entrar')) ?>"><?= e(t('nav.entrar')) ?></a></p>
</form>

<section id="registo-feito" class="grid justify-items-start gap-4" tabindex="-1" hidden>
  <?= icone('mail', 'size-8 text-primary') ?>
  <h1 class="titulo text-3xl"><?= e(t('registo.feito_titulo')) ?></h1>
  <p class="min-w-0 max-w-full break-words"><?= e(t('registo.feito_texto')) ?> <strong data-copia="email"></strong></p>
  <p class="text-muted-foreground"><?= e(t('registo.feito_ajuda')) ?></p>
  <?= componente('button', ['texto' => t('registo.reenviar'), 'variante' => 'outline', 'atributos' => ['data-reenviar' => true, 'data-espera' => t('registo.reenviar_espera'), 'data-feito' => t('registo.reenviado')]]) ?>
</section>
<script type="module" src="<?= e(asset('js/conta/registo.js')) ?>"></script>
