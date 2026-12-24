<?php /** @var list<array<string, mixed>> $postos */ ?>
<ul class="lista-cartoes mt-6">
<?php foreach ($postos as $posto): ?>
  <li data-provincia="<?= e($posto['provincia']) ?>"><a href="<?= e(url('postos/' . mb_strtolower($posto['codigo']))) ?>">
    <span class="min-w-0">
      <span class="block text-lg font-semibold"><?= e($posto['nome']) ?></span>
      <span class="block text-sm text-muted-foreground"><?= e(t("tipo.{$posto['tipo']}") . " · {$posto['municipio']}, {$posto['provincia']}") ?></span>
      <span class="mt-2 block text-sm font-medium"><span class="ponto-estado"<?= $posto['horario_hoje'] !== null ? ' data-aberto' : '' ?>></span><?= e(match (true) {
          $posto['feriado_hoje'] !== null => t('catalogo.fechado_feriado', ['feriado' => $posto['feriado_hoje']]),
          $posto['horario_hoje'] === null => t('catalogo.fechado_hoje'),
          default => t('catalogo.hoje', ['horario' => $posto['horario_hoje']]),
      }) ?></span>
    </span>
    <?= icone('arrow-right', 'ml-auto size-5 shrink-0 text-primary') ?>
  </a></li>
<?php endforeach ?>
</ul>
