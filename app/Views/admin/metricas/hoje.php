<?php
/**
 * Início do gestor: o que precisa de atenção, os números do dia, os balcões ou os postos, e as filas (js/admin/hoje.js).
 *
 * @var array<int, string> $postos
 * @var int|null $posto
 * @var array<string, mixed> $hoje de TempoRealService
 * @var array<string, array<string, mixed>> $semana
 */
use App\Modules\Metricas\Services\Grafico;
use App\Modules\Metricas\Services\TempoRealService;
use App\Shared\Formatos;

$meta = TempoRealService::META_ESPERA;
$horas = array_map(static fn (int $h): string => sprintf('%02d:00', $h), array_keys($hoje['horas']));
$movimento = [
    t('metricas.marcados') => array_column($hoje['horas'], 'marcados'),
    t('metricas.sem_marcacao') => array_column($hoje['horas'], 'walkins'),
    t('metricas.atendidos_hora') => array_column($hoje['horas'], 'atendidos'),
];
$n = static fn (string $d): string => date('N', (int) strtotime($d));
$dias = array_map(fn (string $d): string => t("dia_curto.{$n($d)}") . ' ' . date('d/m', (int) strtotime($d)), array_keys($semana));
$atendidos = [t('kpi.atendimentos') => array_map(static fn (array $d): int => (int) $d['kpi']['atendimentos'], array_values($semana))];

$agenda = $posto !== null && in_array('agenda.ver', funcionario_actual()['permissoes'] ?? [], true) ? "admin/agenda?posto_id={$posto}" : null;
$min = static fn (?int $minutos): string => $minutos === null ? '–' : t('unidade.min', ['n' => $minutos]);
// nome => [valor, nota, a nota é um aviso, ligação]
$numeros = [
    'em_espera' => [$hoje['em_espera'], $hoje['antiga'] === null ? t('metricas.ninguem') : t('metricas.mais_antiga', ['n' => $hoje['antiga']]), false, null],
    'espera_agora' => [$min($hoje['espera']), t('metricas.meta_maxima', ['n' => $min($meta)]), ($hoje['espera'] ?? 0) > $meta, null],
    'atendidos' => [$hoje['atendidos'], t('metricas.ultima_hora', ['n' => $hoje['ultima_hora']]), false, null],
    'marcados' => [$hoje['marcados'], t('metricas.por_chegar', ['n' => $hoje['por_chegar']]), false, $agenda],
    'faltas_hoje' => [$hoje['faltas'], $hoje['marcados'] === 0 ? '' : t('metricas.dos_marcados', ['n' => (int) round(100 * $hoje['faltas'] / $hoje['marcados'])]), false, $agenda === null || $hoje['faltas'] === 0 ? null : "{$agenda}&estado=FALTOU"],
    'balcoes' => [t('metricas.balcoes_de', ['abertos' => $hoje['balcoes_abertos'], 'total' => $hoje['balcoes']]), $hoje['balcoes_pausa'] === 0 ? '' : t('metricas.balcoes_pausa', ['n' => $hoje['balcoes_pausa']]), false, null],
];
$avisos = array_slice($hoje['alertas'], 0, 5);
?>
<div class="inicio-topo">
  <h2><?= e(Formatos::dia(date('Y-m-d'))) ?></h2>
<?php if (count($postos) > 1): ?>
  <form data-posto>
    <select class="select" name="posto_id" aria-label="<?= e(t('metricas.posto')) ?>">
<?php foreach (['' => t('metricas.todos_postos')] + $postos as $id => $nome): ?>
      <option value="<?= e((string) $id) ?>"<?= $id === ($posto ?? '') ? ' selected' : '' ?>><?= e($nome) ?></option>
<?php endforeach ?>
    </select>
    <button type="submit" class="btn" data-variant="outline"><?= e(t('filtro.aplicar')) ?></button>
  </form>
<?php endif ?>
  <p class="recepcao-sinal" id="hoje-sinal" data-sinal="ligado" role="status" data-ligado="<?= e(t('metricas.em_directo')) ?>" data-desligado="<?= e(t('metricas.sem_ligacao')) ?>"><?= e(t('metricas.em_directo')) ?></p>
</div>
<div id="hoje" data-posto="<?= e($posto) ?>">
<?php if ($avisos === []): ?>
  <p class="inicio-calmo"><?= icone('circle-check') ?><?= e(t('metricas.tudo_bem', ['meta' => $meta])) ?></p>
<?php else: ?>
  <section class="inicio-avisos" aria-labelledby="avisos">
    <h2 id="avisos"><?= icone('triangle-alert') ?><?= e(t('metricas.atencao')) ?></h2>
    <ul>
<?php foreach ($avisos as $a): ?>
      <li><?php if ($posto === null): ?><a href="<?= e(url("admin?posto_id={$a['posto']}")) ?>"><?= e($a['nome']) ?></a> <?php endif ?><?= e(t("metricas.alerta_{$a['tipo']}", ['n' => $a['n'], 'servico' => (string) $a['servico'], 'antiga' => $a['antiga'], 'meta' => $meta])) ?></li>
<?php endforeach ?>
<?php if (count($hoje['alertas']) > count($avisos)): ?>
      <li><?= e(t('metricas.alertas_mais', ['n' => count($hoje['alertas']) - count($avisos)])) ?></li>
<?php endif ?>
    </ul>
  </section>
<?php endif ?>
  <dl class="inicio-numeros" aria-label="<?= e(t('metricas.numeros')) ?>">
<?php foreach ($numeros as $nome => [$valor, $nota, $passou, $ligacao]): $etiqueta = e(t("metricas.{$nome}")); ?>
    <div>
      <dt><?= $ligacao === null ? $etiqueta : '<a href="' . e(url($ligacao)) . "\">{$etiqueta}</a>" ?></dt>
      <dd class="inicio-valor" data-numero="<?= $nome ?>"><?= e((string) $valor) ?></dd>
<?php if ($nota !== ''): ?>
      <dd<?= $passou ? ' data-passou' : '' ?>><?= e($nota) ?></dd>
<?php endif ?>
    </div>
<?php endforeach ?>
  </dl>
  <div class="inicio-grelha">
    <div class="inicio-listas">
<?php if ($posto === null): ?>
      <section class="quadro" aria-labelledby="postos">
        <h2 id="postos"><?= e(t('metricas.ranking_postos')) ?></h2>
        <ul class="inicio-lista" tabindex="0" aria-labelledby="postos">
<?php foreach ($hoje['postos'] as $p): ?>
          <li>
            <p class="fila-quem"><a href="<?= e(url("admin?posto_id={$p['id']}")) ?>"><?= e($p['nome']) ?></a><small><?= e(t('metricas.balcoes')) ?>: <?= e(t('metricas.balcoes_de', ['abertos' => $p['abertos'], 'total' => $p['balcoes']])) ?></small></p>
            <p class="inicio-quantos"><?= $p['em_espera'] ?><small<?= ($p['antiga'] ?? 0) > $meta ? ' data-falta' : '' ?>><?= e($p['antiga'] === null ? t('metricas.em_espera') : t('metricas.mais_antiga', ['n' => $p['antiga']])) ?></small></p>
          </li>
<?php endforeach ?>
        </ul>
      </section>
<?php else: ?>
      <section class="quadro" aria-labelledby="balcoes">
        <h2 id="balcoes"><?= e(t('balcao.titulo')) ?></h2>
        <ul class="inicio-lista" tabindex="0" aria-labelledby="balcoes">
<?php foreach ($hoje['lista'] as $b): ?>
          <li data-estado="<?= e($b['estado']) ?>">
            <span class="inicio-balcao" data-estado="<?= e($b['estado']) ?>"><?= e($b['numero']) ?></span>
            <p class="fila-quem"><strong><?= e($b['funcionario'] ?? t('metricas.balcao_fechado')) ?></strong><small><?= e($b['media'] === null ? t('metricas.atendidos_n', ['n' => $b['atendidos']]) : t('metricas.atendidos_media', ['n' => $b['atendidos'], 'media' => $b['media']])) ?></small></p>
            <?php if ($b['estado'] !== 'fechado'): ?><p class="inicio-estado" data-estado="<?= e($b['estado']) ?>"><?= e(t("metricas.balcao_{$b['estado']}", ['senha' => (string) $b['senha']])) ?></p><?php endif ?>
          </li>
<?php endforeach ?>
        </ul>
      </section>
      <section class="quadro" aria-labelledby="filas">
        <h2 id="filas"><?= e(t('metricas.fila_servico')) ?></h2>
<?php if ($hoje['servicos'] === []): ?>
        <p class="quadro-vazio"><?= e(t('metricas.ninguem')) ?></p>
<?php else: ?>
        <ul class="inicio-lista" tabindex="0" aria-labelledby="filas">
<?php foreach ($hoje['servicos'] as $s): ?>
          <li>
            <p class="fila-quem"><strong><?= e($s['nome']) ?></strong><small<?= $s['balcoes'] === 0 ? ' data-falta' : '' ?>><?= e(t('metricas.balcoes_servico', ['n' => $s['balcoes']])) ?></small></p>
            <p class="inicio-quantos"><?= $s['em_espera'] ?><small<?= $s['antiga'] > $meta ? ' data-falta' : '' ?>><?= e(t('metricas.mais_antiga', ['n' => $s['antiga']])) ?></small></p>
          </li>
<?php endforeach ?>
        </ul>
<?php endif ?>
      </section>
<?php endif ?>
    </div>
    <div>
      <section class="quadro">
<?php if ($horas === []): ?>
        <h2><?= e(t('metricas.por_hora_hoje')) ?></h2>
        <p class="fila-vazia"><?= e(t('metricas.sem_movimento')) ?></p>
<?php else: ?>
        <?= componente('grafico', ['titulo' => t('metricas.por_hora_hoje'), 'svg' => Grafico::colunas($horas, $movimento), 'coluna' => t('metricas.hora'), 'rotulos' => $horas, 'series' => $movimento]) ?>
<?php endif ?>
      </section>
      <section class="quadro">
<?php if (array_sum($atendidos[t('kpi.atendimentos')]) === 0): ?>
        <h2><?= e(t('metricas.ultimos_dias')) ?></h2>
        <p class="quadro-vazio"><?= e(t('metricas.sem_dados')) ?></p>
<?php else: ?>
        <?= componente('grafico', ['titulo' => t('metricas.ultimos_dias'), 'svg' => Grafico::colunas($dias, $atendidos), 'coluna' => t('metricas.data'), 'rotulos' => $dias, 'series' => $atendidos]) ?>
<?php endif ?>
      </section>
    </div>
  </div>
</div>
<script type="module" src="<?= e(asset('js/admin/hoje.js')) ?>"></script>
