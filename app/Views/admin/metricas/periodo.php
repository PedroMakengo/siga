<?php
/**
 * @var App\Modules\Metricas\Services\Filtro $filtro
 * @var array<int, string> $postos
 * @var array<int, string> $servicos
 * @var string|null $erro
 * @var array<string, array{valor: ?float, anterior: ?float, cumpre: ?bool}> $resumo
 * @var array<string, array<string, mixed>> $dias
 * @var array<string, array<string, mixed>> $semanas
 * @var array<int, array<int, int>> $porHora
 * @var list<array<string, mixed>> $rankingPostos
 * @var list<array<string, mixed>> $rankingServicos
 * @var list<array<string, mixed>>|null $funcionarios
 * @var list<array<string, mixed>> $medicos
 */
use App\Modules\Metricas\Services\Grafico;
use App\Modules\Metricas\Services\Indicadores;
use App\Modules\Relatorios\Services\RelatorioService;

$destaques = ['atendimentos', 'espera', 'faltas', 'satisfacao'];
$colunas = [
    ['volume' => ['com_marcacao', 'atendimento', 'produtividade'], 'espera' => ['espera_p90', 'pontualidade']],
    ['marcacoes' => ['ocupacao', 'cancelamento', 'antecedencia', 'procura'], 'qualidade' => ['resolucao', 'respostas']],
];
$curta = RelatorioService::curta(...);
$anterior = $filtro->anterior();
$rotulosDias = array_map(static fn (string $d): string => date('d/m', (int) strtotime($d)), array_keys($dias));
$espera = [];
foreach (['espera', 'espera_p90'] as $chave) {
    $espera[t("kpi.{$chave}")] = array_values(array_map(static fn (array $d): ?float => $d['kpi'][$chave], $dias));
}
$atendidos = [
    t('kpi.com_marcacao') => array_values(array_map(static fn (array $d): int => (int) ($d['atendidos_marcacao'] ?? 0), $dias)),
    t('metricas.sem_marcacao') => array_values(array_map(static fn (array $d): int => (int) ($d['atendidos'] ?? 0) - (int) ($d['atendidos_marcacao'] ?? 0), $dias)),
];
$rotulosSemanas = array_map(static fn (string $d): string => date('d/m', (int) strtotime($d)), array_keys($semanas));
$estados = RelatorioService::estados($semanas);
$calor = [];
if ($porHora !== []) {
    $todas = array_merge(...array_map(array_keys(...), $porHora));
    $horas = range(min($todas), max($todas));
    foreach (array_keys($porHora + array_flip(range(0, 4))) as $d) {
        $calor[$d] = array_map(static fn (int $h): int => $porHora[$d][$h] ?? 0, $horas);
    }
    ksort($calor);
    $semana = static fn (int $d): int => $d + 1;
    $nomesDias = array_map(fn (int $d): string => t("dia.{$semana($d)}"), array_keys($calor));
    $rotulosHoras = array_map(static fn (int $h): string => "{$h}h", $horas);
}

$kpi = static fn (string $chave, array $linha): array => ['valor' => $linha['kpi'][$chave], 'texto' => Indicadores::texto($chave, $linha['kpi'][$chave]), 'mau' => Indicadores::cumpre($chave, $linha['kpi'][$chave]) === false];
$numero = static fn (float|int|null $v, int $casas = 0): array => ['valor' => $v, 'texto' => $v === null ? '–' : number_format($v, $casas, ',', ' ')];
$min = static fn (float|int|null $v): array => ['valor' => $v, 'texto' => $v === null ? '–' : Indicadores::formatar('min', (float) $v)];
$tabelas = [];
if (count($rankingPostos) > 1) {
    $chaves = ['atendimentos', 'espera', 'ocupacao', 'satisfacao'];
    $tabelas['postos'] = [[t('metricas.posto'), ...array_map(fn (string $c): string => t("kpi.{$c}"), $chaves)],
        array_map(static fn (array $p): array => [$p['nome'], array_map(static fn (string $c): array => $kpi($c, $p), $chaves)], $rankingPostos)];
}
$tabelas['servicos'] = [[t('metricas.servico'), t('metricas.marcacoes'), t('metricas.sem_marcacao'), t('kpi.faltas'), t('kpi.atendimento'), t('metricas.duracao_prevista')],
    array_map(static fn (array $s): array => [$s['nome'], [$numero($s['marcacoes']), $numero($s['walkins']), $kpi('faltas', $s), $kpi('atendimento', $s), ['valor' => $s['duracao'], 'texto' => $s['duracao'] === null ? '–' : t('unidade.min', ['n' => $s['duracao']])]]], $rankingServicos)];
if (($funcionarios ?? []) !== []) {
    $tabelas['funcionarios'] = [[t('metricas.funcionario'), t('coluna.atendidos'), t('metricas.tempo_medio'), t('metricas.horas_balcao'), t('metricas.horas_pausa'), t('metricas.por_hora')],
        array_map(static fn (array $f): array => [$f['nome'], [$numero($f['atendidos']), $min($f['atendimento']), $numero($f['horas'], 1), $numero($f['pausa_horas'], 1), $numero($f['produtividade'], 1)]], $funcionarios)];
}
if ($medicos !== []) {
    $pct = static fn (?float $v): array => ['valor' => $v, 'texto' => $v === null ? '–' : Indicadores::formatar('pct', $v)];
    $tabelas = ['medicos' => [[t('medico.medico'), t('metricas.marcacoes'), t('coluna.atendidos'), t('kpi.faltas'), t('kpi.ocupacao'), t('kpi.espera'), t('metricas.tempo_medio')],
        array_map(static fn (array $m): array => [$m['nome'], [$numero($m['marcacoes']), $numero($m['atendidos']), $pct($m['faltas']), $pct($m['ocupacao']), $min($m['espera']), $min($m['atendimento'])]], $medicos)]] + $tabelas;
}
$vazio = ($resumo['atendimentos']['valor'] ?? 0) == 0 && $rankingPostos === [];
?>
<?= componente('filtro-metricas', ['filtro' => $filtro, 'postos' => $postos, 'servicos' => $servicos, 'erro' => $erro, 'activo' => 'admin/metricas']) ?>
<?php if ($vazio): ?>
<section class="quadro mt-4"><p class="fila-vazia"><?= e(t('metricas.sem_dados')) ?></p></section>
<?php else: ?>
<div class="metricas">
  <dl class="inicio-numeros metricas-destaque">
<?php foreach ($destaques as $chave): ?>
    <?= componente('indicador', ['chave' => $chave, 'kpi' => $resumo[$chave], 'destaque' => true]) ?>
<?php endforeach ?>
  </dl>
  <div class="metricas-graficos">
    <section class="quadro"><?= componente('grafico', ['titulo' => t('metricas.grafico_atendimentos'), 'svg' => Grafico::colunas($rotulosDias, $atendidos, 'numero', true), 'coluna' => t('metricas.data'), 'rotulos' => $rotulosDias, 'series' => $atendidos]) ?></section>
    <section class="quadro"><?= componente('grafico', ['titulo' => t('metricas.grafico_espera'), 'svg' => Grafico::linhas($rotulosDias, $espera, 'min', Indicadores::LISTA['espera'][3], t('metricas.meta')), 'coluna' => t('metricas.data'), 'rotulos' => $rotulosDias, 'series' => $espera, 'unidade' => 'min']) ?></section>
    <section class="quadro"><?= componente('grafico', ['titulo' => t('metricas.grafico_estados'), 'svg' => Grafico::colunas($rotulosSemanas, $estados, 'numero', true), 'coluna' => t('metricas.semana_de'), 'rotulos' => $rotulosSemanas, 'series' => $estados]) ?></section>
<?php if ($calor !== []): ?>
    <section class="quadro"><?= componente('grafico', ['titulo' => t('metricas.grafico_calor'), 'ajuda' => t('metricas.grafico_calor_ajuda'), 'svg' => Grafico::calor($nomesDias, $rotulosHoras, array_values($calor)), 'coluna' => t('metricas.hora'), 'rotulos' => $rotulosHoras,
        'series' => array_combine($nomesDias, array_values($calor)), 'legenda' => false]) ?></section>
<?php endif ?>
  </div>
  <div class="metricas-graficos">
<?php foreach ($colunas as $grupos): ?>
    <div>
<?php foreach ($grupos as $grupo => $chaves): ?>
      <section class="quadro" aria-labelledby="kpi-<?= $grupo ?>">
        <h2 id="kpi-<?= $grupo ?>"><?= e(t("kpi.grupo_{$grupo}")) ?></h2>
        <dl class="metrica-lista">
<?php foreach ($chaves as $chave): ?>
          <?= componente('indicador', ['chave' => $chave, 'kpi' => $resumo[$chave]]) ?>
<?php endforeach ?>
        </dl>
      </section>
<?php endforeach ?>
    </div>
<?php endforeach ?>
  </div>
  <section class="quadro" data-partes>
<?php if (count($tabelas) > 1): ?>
    <div class="tabs" role="group" aria-label="<?= e(t('metricas.comparar')) ?>" hidden>
<?php foreach (array_keys($tabelas) as $i => $nome): ?>
      <button type="button" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>" aria-controls="tabela-<?= $nome ?>"><?= e(t("metricas.ranking_{$nome}")) ?></button>
<?php endforeach ?>
    </div>
<?php endif ?>
<?php foreach ($tabelas as $nome => [$titulos, $linhas]): ?>
    <div id="tabela-<?= $nome ?>" data-parte>
      <h2><?= e(t("metricas.ranking_{$nome}")) ?></h2>
      <?= componente('tabela-metricas', ['etiqueta' => t("metricas.ranking_{$nome}"), 'colunas' => $titulos, 'linhas' => $linhas]) ?>
    </div>
<?php endforeach ?>
  </section>
  <p class="text-xs text-muted-foreground"><?= e(t('metricas.comparacao', ['de' => $curta($filtro->de), 'ate' => $curta($filtro->ate), 'antes_de' => $curta($anterior->de), 'antes_ate' => $curta($anterior->ate)])) ?></p>
</div>
<?php endif ?>
<script type="module" src="<?= e(asset('js/admin/metricas.js')) ?>"></script>
