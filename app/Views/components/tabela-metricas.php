<?php
/**
 * Tabela que se ordena ao tocar no título de uma coluna (js/core/ordenar.js).
 *
 * @var string $etiqueta
 * @var list<string> $colunas títulos; a primeira é a do nome
 * @var list<array{0: string, 1: array<int, array{valor: float|int|null, texto: string, mau?: bool}>, 2?: ?string, 3?: ?string}> $linhas nome, células, nota e ligação
 */
?>
<div class="metricas-tabela" tabindex="0" role="group" aria-label="<?= e($etiqueta) ?>">
  <table class="table" data-ordenar>
    <thead><tr><?php foreach ($colunas as $c): ?><th scope="col"><?= e($c) ?></th><?php endforeach ?></tr></thead>
    <tbody>
<?php foreach ($linhas as $linha): [$nome, $celulas] = $linha; ?>
      <tr>
        <th scope="row"><?= ($linha[3] ?? null) === null ? e($nome) : '<a href="' . e(url($linha[3])) . '">' . e($nome) . '</a>' ?><?php if (($linha[2] ?? null) !== null): ?><small><?= e($linha[2]) ?></small><?php endif ?></th>
<?php foreach ($celulas as $c): ?>
        <td data-valor="<?= e($c['valor'] === null ? '' : (string) $c['valor']) ?>"><?php if ($c['mau'] ?? false): ?><span data-tom="mau"><?= icone('triangle-alert') ?><span class="sr-only"><?= e(t('metricas.nao_cumpre')) ?>:</span><?= e($c['texto']) ?></span><?php else: ?><?= e($c['texto']) ?><?php endif ?></td>
<?php endforeach ?>
      </tr>
<?php endforeach ?>
    </tbody>
  </table>
</div>
