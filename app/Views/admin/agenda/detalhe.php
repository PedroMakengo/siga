<?php
/**
 * @var array<string, mixed> $m com `historico` e `utente`
 * @var array{checkin: bool, mudar: bool, comprovativo: bool} $accoes
 * @var string|null $feito acabou de ser reagendada | marcada
 * @var bool $podeVerDocumento
 */
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Formatos;

$hora = static fn (string $quando): string => date('d/m/Y H:i', (int) strtotime($quando));
$dados = [
    'utente.documento' => $podeVerDocumento ? $m['documento_snapshot'] : Formatos::documentoOculto((string) $m['documento_snapshot']),
] + ($m['utente'] === null ? [] : ['campo.telemovel' => $m['utente']['telemovel'], 'campo.email' => $m['utente']['email'] ?? t('utente.sem_email')]) + [
    ...($m['responsavel'] === null ? [] : ['agenda.responsavel' => $m['responsavel']]),
    'metricas.posto' => $m['posto'],
    'agenda.origem' => t("agenda.origem_{$m['origem']}"),
] + ($m['observacoes'] === null ? [] : ['fila.observacoes' => $m['observacoes']]);
?>
<a class="gestao-voltar" href="<?= e(url("admin/agenda?posto_id={$m['posto_id']}&data={$m['data']}")) ?>"><?= icone('chevron-left') ?><?= e(t('admin.agenda')) ?></a>
<?php if ($feito !== null): ?>
<div class="mb-4"><?= componente('alert', ['titulo' => t("agenda.{$feito}"), 'tipo' => 'sucesso']) ?></div>
<?php endif ?>
<div class="agenda-detalhe">
  <section class="quadro">
    <div class="agenda-quando">
      <div><p><?= e(Formatos::dia($m['data'])) ?></p><strong><?= e(substr($m['hora'], 0, 5)) ?></strong></div>
      <div><h2><?= e($m['nome_snapshot']) ?></h2><p><?= e(Formatos::consulta($m)) ?></p></div>
      <?= componente('estado-marcacao', ['estado' => EstadoMarcacao::from($m['estado'])]) ?>
    </div>
<?php if ($m['motivo_cancelamento'] !== null): ?>
    <p class="balcao-nota"><?= e(t('marcacao.motivo_dado', ['motivo' => $m['motivo_cancelamento']])) ?></p>
<?php endif ?>
    <dl class="agenda-dados">
<?php foreach ($dados as $chave => $valor): ?>
      <div><dt><?= e(t($chave)) ?></dt><dd><?= e($valor) ?></dd></div>
<?php endforeach ?>
<?php if ($m['observacoes_reservadas'] !== null): ?>
      <div><dt><?= e(t('fila.observacoes')) ?></dt><dd><?php if ($m['observacoes_reservadas'] === 'ver'): ?><button type="button" class="btn mt-1" data-variant="outline" data-size="sm" data-ver-observacoes="<?= (int) $m['id'] ?>"><?= e(t('agenda.observacoes_ver')) ?></button><?php else: ?><?= e(t('agenda.observacoes_vedadas')) ?><?php endif ?></dd></div>
<?php endif ?>
    </dl>
<?php if (in_array(true, $accoes, true) || $m['utente'] !== null): ?>
    <div class="agenda-botoes">
      <?= componente('agenda-accoes', ['m' => $m, 'accoes' => $accoes, 'posto' => (int) $m['posto_id']]) ?>
<?php if ($m['utente'] !== null): ?>
      <?= componente('button', ['texto' => t('utente.ficha'), 'variante' => 'ghost', 'tamanho' => 'sm', 'icone' => 'user', 'href' => url("admin/utentes/{$m['utente']['id']}")]) ?>
<?php endif ?>
    </div>
<?php endif ?>
  </section>
  <section class="quadro" aria-labelledby="historico">
    <h2 id="historico"><?= e(t('marcacao.historico')) ?></h2>
    <ol class="agenda-historico">
<?php foreach (array_reverse($m['historico']) as $h): ?>
      <li><?= e($h['data_hora_para'] !== null ? t('marcacao.mudou', ['de' => $hora($h['data_hora_de']), 'para' => $hora($h['data_hora_para'])]) : t("estado.{$h['estado_para']}")) ?>
        <small><?= e($hora($h['criado_em']) . ', ' . ($h['funcionario'] ?? t("agenda.actor_{$h['actor_tipo']}"))) ?></small></li>
<?php endforeach ?>
    </ol>
  </section>
</div>
<?= $accoes['mudar'] ? componente('cancelar-no-posto') : '' ?>
<?php if ($m['observacoes_reservadas'] === 'ver'): ?>
<script type="module" src="<?= e(asset('js/admin/observacoes.js')) ?>"></script>
<?php endif ?>
