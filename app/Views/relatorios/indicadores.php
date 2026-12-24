<?php
/**
 * @var array<string, ?float> $actual
 * @var array<string, ?float> $antes
 */
use App\Modules\Metricas\Services\Indicadores;
?>
<table>
  <thead><tr><th><?= e(t('relatorio.indicador')) ?></th><th class="n"><?= e(t('relatorio.folha_periodo')) ?></th><th class="n"><?= e(t('relatorio.folha_anterior')) ?></th><th style="padding-left: 6mm"><?= e(t('relatorio.meta')) ?></th></tr></thead>
  <tbody>
<?php foreach (Indicadores::LISTA as $chave => [$unidade, , $minimo, $maximo]): $cumpre = Indicadores::cumpre($chave, $actual[$chave]); ?>
    <tr><td><?= e(t("kpi.{$chave}")) ?></td><td class="n"><strong><?= e(Indicadores::texto($chave, $actual[$chave])) ?></strong></td><td class="n"><?= e(Indicadores::texto($chave, $antes[$chave] ?? null)) ?></td>
      <td style="padding-left: 6mm"><?= $cumpre === null ? '' : e(t($cumpre ? 'metricas.cumpre' : 'metricas.nao_cumpre')) . ' <span class="leve">(' . ($minimo !== null ? '≥ ' . e(Indicadores::formatar($unidade, $minimo)) : '') . ($minimo !== null && $maximo !== null ? ', ' : '') . ($maximo !== null ? '≤ ' . e(Indicadores::formatar($unidade, $maximo)) : '') . ')</span>' ?></td></tr>
<?php endforeach ?>
  </tbody>
</table>
