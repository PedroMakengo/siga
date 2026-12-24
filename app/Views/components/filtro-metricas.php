<?php
/**
 * Separadores, períodos habituais e filtros das métricas (js/admin/metricas.js).
 *
 * @var App\Modules\Metricas\Services\Filtro $filtro
 * @var array<int, string> $postos
 * @var array<int, string> $servicos
 * @var string|null $erro
 * @var string $activo
 */
$valores = $filtro->valores();
$provincias = require dirname(__DIR__, 3) . '/config/provincias.php';
$dia = static fn (string $quando): string => date('Y-m-d', (int) strtotime($quando));
$periodos = [
    '7dias' => [$dia('-6 days'), $dia('today')], '30dias' => [$dia('-29 days'), $dia('today')],
    'este_mes' => [$dia('first day of this month'), $dia('today')], 'mes_passado' => [$dia('first day of last month'), $dia('last day of last month')],
];
$para = static fn (string $caminho, array $mais = []): string => $caminho . '?' . http_build_query(array_filter($mais + $valores, static fn (string $v): bool => $v !== ''));
$separadores = ['admin/metricas' => t('metricas.periodo'), 'admin/metricas/rede' => t('metricas.rede')];
$listas = count($postos) > 1 ? [
    'provincia' => [t('campo.provincia'), ['' => t('metricas.todas_provincias')] + array_combine($provincias, $provincias)],
    'posto_id' => [t('metricas.posto'), ['' => t('metricas.todos_postos')] + $postos],
] : [];
$listas['servico_id'] = [t('metricas.servico'), ['' => t('metricas.todos_servicos')] + $servicos];
?>
<div class="metricas-topo">
<?php if (count($postos) > 1): ?>
  <?= componente('separadores', ['etiqueta' => t('admin.metricas'), 'activo' => $para($activo), 'itens' => array_combine(array_map($para, array_keys($separadores)), $separadores)]) ?>
<?php endif ?>
  <nav class="agenda-estados" aria-label="<?= e(t('metricas.periodo')) ?>">
<?php foreach ($periodos as $nome => [$de, $ate]): ?>
    <a href="<?= e(url($para($activo, ['de' => $de, 'ate' => $ate]))) ?>"<?= [$de, $ate] === [$filtro->de, $filtro->ate] ? ' aria-current="true"' : '' ?>><?= e(t("metricas.periodo_{$nome}")) ?></a>
<?php endforeach ?>
  </nav>
</div>
<form class="metricas-filtros" data-filtros aria-label="<?= e(t('agenda.filtros')) ?>">
  <div class="metricas-datas">
    <input type="date" class="input" name="de" value="<?= e($valores['de']) ?>" aria-label="<?= e(t('metricas.de')) ?>">
    <span aria-hidden="true">–</span>
    <input type="date" class="input" name="ate" value="<?= e($valores['ate']) ?>" aria-label="<?= e(t('metricas.ate')) ?>">
  </div>
<?php foreach ($listas as $nome => [$etiqueta, $opcoes]): ?>
  <select class="select" name="<?= $nome ?>" aria-label="<?= e($etiqueta) ?>">
<?php foreach ($opcoes as $valor => $texto): ?>
    <option value="<?= e((string) $valor) ?>"<?= (string) $valor === $valores[$nome] ? ' selected' : '' ?>><?= e($texto) ?></option>
<?php endforeach ?>
  </select>
<?php endforeach ?>
  <button type="submit" class="btn" data-variant="outline"><?= e(t('filtro.aplicar')) ?></button>
</form>
<?php if (($erro ?? null) !== null): ?>
<div class="mt-4"><?= componente('alert', ['titulo' => t('metricas.erro_filtro', ['erro' => $erro]), 'tipo' => 'aviso']) ?></div>
<?php endif ?>
