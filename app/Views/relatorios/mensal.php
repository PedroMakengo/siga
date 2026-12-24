<?php
/**
 * @var string $titulo
 * @var string $periodo
 * @var string|null $posto
 * @var array<string, array<string, mixed>> $resumo
 * @var list<array<string, mixed>> $postos
 * @var list<array<string, mixed>> $servicos
 * @var array<string, array{string, list<string>}> $graficos svg e legenda
 */
use App\Modules\Metricas\Services\Indicadores;

$cores = ['#257de0', '#f47230', '#00b894', '#f2a600'];
$grafico = static function (string $titulo, array $g) use ($cores): void { ?>
  <div class="bloco">
    <h2><?= e($titulo) ?></h2>
<?php if ($g[1] !== []): ?>
    <p><?php foreach ($g[1] as $i => $nome): ?><span class="cor" style="background: <?= $cores[$i] ?>"></span> <?= e($nome) ?> &nbsp;&nbsp; <?php endforeach ?></p>
<?php endif ?>
    <img class="grafico" src="data:image/svg+xml;base64,<?= base64_encode($g[0]) ?>" alt="">
  </div>
<?php };
$tabela = static function (string $titulo, string $coluna, array $linhas): void { ?>
  <h2><?= e($titulo) ?></h2>
  <table>
    <thead><tr><th><?= e($coluna) ?></th><?php foreach (['atendimentos', 'espera', 'faltas', 'satisfacao'] as $c): ?><th class="n"><?= e(t("kpi.{$c}")) ?></th><?php endforeach ?></tr></thead>
    <tbody><?php foreach ($linhas as $l): ?><tr><td><?= e($l['nome']) ?></td><?php foreach (['atendimentos', 'espera', 'faltas', 'satisfacao'] as $c): ?><td class="n"><?= e(Indicadores::texto($c, $l['kpi'][$c])) ?></td><?php endforeach ?></tr><?php endforeach ?></tbody>
  </table>
<?php };
?>
<!DOCTYPE html>
<html lang="pt">
<head><meta charset="utf-8"><title><?= e($titulo) ?></title><?php require __DIR__ . '/estilo.php' ?></head>
<body>
  <h1><?= e($titulo) ?></h1>
  <p><?= e($posto ?? t('relatorio.rede')) ?>. <?= e($periodo) ?>. <span class="leve"><?= e(t('relatorio.gerado', ['quando' => date('d/m/Y H:i')])) ?>.</span></p>
<?php (static function (array $actual, array $antes): void { require __DIR__ . '/indicadores.php'; })(array_map(static fn (array $k): ?float => $k['valor'], $resumo), array_map(static fn (array $k): ?float => $k['anterior'], $resumo)) ?>
<?php $grafico(t('relatorio.dia_do_mes'), $graficos['atendimentos']); $grafico(t('relatorio.espera_mes'), $graficos['espera']); $grafico(t('metricas.grafico_estados'), $graficos['estados']) ?>
<?php if (count($postos) > 1) { $tabela(t('metricas.ranking_postos'), t('metricas.posto'), $postos); } ?>
<?php if ($servicos !== []) { $tabela(t('metricas.ranking_servicos'), t('metricas.servico'), $servicos); } ?>
</body>
</html>
