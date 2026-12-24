<?php
/**
 * @var string $titulo
 * @var string $periodo
 * @var list<array<string, mixed>> $postos
 * @var array<int, array<string, ?float>> $anterior
 */
?>
<!DOCTYPE html>
<html lang="pt">
<head><meta charset="utf-8"><title><?= e($titulo) ?></title><?php require __DIR__ . '/estilo.php' ?></head>
<body>
  <h1><?= e($titulo) ?></h1>
  <p><?= e($periodo) ?>. <span class="leve"><?= e(t('relatorio.gerado', ['quando' => date('d/m/Y H:i')])) ?>.</span></p>
<?php if ($postos === []): ?><p><?= e(t('metricas.sem_dados')) ?></p><?php endif ?>
<?php foreach ($postos as $p): ?>
  <div class="bloco">
    <h2><?= e($p['nome']) ?> <span class="leve">(<?= e($p['codigo']) ?>, <?= e($p['provincia']) ?>)</span></h2>
<?php (static function (array $actual, array $antes): void { require __DIR__ . '/indicadores.php'; })($p['kpi'], $anterior[$p['id']] ?? []) ?>
    <p><?= e(t('coluna.primeira_vaga')) ?>: <strong><?= e($p['vaga_dias'] ?? '–') ?></strong></p>
  </div>
<?php endforeach ?>
</body>
</html>
