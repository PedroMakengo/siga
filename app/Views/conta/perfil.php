<?php
/**
 * @var array<string, mixed> $utente
 * @var array<int, string> $tipos
 */
$obrigatorio = ['required' => true];
$temDocumento = $utente['numero_documento'] !== null;
?>
<h1 class="conta-titulo"><?= e(t('perfil.titulo')) ?></h1>
<div class="conta-grelha">
  <form id="form-perfil" class="quadro grid content-start gap-5" data-api="perfil" data-metodo="PUT" data-recarregar novalidate<?= $temDocumento ? ' data-documento="' . e("{$utente['tipo_documento_id']}|{$utente['numero_documento']}") . '"' : '' ?>>
    <?= componente('campo', ['nome' => 'nome_completo', 'etiqueta' => t('campo.nome_completo'), 'valor' => $utente['nome_completo'], 'atributos' => $obrigatorio + ['autocomplete' => 'name']]) ?>
    <div class="grid items-start gap-5 sm:grid-cols-2">
      <?= componente('campo', ['nome' => 'tipo_documento_id', 'etiqueta' => t('campo.tipo_documento'), 'opcoes' => $tipos, 'valor' => $utente['tipo_documento_id']]) ?>
      <?= componente('campo', ['nome' => 'numero_documento', 'etiqueta' => t('campo.numero_documento'), 'valor' => $utente['numero_documento'], 'ajuda' => $temDocumento ? null : t('perfil.sem_documento'), 'atributos' => ['required' => $temDocumento, 'autocapitalize' => 'characters']]) ?>
      <?= componente('campo', ['nome' => 'data_nascimento', 'etiqueta' => t('campo.data_nascimento'), 'tipo' => 'date', 'valor' => $utente['data_nascimento'], 'atributos' => ['required' => $utente['data_nascimento'] !== null]]) ?>
      <?= componente('campo', ['nome' => 'nif', 'etiqueta' => t('campo.nif'), 'valor' => $utente['nif']]) ?>
      <?= componente('campo', ['nome' => 'telemovel', 'etiqueta' => t('campo.telemovel'), 'tipo' => 'tel', 'valor' => $utente['telemovel'], 'atributos' => $obrigatorio + ['inputmode' => 'tel']]) ?>
      <?= componente('campo', ['nome' => 'email_actual', 'etiqueta' => t('campo.email'), 'tipo' => 'email', 'valor' => $utente['email'], 'ajuda' => t('perfil.email_ajuda'), 'atributos' => ['disabled' => true]]) ?>
    </div>
    <div id="confirmar-documento" hidden>
      <?= componente('campo', ['nome' => 'senha_actual', 'etiqueta' => t('campo.senha_actual'), 'tipo' => 'password', 'ajuda' => t('perfil.senha_para_documento'), 'atributos' => ['autocomplete' => 'current-password']]) ?>
    </div>
    <?= componente('enviar', ['texto' => t('perfil.guardar')]) ?>
  </form>
  <div class="conta-pilha">
    <div class="cartao-pessoa" data-cartao aria-hidden="true">
      <?= componente('sona', ['colunas' => 7, 'linhas' => 4, 'classe' => 'cartao-sona']) ?>
      <p class="cartao-tipo" data-mostra="tipo_documento_id"><?= e($tipos[(int) $utente['tipo_documento_id']] ?? '') ?></p>
      <p class="cartao-nome" data-mostra="nome_completo"><?= e($utente['nome_completo']) ?></p>
      <p class="cartao-numero" data-mostra="numero_documento"><?= e($utente['numero_documento']) ?></p>
    </div>
    <section class="quadro" aria-labelledby="telemovel">
      <h2 id="telemovel"><?= e(t('perfil.telemovel')) ?></h2>
<?php if ($utente['telemovel_verificado_em'] !== null): ?>
      <p class="mt-3 flex items-center gap-2"><?= icone('circle-check', 'size-5 text-sucesso') ?><?= e(t('perfil.telemovel_verificado')) ?></p>
<?php else: ?>
      <p class="mt-3"><?= e(t('perfil.telemovel_por_verificar', ['numero' => $utente['telemovel']])) ?></p>
      <form class="mt-4 justify-items-start" data-api="auth/otp/enviar" data-mostrar="form-otp">
        <?= componente('enviar', ['texto' => t('perfil.enviar_codigo')]) ?>
      </form>
      <form id="form-otp" class="mt-4 grid max-w-xs gap-4" data-api="auth/otp/validar" data-recarregar tabindex="-1" novalidate hidden>
        <?= componente('campo', ['nome' => 'codigo', 'etiqueta' => t('campo.codigo'), 'ajuda' => t('perfil.codigo_ajuda'), 'atributos' => ['inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 6]]) ?>
        <?= componente('enviar', ['texto' => t('perfil.confirmar_codigo')]) ?>
      </form>
<?php endif ?>
    </section>
  </div>
</div>
<script type="module" src="<?= e(asset('js/conta/perfil.js')) ?>"></script>
