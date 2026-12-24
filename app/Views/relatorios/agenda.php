<?php
/**
 * Lista para imprimir e atender sem sistema (SDD 10 §10.4).
 *
 * @var string $titulo
 * @var string $periodo
 * @var array<string, mixed> $posto
 * @var list<array<string, mixed>> $marcacoes
 */
?>
<!DOCTYPE html>
<html lang="pt">
<head><meta charset="utf-8"><title><?= e($titulo) ?></title><?php require __DIR__ . '/estilo.php' ?></head>
<body>
  <p class="leve"><?= e($posto['entidade']) ?></p>
  <h1><?= e($posto['nome']) ?></h1>
  <p><?= e($titulo) ?>, <?= e($periodo) ?>. <span class="leve"><?= e(t('relatorio.gerado', ['quando' => date('d/m/Y H:i')])) ?>.</span></p>
<?php if ($marcacoes === []): ?>
  <p><?= e(t('relatorio.sem_marcacoes')) ?></p>
<?php else: ?>
  <table>
    <thead><tr><th><?= e(t('coluna.hora')) ?></th><th><?= e(t('coluna.nome')) ?></th><th><?= e(t('coluna.documento')) ?></th><th><?= e(t('coluna.servico')) ?></th><th><?= e(t('coluna.codigo')) ?></th><?php if (!de_saude($posto['tipo'])): ?><th><?= e(t('coluna.observacoes')) ?></th><?php endif ?><th style="width: 32mm"><?= e(t('relatorio.resultado')) ?></th></tr></thead>
    <tbody>
<?php foreach ($marcacoes as $m): ?>
      <tr><td><strong><?= e(substr($m['hora'], 0, 5)) ?></strong></td><td><?= e($m['nome']) ?></td><td><?= e($m['documento']) ?></td><td><?= e($m['servico']) ?></td><td><?= e($m['codigo']) ?></td><?php if (!de_saude($posto['tipo'])): ?><td><?= e($m['observacoes']) ?></td><?php endif ?><td><?= $m['estado'] === 'CONFIRMADA' ? '' : e(t("estado.{$m['estado']}")) ?></td></tr>
<?php endforeach ?>
    </tbody>
  </table>
<?php endif ?>
</body>
</html>
