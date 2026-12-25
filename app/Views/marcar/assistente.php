<?php
/**
 * Moldura do assistente. O JavaScript troca só o que está em #assistente ao mudar de passo; sem ele, são páginas normais.
 *
 * @var string $titulo
 * @var int $numero 1 a 4, ou 0 ao reagendar
 * @var string $passo HTML do passo
 * @var array<string, mixed>|null $posto
 * @var array<string, mixed>|null $servico
 * @var list<array<string, mixed>> $medicos só no passo 3, e só se o serviço tiver médico
 */
$utente = utente_actual();
$suspenso = $utente['suspenso_ate'] ?? null;
$ajuda = match ($numero) {
    1 => ['textos' => [t('marcar.info1')], 'html' => '<a href="' . e(url('servicos')) . '">' . e(t('marcar.info1_servicos')) . '</a>'],
    3 => ['textos' => [t('marcar.info3'), t('marcar.info3_guardar')]],
    default => ['textos' => [t("marcar.info{$numero}")]],
};
?>
<div id="assistente"<?= $numero === 0 ? ' class="pagina-estreita assistente"' : ' class="assistente"' ?>>
<?php if ($numero === 0): ?>
  <h1 class="conta-titulo" tabindex="-1"><?= e($titulo) ?></h1>
<?php else: ?>
  <?= componente('passos', ['numero' => $numero]) ?>
<?php endif ?>
<?php if ($suspenso !== null && strtotime((string) $suspenso) > time()): ?>
  <?= componente('alert', ['titulo' => t('conta.suspensa', ['data' => date('d/m/Y', (int) strtotime((string) $suspenso))]), 'tipo' => 'erro']) ?>
<?php elseif ($utente['email_verificado_em'] === null): ?>
  <?= componente('alert', ['titulo' => t('conta.email_por_verificar', ['email' => $utente['email']]), 'tipo' => 'aviso']) ?>
<?php endif ?>
<?php if ($numero === 0): ?>
<?= $passo ?>
<?php else: ?>
  <div class="passo-grelha">
    <div class="passo-principal"><?= $passo ?></div>
    <div class="passo-lado">
<?php if ($numero < 4): ?>
      <?= componente('guia-marcacao', ['posto' => $posto['nome'] ?? null, 'servico' => ($posto ?? null) === null ? null : $servico['nome'] ?? null, 'comMedico' => $medicos !== []]) ?>
<?php else: ?>
      <section class="quadro passo-dados" aria-labelledby="seus-dados">
        <h2 id="seus-dados"><?= e(t('confirmar.seus_dados')) ?></h2>
        <p><strong><?= e($utente['nome_completo']) ?></strong><?php if ($utente['numero_documento'] !== null): ?><br><?= e(t('campo.numero_documento')) ?>: <?= e($utente['numero_documento']) ?><?php endif ?></p>
        <a href="<?= e(url('conta/perfil')) ?>"><?= e(t('confirmar.corrigir')) ?></a>
      </section>
<?php endif ?>
      <?= componente('informacao', $ajuda) ?>
    </div>
  </div>
<?php endif ?>
</div>
<script type="module" src="<?= e(asset('js/marcar/assistente.js')) ?>"></script>
