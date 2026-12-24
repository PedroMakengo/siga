<?php
/**
 * @var App\Modules\Metricas\Services\Filtro $filtro
 * @var array<int, string> $postos
 * @var array<int, string> $servicos
 * @var string|null $erro
 * @var list<array<string, mixed>> $rede
 */
use App\Modules\Metricas\Services\Indicadores;
use App\Modules\Metricas\Services\MetricasService;

$alertas = array_column(array_filter($rede, static fn (array $p): bool => $p['alerta']), 'nome');
$chaves = ['atendimentos', 'espera', 'espera_p90', 'ocupacao', 'faltas', 'satisfacao'];
$vaga = static fn (array $p): string => match (true) {
    (int) $p['activo'] !== 1 => t('posto.inactivo'), $p['vaga_dias'] === null => t('metricas.sem_vaga'), $p['vaga_dias'] === 0 => t('metricas.vaga_hoje'), $p['vaga_dias'] === 1 => t('metricas.vaga_dia'),
    default => t('metricas.vaga_dias', ['n' => $p['vaga_dias']]),
};
$linhas = array_map(static fn (array $p): array => [$p['nome'], [
    ...array_map(static fn (string $c): array => ['valor' => $p['kpi'][$c], 'texto' => Indicadores::texto($c, $p['kpi'][$c]), 'mau' => Indicadores::cumpre($c, $p['kpi'][$c]) === false], $chaves),
    ['valor' => $p['vaga_dias'], 'texto' => $vaga($p), 'mau' => $p['alerta']],
], $p['provincia'], 'admin/metricas?' . http_build_query(['posto_id' => $p['id']] + array_filter($filtro->valores()))], $rede);
?>
<?= componente('filtro-metricas', ['filtro' => $filtro, 'postos' => $postos, 'servicos' => $servicos, 'erro' => $erro, 'activo' => 'admin/metricas/rede']) ?>
<div class="metricas">
<?php if ($alertas !== []): ?>
  <section class="inicio-avisos" aria-labelledby="avisos">
    <h2 id="avisos"><?= icone('triangle-alert') ?><?= e(t('metricas.alerta_vagas')) ?></h2>
    <p class="mt-1 text-sm"><?= e(t('metricas.alerta_vagas_texto', ['n' => MetricasService::ALERTA_VAGA_DIAS, 'postos' => implode(', ', $alertas)])) ?></p>
  </section>
<?php endif ?>
  <section class="quadro">
<?php if ($rede === []): ?>
    <p class="fila-vazia"><?= e(t('metricas.sem_dados')) ?></p>
<?php else: ?>
    <?= componente('tabela-metricas', ['etiqueta' => t('metricas.rede'), 'colunas' => [t('metricas.posto'), ...array_map(fn (string $c): string => t("kpi.{$c}"), $chaves), t('metricas.primeira_vaga')], 'linhas' => $linhas]) ?>
<?php endif ?>
  </section>
</div>
<script type="module" src="<?= e(asset('js/admin/metricas.js')) ?>"></script>
