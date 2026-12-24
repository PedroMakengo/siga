<?php /** Aviso no topo enquanto o email não for confirmado. @var array<string, mixed>|null $utente */ ?>
<?php if ($utente !== null && $utente['email_verificado_em'] === null): ?>
  <div class="border-b bg-muted">
    <form class="contentor flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-sm" data-api="auth/reenviar-verificacao" data-mostrar="aviso-reenviado">
      <?= icone('triangle-alert', 'size-4 text-aviso') ?><p><?= e(t('conta.email_por_verificar', ['email' => $utente['email']])) ?></p>
      <input type="hidden" name="email" value="<?= e($utente['email']) ?>">
      <?= componente('button', ['texto' => t('registo.reenviar'), 'variante' => 'outline', 'tamanho' => 'sm', 'atributos' => ['type' => 'submit']]) ?>
    </form>
    <p id="aviso-reenviado" class="contentor py-3 text-sm" tabindex="-1" hidden><?= e(t('registo.reenviado')) ?></p>
  </div>
<?php endif ?>
