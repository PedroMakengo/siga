<?php
/**
 * @var array<string, mixed> $posto
 * @var list<array<string, mixed>> $resumo
 * @var string $hoje
 */
$lugares = (int) array_sum(array_column($resumo, 'capacidade'));
$ocupados = (int) array_sum(array_column($resumo, 'ocupadas'));
$numeros = ['vagas.dias' => count($resumo), 'vagas.lugares' => $lugares, 'vagas.ocupados' => $ocupados, 'vagas.livres' => max(0, $lugares - $ocupados)];
$linha = static function (array $l): string {
    $data = new DateTimeImmutable($l['data']);
    $texto = t('vagas.de_n', ['ocupados' => (int) $l['ocupadas'], 'lugares' => (int) $l['capacidade']]);

    return '<li><p>' . e(t("dia.{$data->format('N')}")) . '<small>' . $data->format('d/m/Y') . '</small></p>'
        . '<progress value="' . (int) $l['ocupadas'] . '" max="' . max(1, (int) $l['capacidade']) . '" aria-label="' . e($data->format('d/m/Y') . ': ' . $texto) . '"></progress>'
        . '<p class="vagas-n">' . e($texto) . '</p></li>';
};
?>
<div class="posto">
  <?= componente('posto-cabeca', compact('posto', 'separador', 'separadores', 'global', 'pronto')) ?>
  <div class="utente">
    <section class="quadro" aria-labelledby="titulo-vagas">
      <h2 id="titulo-vagas"><?= e(t('vagas.abertas')) ?></h2>
<?php if ($resumo === []): ?>
      <p class="fila-vazia"><?= e(t('vagas.nenhuma')) ?><br><?= e(t('vagas.nenhuma_texto')) ?></p>
<?php else: ?>
      <dl class="utente-numeros">
<?php foreach ($numeros as $chave => $valor): ?>
        <div><dt><?= e(t($chave)) ?></dt><dd><?= e(number_format($valor, 0, ',', ' ')) ?></dd></div>
<?php endforeach ?>
      </dl>
      <ol class="vagas-dias"><?= implode('', array_map($linha, array_slice($resumo, 0, 10))) ?></ol>
<?php if (count($resumo) > 10): ?>
      <details class="utente-mais"><summary><?= e(t('vagas.ver_mais', ['n' => count($resumo) - 10])) ?></summary><ol class="vagas-dias"><?= implode('', array_map($linha, array_slice($resumo, 10))) ?></ol></details>
<?php endif ?>
<?php endif ?>
    </section>
    <form id="form-vagas" class="quadro vagas-gerar" data-posto="<?= (int) $posto['id'] ?>" novalidate>
      <h2><?= e(t('vagas.gerar')) ?></h2>
      <p class="equipa-nota"><?= e(t('vagas.ajuda')) ?></p>
      <?= componente('campo', ['nome' => 'de', 'etiqueta' => t('vagas.de'), 'tipo' => 'date', 'valor' => $hoje, 'atributos' => ['min' => $hoje]]) ?>
      <?= componente('campo', ['nome' => 'ate', 'etiqueta' => t('vagas.ate'), 'tipo' => 'date', 'valor' => date('Y-m-d', strtotime("{$hoje} +30 days")), 'atributos' => ['min' => $hoje]]) ?>
      <p data-resultado role="status" class="balcao-nota"></p>
      <?= componente('button', ['texto' => t('vagas.previsualizar'), 'variante' => 'outline', 'atributos' => ['type' => 'submit', 'value' => 'simular']]) ?>
      <?= componente('button', ['texto' => t('vagas.gerar'), 'atributos' => ['type' => 'submit', 'value' => 'gerar', 'disabled' => true]]) ?>
    </form>
  </div>
</div>
<script type="application/json" id="textos-vagas"><?= json_encode([
    'nada' => t('vagas.nada'), 'criar' => t('vagas.vao_criar'), 'acertar' => t('vagas.vao_acertar'), 'conflitos' => t('vagas.conflitos'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script type="module" src="<?= e(asset('js/admin/vagas.js')) ?>"></script>
