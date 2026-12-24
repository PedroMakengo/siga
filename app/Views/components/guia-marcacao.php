<?php
/**
 * A marcação a ser preenchida, ao lado de cada passo. O assistente.js escreve em [data-resumo].
 *
 * @var string|null $posto
 * @var string|null $servico
 * @var bool|null $comMedico
 */
$linhas = ['posto' => ['map-pin', t('marcar.posto'), $posto ?? null], 'servico' => ['file-text', t('servico.titulo'), $servico ?? null]]
    + (($comMedico ?? false) ? ['medico' => ['stethoscope', t('medico.medico'), null]] : []) + ['quando' => ['calendar-days', t('marcar.quando'), null]];
?>
<div class="guia">
  <h2><?= e(t('marcar.resumo')) ?></h2>
  <dl>
<?php foreach ($linhas as $nome => [$icone, $etiqueta, $valor]): ?>
    <div<?= $valor === null ? '' : ' data-cheia' ?>><dt><?= icone($icone) ?><?= e($etiqueta) ?></dt><dd data-resumo="<?= $nome ?>" data-vazio="<?= e(t('marcar.por_escolher')) ?>"><?= e($valor ?? t('marcar.por_escolher')) ?></dd></div>
<?php endforeach ?>
  </dl>
</div>
