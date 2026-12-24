<?php
/**
 * @var array<string, mixed> $posto
 * @var list<array<string, mixed>> $balcoes
 * @var array<int, string> $servicos os que o posto presta
 */
$base = "admin/postos/{$posto['id']}/balcoes";
$campos = componente('campo', ['nome' => 'numero', 'etiqueta' => t('balcao.numero'), 'atributos' => ['required' => true, 'maxlength' => 10]])
    . '<fieldset data-campo="servicos"><legend class="mb-1 text-sm font-medium">' . e(t('balcao.servicos')) . '</legend><div class="relative max-h-64 overflow-y-auto">';
foreach ($servicos as $id => $nome) {
    $campos .= '<label class="flex min-h-11 items-center gap-3 text-sm"><input type="checkbox" class="input" name="servicos[]" value="' . $id . '" checked><span>' . e($nome) . '</span></label>';
}
$campos .= '</div><div role="alert" data-erro class="text-destructive"></div></fieldset>';
?>
<div class="posto">
  <?= componente('posto-cabeca', compact('posto', 'separador', 'separadores', 'global', 'pronto')) ?>
<?php if ($servicos === []): ?>
  <?= componente('alert', ['titulo' => t('balcao.sem_servicos'), 'tipo' => 'aviso']) ?>
<?php endif ?>
  <section class="quadro" aria-labelledby="titulo-balcoes">
    <div class="posto-topo">
      <h2 id="titulo-balcoes"><?= e(t('balcao.titulo')) ?></h2>
      <?= componente('abrir-formulario', ['dialogo' => 'form-balcao', 'api' => $base, 'titulo' => t('balcao.novo'), 'texto' => t('balcao.novo')]) ?>
    </div>
<?php if ($balcoes === []): ?>
    <p class="fila-vazia"><?= e(t('balcao.nenhum')) ?></p>
<?php else: ?>
    <ul class="posto-balcoes">
<?php foreach ($balcoes as $balcao): $activo = (int) $balcao['activo'] === 1; ?>
      <li<?= $activo ? '' : ' data-inactivo' ?>>
        <p class="posto-numero"><?= e($balcao['numero']) ?><?php if (!$activo): ?><?= componente('activo', ['activo' => false]) ?><?php endif ?></p>
        <p class="posto-atende"><?= e($balcao['servicos'] === [] ? t('balcao.nao_atende') : (count($balcao['servicos']) === count($servicos) ? t('balcao.todos') : implode(', ', array_intersect_key($servicos, array_flip($balcao['servicos']))))) ?></p>
        <div>
          <?= componente('abrir-formulario', ['dialogo' => 'form-balcao', 'api' => "{$base}/{$balcao['id']}", 'titulo' => t('balcao.editar', ['numero' => $balcao['numero']]), 'texto' => t('admin.editar'), 'valores' => ['numero' => $balcao['numero'], 'servicos' => $balcao['servicos']]]) ?>
          <?= componente('accao', ['api' => "{$base}/{$balcao['id']}/" . ($activo ? 'desactivar' : 'activar'), 'texto' => t($activo ? 'admin.desactivar' : 'admin.activar'), 'sobre' => t('balcao.balcao') . ' ' . $balcao['numero']]) ?>
        </div>
      </li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </section>
</div>
<?= componente('dialogo-formulario', ['id' => 'form-balcao', 'campos' => $campos]) ?>
