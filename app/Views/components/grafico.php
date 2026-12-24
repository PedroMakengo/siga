<?php
/**
 * Um gráfico do serviço Grafico, com título, legenda e os mesmos valores numa tabela.
 *
 * @var string $titulo
 * @var string $svg
 * @var string $coluna título da primeira coluna da tabela
 * @var list<string> $rotulos
 * @var array<string, list<int|float|null>> $series
 * @var string|null $unidade
 * @var string|null $ajuda
 * @var bool|null $legenda
 */
use App\Modules\Metricas\Services\Indicadores;

$unidade ??= 'numero';
?>
<figure class="min-w-0">
  <figcaption class="font-semibold"><?= e($titulo) ?></figcaption>
<?php if (isset($ajuda)): ?>
  <p class="text-sm text-muted-foreground"><?= e($ajuda) ?></p>
<?php endif ?>
<?php if (($legenda ?? true) && count($series) > 1): ?>
  <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
<?php foreach (array_keys($series) as $i => $nome): ?>
    <li class="flex items-center gap-2"><svg class="size-3" viewBox="0 0 12 12" aria-hidden="true"><rect class="g-serie-<?= $i ?>" width="12" height="12" rx="3"/></svg><?= e($nome) ?></li>
<?php endforeach ?>
  </ul>
<?php endif ?>
  <div class="mt-3 overflow-x-auto pb-1" tabindex="0" role="group" aria-label="<?= e($titulo) ?>"><div class="grafico"><?= $svg ?></div></div>
  <details class="mt-2 text-sm">
    <summary class="cursor-pointer text-muted-foreground"><?= e(t('metricas.ver_tabela')) ?></summary>
    <div class="table-container mt-2 max-h-80 overflow-y-auto" tabindex="0" role="group" aria-label="<?= e($titulo) ?>">
      <table class="table">
        <thead><tr><th scope="col"><?= e($coluna) ?></th><?php foreach (array_keys($series) as $nome): ?><th scope="col" class="text-right"><?= e($nome) ?></th><?php endforeach ?></tr></thead>
        <tbody>
<?php foreach ($rotulos as $i => $rotulo): ?>
          <tr><th scope="row" class="font-normal"><?= e($rotulo) ?></th><?php foreach ($series as $valores): ?><td class="text-right tabular-nums"><?= e(($valores[$i] ?? null) === null ? '–' : Indicadores::formatar($unidade, (float) $valores[$i])) ?></td><?php endforeach ?></tr>
<?php endforeach ?>
        </tbody>
      </table>
    </div>
  </details>
</figure>
