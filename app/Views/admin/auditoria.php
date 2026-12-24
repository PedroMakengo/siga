<?php
/**
 * Quem fez o quê, dia a dia. Cada linha abre com o que mudou.
 *
 * @var App\Shared\Pagina $pagina
 * @var list<array<string, mixed>> $registos as linhas da página, já com nomes (LeituraAuditoria)
 * @var array<string, string> $filtros
 * @var string|null $registo nome do registo escolhido, com o filtro `entidade_id`
 * @var string|null $erro
 */
use App\Modules\Auditoria\Services\ConsultaAuditoria;
use App\Shared\Formatos;

$endereco = static fn (array $f, string $base = 'admin/auditoria'): string => url($base) . (($q = http_build_query(array_filter($f, static fn (string $v): bool => $v !== ''))) === '' ? '' : "?{$q}");
$escondidos = static fn (array $nomes): string => implode('', array_map(static fn (string $n): string => $filtros[$n] === '' ? '' : '<input type="hidden" name="' . $n . '" value="' . e($filtros[$n]) . '">', $nomes));
$entidades = [];
foreach (array_keys(ConsultaAuditoria::ACCOES) as $entidade) {
    $entidades[$entidade] = ConsultaAuditoria::nomeDaEntidade($entidade);
}
asort($entidades);
$listas = ['entidade' => [t('auditoria.sobre'), ['' => t('auditoria.tudo')] + $entidades]];
if ($filtros['entidade'] !== '' && count(ConsultaAuditoria::ACCOES[$filtros['entidade']]) > 1) {
    $accoes = [];
    foreach (ConsultaAuditoria::ACCOES[$filtros['entidade']] as $accao) {
        $accoes[$accao] = ConsultaAuditoria::nomeDaAccao($accao);
    }
    asort($accoes);
    $listas['accao'] = [t('auditoria.accao'), ['' => t('auditoria.todas_accoes')] + $accoes];
}
$dias = [date('Y-m-d') => t('auditoria.hoje'), date('Y-m-d', (int) strtotime('yesterday')) => t('auditoria.ontem')];
$dia = '';
?>
<div class="agenda-topo">
  <form class="agenda-pesquisa" role="search">
    <?= $escondidos(['de', 'ate', 'actor_tipo', 'entidade', 'entidade_id', 'accao']) ?>
    <?= icone('search') ?>
    <input type="search" class="input" name="actor" value="<?= e($filtros['actor']) ?>" autocomplete="off" aria-label="<?= e(t('auditoria.pesquisa')) ?>" placeholder="<?= e(t('auditoria.pesquisa')) ?>">
  </form>
<?php if ($pagina->total > 0 && $pagina->total <= ConsultaAuditoria::MAXIMO): ?>
  <?= componente('button', ['texto' => t('auditoria.exportar'), 'variante' => 'outline', 'icone' => 'download', 'href' => $endereco($filtros, 'api/v1/admin/auditoria.csv')]) ?>
<?php endif ?>
</div>
<div class="equipa-filtros auditoria-filtros">
  <nav class="agenda-estados" aria-label="<?= e(t('auditoria.quem')) ?>">
<?php foreach (['', ...ConsultaAuditoria::ACTORES] as $tipo): ?>
    <a href="<?= e($endereco(['actor_tipo' => $tipo] + $filtros)) ?>"<?= $filtros['actor_tipo'] === $tipo ? ' aria-current="true"' : '' ?>><?= e($tipo === '' ? t('filtro.todos') : t("auditoria.filtro_{$tipo}")) ?></a>
<?php endforeach ?>
  </nav>
  <form class="agenda-filtros" data-filtros aria-label="<?= e(t('agenda.filtros')) ?>">
    <?= $escondidos(['actor', 'actor_tipo']) ?>
<?php foreach ($listas as $nome => [$etiqueta, $opcoes]): ?>
    <select class="select" name="<?= $nome ?>" aria-label="<?= e($etiqueta) ?>">
<?php foreach ($opcoes as $valor => $texto): ?>
      <option value="<?= e($valor) ?>"<?= $valor === $filtros[$nome] ? ' selected' : '' ?>><?= e($texto) ?></option>
<?php endforeach ?>
    </select>
<?php endforeach ?>
    <input type="date" class="input" name="de" value="<?= e($filtros['de']) ?>" required aria-label="<?= e(t('metricas.de')) ?>">
    <input type="date" class="input" name="ate" value="<?= e($filtros['ate']) ?>" required aria-label="<?= e(t('metricas.ate')) ?>">
    <button type="submit" class="btn" data-variant="outline"><?= e(t('filtro.aplicar')) ?></button>
  </form>
</div>
<?php if ($erro !== null): ?>
<div class="mt-4"><?= componente('alert', ['titulo' => t('auditoria.erro_filtro', ['erro' => $erro]), 'tipo' => 'aviso']) ?></div>
<?php endif ?>
<section class="quadro auditoria mt-4" aria-label="<?= e(t('admin.auditoria')) ?>">
<?php if ($registo !== null): ?>
  <p class="auditoria-registo"><?= icone('history') ?><span><?= e(t('auditoria.historico_de')) ?> <strong><?= e(ConsultaAuditoria::nomeDaEntidade($filtros['entidade']) . ' ' . $registo) ?></strong></span>
    <a class="btn" data-variant="ghost" data-size="icon" href="<?= e($endereco(['entidade_id' => '', 'entidade' => '', 'accao' => '', 'de' => '', 'ate' => ''] + $filtros)) ?>" title="<?= e(t('auditoria.ver_tudo')) ?>" aria-label="<?= e(t('auditoria.ver_tudo')) ?>"><?= icone('x') ?></a></p>
<?php endif ?>
<?php if ($registos === []): ?>
  <p class="fila-vazia"><?= e(t('auditoria.nenhum')) ?></p>
<?php else: ?>
<?php foreach ($registos as $l):
    $momento = (int) strtotime($l['criado_em']);
    $tipo = $l['actor_tipo'];
    $quem = $l['actor'] ?? t("auditoria.actor_{$tipo}");
    // Quem mexe na própria conta já está em "quem".
    $proprio = $l['actor_id'] !== null && $l['actor_id'] == $l['entidade_id'] && $l['entidade'] === ['FUNCIONARIO' => 'funcionarios', 'UTENTE' => 'utentes', 'SISTEMA' => ''][$tipo];
    if ($dia !== date('Y-m-d', $momento)):
        $dia = date('Y-m-d', $momento); ?>
  <h2><?= e(isset($dias[$dia]) ? "{$dias[$dia]} · " . Formatos::dia($dia) : Formatos::dia($dia)) ?></h2>
<?php endif ?>
  <details>
    <summary>
      <time datetime="<?= e(date('Y-m-d\TH:i:s', $momento)) ?>"><?= date('H:i', $momento) ?></time>
      <?= $tipo === 'SISTEMA' ? '<span class="conta-iniciais">' . icone('settings') . '</span>' : componente('iniciais', ['nome' => $quem]) ?>
      <span class="fila-quem"><strong><?= e(ConsultaAuditoria::nomeDaAccao($l['accao'])) ?></strong><small><?= e($quem) ?></small></span>
      <span class="auditoria-sobre"><?php if (!$proprio && $l['nome'] !== ''): ?><small><?= e(ConsultaAuditoria::nomeDaEntidade($l['entidade'])) ?></small><?= e($l['nome']) ?><?php endif ?></span>
      <?= icone('chevron-right') ?>
    </summary>
    <div class="auditoria-dados">
<?php if ($l['campos'] !== []): ?>
      <dl>
<?php foreach ($l['campos'] as $c): ?>
        <div><dt><?= e($c['campo']) ?></dt><dd><?php if ($c['antes'] !== null): ?><del><span class="sr-only"><?= e(t('auditoria.antes')) ?>: </span><?= e($c['antes']) ?></del><?php endif ?><?php if ($c['antes'] !== null && $c['depois'] !== null): ?><?= icone('arrow-right') ?><?php endif ?><?php if ($c['depois'] !== null): ?><ins><?php if ($c['antes'] !== null): ?><span class="sr-only"><?= e(t('auditoria.depois')) ?>: </span><?php endif ?><?= e($c['depois']) ?></ins><?php endif ?></dd></div>
<?php endforeach ?>
      </dl>
<?php endif ?>
      <p><?= e(date('d/m/Y H:i:s', $momento)) ?><?php if ($l['ip'] !== null): ?> · <?= e($l['ip']) ?><?php endif ?><?php if (($l['user_agent'] ?? '') !== ''): ?> · <span title="<?= e($l['user_agent']) ?>"><?= e(Formatos::aparelho($l['user_agent'])) ?></span><?php endif ?></p>
<?php if ($l['entidade_id'] !== null): ?>
      <p class="auditoria-ligacoes">
<?php if ($l['pagina'] !== null): ?>
        <a href="<?= e(url($l['pagina'])) ?>"><?= e(t('auditoria.abrir')) ?><span class="sr-only"> <?= e($l['nome']) ?></span></a>
<?php endif ?>
<?php if (isset($entidades[$l['entidade']])): ?>
        <a href="<?= e($endereco(['entidade' => $l['entidade'], 'entidade_id' => (string) $l['entidade_id'], 'de' => date('Y-m-d', (int) strtotime('-1 year')), 'ate' => date('Y-m-d')])) ?>"><?= e(t('auditoria.historico')) ?><span class="sr-only"> <?= e($l['nome']) ?></span></a>
<?php endif ?>
      </p>
<?php endif ?>
    </div>
  </details>
<?php endforeach ?>
<?php if ($pagina->total > ConsultaAuditoria::MAXIMO): ?>
  <p class="perfis-nota"><?= e(t('auditoria.demasiadas', ['n' => ConsultaAuditoria::MAXIMO])) ?></p>
<?php endif ?>
  <div class="mt-4"><?= componente('paginacao', ['pagina' => $pagina, 'caminho' => 'admin/auditoria', 'filtros' => $filtros]) ?></div>
<?php endif ?>
</section>
<script type="module" src="<?= e(asset('js/core/filtros.js')) ?>"></script>
