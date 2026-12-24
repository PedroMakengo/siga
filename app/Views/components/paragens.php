<?php /** Postos como paragens de uma estrada. @var list<array<string, mixed>> $postos */ ?>
<ol class="paragens">
<?php foreach ($postos as $posto): ?>
  <li data-provincia="<?= e($posto['provincia']) ?>" data-surge><a href="<?= e(url('postos/' . mb_strtolower($posto['codigo']))) ?>">
    <?= componente('edificio', ['aberto' => $posto['horario_hoje'] !== null]) ?>
    <span class="paragem-texto">
      <span class="paragem-tipo"><?= e(t("tipo.{$posto['tipo']}")) ?></span>
      <span class="paragem-nome"><?= e($posto['nome']) ?></span>
      <span class="paragem-morada"><?= e("{$posto['morada']}, {$posto['municipio']}, {$posto['provincia']}") ?></span>
      <span class="paragem-hoje"><span class="ponto-estado"<?= $posto['horario_hoje'] !== null ? ' data-aberto' : '' ?>></span><?= e(match (true) {
          $posto['feriado_hoje'] !== null => t('catalogo.fechado_feriado', ['feriado' => $posto['feriado_hoje']]),
          $posto['horario_hoje'] === null => t('catalogo.fechado_hoje'),
          default => t('catalogo.hoje', ['horario' => $posto['horario_hoje']]),
      }) ?></span>
    </span>
    <?= icone('arrow-right') ?>
  </a></li>
<?php endforeach ?>
</ol>
