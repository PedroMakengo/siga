<?php
/**
 * Um relatório de cada vez: escolhe-se, acertam-se as datas e descarrega-se (js/admin/relatorios.js).
 *
 * @var array<string, array{list<string>, ?string}> $tipos
 * @var array<int, string> $postos
 * @var array<int, string> $servicos
 * @var list<array<string, mixed>> $exportacoes
 * @var bool $pedido
 */
$icones = ['agenda' => 'calendar-days', 'atendimentos' => 'ticket', 'postos' => 'building-2', 'funcionarios' => 'id-card', 'medicos' => 'stethoscope', 'faltas' => 'calendar-x', 'mensal' => 'chart-column'];
$nomes = ['pdf' => 'PDF', 'xlsx' => 'Excel', 'csv' => 'CSV'];
$dia = static fn (string $quando): string => date('Y-m-d', (int) strtotime($quando));
$hoje = $dia('today');
$inicio = $dia('-29 days');
$atalhos = [
    '7dias' => [$dia('-6 days'), $hoje], '30dias' => [$inicio, $hoje],
    'este_mes' => [$dia('first day of this month'), $hoje], 'mes_passado' => [$dia('first day of last month'), $dia('last day of last month')],
];
$primeiro = array_key_first($tipos);
?>
<div class="relatorios">
  <div class="quadro relatorios-lista">
<?php foreach ($tipos as $tipo => [$formatos]): $id = static fn (string $campo): string => "{$tipo}-{$campo}"; ?>
    <details name="relatorio" id="relatorio-<?= $tipo ?>"<?= $tipo === $primeiro ? ' open' : '' ?>>
      <summary>
        <span class="relatorio-icone"><?= icone($icones[$tipo]) ?></span>
        <span class="fila-quem"><strong><?= e(t("relatorio.{$tipo}")) ?></strong><small><?= e(t("relatorio.{$tipo}_texto")) ?></small></span>
        <span class="relatorio-formatos"><?= e(implode(' · ', array_map(static fn (string $f): string => $nomes[$f], $formatos))) ?></span>
        <?= icone('chevron-right') ?>
      </summary>
      <form data-relatorio data-falhou="<?= e(t('relatorio.falhou')) ?>" data-feito="<?= e(t('relatorio.descarregado')) ?>" action="<?= e(url("api/v1/admin/relatorios/{$tipo}.{$formatos[0]}")) ?>">
<?php if (!in_array($tipo, ['agenda', 'mensal'], true)): ?>
        <div class="relatorio-atalhos" role="group" aria-label="<?= e(t('metricas.periodo')) ?>" hidden>
<?php foreach ($atalhos as $nome => [$de, $ate]): ?>
          <button type="button" data-de="<?= $de ?>" data-ate="<?= $ate ?>" aria-pressed="false"><?= e(t("metricas.periodo_{$nome}")) ?></button>
<?php endforeach ?>
        </div>
<?php endif ?>
        <div class="relatorio-campos">
<?php if ($tipo === 'agenda'): ?>
          <?= componente('campo', ['nome' => 'data', 'id' => $id('data'), 'etiqueta' => t('relatorio.dia'), 'tipo' => 'date', 'valor' => $hoje, 'atributos' => ['required' => true]]) ?>
<?php elseif ($tipo === 'mensal'): ?>
          <?= componente('campo', ['nome' => 'mes', 'id' => $id('mes'), 'etiqueta' => t('relatorio.mes'), 'tipo' => 'month', 'valor' => date('Y-m', (int) strtotime('first day of last month')), 'atributos' => ['required' => true, 'placeholder' => 'AAAA-MM']]) ?>
<?php else: ?>
          <?= componente('campo', ['nome' => 'de', 'id' => $id('de'), 'etiqueta' => t('metricas.de'), 'tipo' => 'date', 'valor' => $inicio, 'atributos' => ['required' => true]]) ?>
          <?= componente('campo', ['nome' => 'ate', 'id' => $id('ate'), 'etiqueta' => t('metricas.ate'), 'tipo' => 'date', 'valor' => $hoje, 'atributos' => ['required' => true]]) ?>
<?php endif ?>
<?php if (count($postos) > 1 || $tipo === 'agenda'): ?>
          <?= componente('campo', ['nome' => 'posto_id', 'id' => $id('posto'), 'etiqueta' => t('metricas.posto'), 'opcoes' => ($tipo === 'agenda' ? [] : ['' => t('metricas.todos_postos')]) + $postos]) ?>
<?php endif ?>
<?php if (in_array($tipo, ['atendimentos', 'faltas'], true)): ?>
          <?= componente('campo', ['nome' => 'servico_id', 'id' => $id('servico'), 'etiqueta' => t('metricas.servico'), 'opcoes' => ['' => t('metricas.todos_servicos')] + $servicos]) ?>
<?php endif ?>
        </div>
        <div class="relatorio-botoes">
<?php foreach ($formatos as $i => $formato): ?>
          <?= componente('button', ['texto' => t('relatorio.descarregar', ['formato' => $nomes[$formato]]), 'variante' => $i === 0 ? null : 'outline', 'icone' => 'download', 'atributos' => ['type' => 'submit', 'formaction' => url("api/v1/admin/relatorios/{$tipo}.{$formato}")]]) ?>
<?php endforeach ?>
        </div>
      </form>
    </details>
<?php endforeach ?>
  </div>
  <div class="relatorios-lado">
    <section class="quadro" id="pedidos" aria-labelledby="pedidos-titulo">
      <h2 id="pedidos-titulo"><?= e(t('relatorio.pedidos')) ?></h2>
<?php if ($pedido): ?>
      <p class="balcao-nota" role="status"><?= e(t('relatorio.em_preparacao')) ?></p>
<?php endif ?>
<?php if ($exportacoes === []): ?>
      <p class="quadro-vazio"><?= e(t('relatorio.sem_pedidos')) ?></p>
<?php else: ?>
      <ul class="fila-lista">
<?php foreach ($exportacoes as $x): $f = json_decode($x['filtros'], true); ?>
        <li>
          <p class="fila-quem"><strong><?= e(t("relatorio.{$x['tipo']}")) ?></strong><small><?= e(date('d/m/Y', (int) strtotime($f['de'])) . ' – ' . date('d/m/Y', (int) strtotime($f['ate']))) ?></small><?php if ($x['estado'] !== 'PRONTA'): ?><small<?= $x['estado'] === 'FALHOU' ? ' data-falta' : '' ?>><?= e(t("relatorio.pedido_{$x['estado']}")) ?></small><?php endif ?></p>
<?php if ($x['estado'] === 'PRONTA'): ?>
          <a class="btn" data-variant="outline" data-size="sm" href="<?= e(url("api/v1/admin/relatorios/pedidos/{$x['id']}")) ?>" aria-label="<?= e(t('relatorio.descarregar', ['formato' => t("relatorio.{$x['tipo']}")])) ?>"><?= icone('download') ?><?= e($nomes[$x['formato']]) ?></a>
<?php endif ?>
        </li>
<?php endforeach ?>
      </ul>
      <p class="quadro-nota"><?= e(t('relatorio.guardados')) ?></p>
<?php endif ?>
    </section>
    <p class="relatorios-aviso"><?= icone('shield') ?><span><?= e(t('relatorio.explicacao')) ?></span></p>
  </div>
</div>
<script type="module" src="<?= e(asset('js/admin/relatorios.js')) ?>"></script>
