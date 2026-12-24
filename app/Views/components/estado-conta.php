<?php
/** @var array<string, mixed> $u utente com `estado`, `suspenso_ate`, `email` e `email_verificado_em`. @var bool|null $resumido só o que foge ao normal */
$suspensa = $u['suspenso_ate'] !== null && strtotime($u['suspenso_ate']) > time();
?>
<span class="flex flex-wrap gap-1">
<?php if (!($resumido ?? false) || $u['estado'] !== 'ACTIVO'): ?>
  <span class="badge <?= $u['estado'] === 'ACTIVO' ? 'text-sucesso' : 'text-destructive' ?>" data-variant="outline"><?= e(t("utente.conta_{$u['estado']}")) ?></span>
<?php endif ?>
<?php if ($suspensa): ?>
  <span class="badge text-aviso" data-variant="outline"><?= e(t('utente.conta_suspensa', ['data' => date('d/m/Y', (int) strtotime($u['suspenso_ate']))])) ?></span>
<?php endif ?>
<?php if ($u['email_verificado_em'] === null && !(($resumido ?? false) && $u['email'] === null)): ?>
  <span class="badge" data-variant="outline"><?= e(t($u['email'] === null ? 'utente.sem_email' : 'utente.email_por_verificar')) ?></span>
<?php endif ?>
</span>
