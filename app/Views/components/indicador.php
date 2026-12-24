<?php
/**
 * Um indicador com a meta e o valor do período anterior: em destaque no topo, ou numa linha com a explicação.
 *
 * @var string $chave de Indicadores::LISTA
 * @var array{valor: ?float, anterior: ?float, cumpre: ?bool} $kpi
 * @var bool|null $destaque
 */
use App\Modules\Metricas\Services\Indicadores;

[$unidade, $bom, $minimo, $maximo] = Indicadores::LISTA[$chave];
$n = static fn (float|int $v): string => str_replace(',0', '', Indicadores::formatar($unidade, (float) $v)); // as metas são números redondos
$texto = Indicadores::texto($chave, $kpi['valor']);
$antes = Indicadores::texto($chave, $kpi['anterior']);
$meta = match (true) {
    $minimo !== null && $maximo !== null => t('metricas.meta_entre', ['de' => $n($minimo), 'ate' => $n($maximo)]),
    $minimo !== null => t('metricas.meta_minima', ['n' => $n($minimo)]),
    $maximo !== null => t('metricas.meta_maxima', ['n' => $n($maximo)]),
    default => null,
};
[$seta, $sentido, $sinal] = match (true) {
    $kpi['valor'] === null || $kpi['anterior'] === null => [null, '', 0],
    $texto === $antes => ['minus', 'igual', 0],
    $kpi['valor'] > $kpi['anterior'] => ['trending-up', 'subiu', 1],
    default => ['trending-down', 'desceu', -1],
};
$tom = $sinal * $bom === 0 ? '' : ($sinal === $bom ? ' data-tom="bom"' : ' data-tom="mau"');
$destaque ??= false;
?>
<div<?= $destaque ? '' : ' class="metrica"' ?>>
  <dt><?= e(t("kpi.{$chave}")) ?><?php if (!$destaque): ?><small><?= e(t("kpi.ajuda_{$chave}")) ?></small><?php endif ?></dt>
  <dd class="<?= $destaque ? 'inicio-valor' : 'metrica-valor' ?>"><?= e($texto) ?></dd>
<?php if ($meta !== null || $kpi['anterior'] !== null): ?>
  <dd class="metrica-notas">
<?php if ($meta !== null): ?>
    <span<?= $kpi['cumpre'] === null ? '' : ($kpi['cumpre'] ? ' data-tom="bom"' : ' data-tom="mau"') ?>><?php if ($kpi['cumpre'] !== null): ?><?= icone($kpi['cumpre'] ? 'circle-check' : 'triangle-alert') ?><span class="sr-only"><?= e(t($kpi['cumpre'] ? 'metricas.cumpre' : 'metricas.nao_cumpre')) ?>.</span><?php endif ?><?= e($meta) ?></span>
<?php endif ?>
<?php if ($kpi['anterior'] !== null): ?>
    <span<?= $tom ?>><?php if ($seta !== null): ?><?= icone($seta) ?><span class="sr-only"><?= e(t("metricas.{$sentido}")) ?>.</span><?php endif ?><?= e(t('metricas.antes', ['valor' => $antes])) ?></span>
<?php endif ?>
  </dd>
<?php endif ?>
</div>
