<?php
/**
 * @var array<string, mixed> $m
 * @var App\Shared\Enums\EstadoMarcacao $estado
 * @var string|null $feito confirmada | reagendada
 * @var string|null $qr
 * @var array<string, mixed>|null $senha
 * @var list<array<string, mixed>> $historico
 * @var array{nota: ?int, comentario: ?string, pode: bool} $avaliacao
 */
$documentos = json_decode($m['documentos_necessarios'] ?? '[]', true);
$hora = static fn (string $quando): string => date('d/m/Y H:i', (int) strtotime($quando));
?>
<a class="conta-voltar" href="<?= e(url('conta/marcacoes')) ?>"><?= icone('chevron-left') ?><?= e(t('marcacoes.titulo')) ?></a>
<?php if ($feito !== null): ?>
<?= $feito === 'confirmada' ? componente('passos', ['numero' => 5]) : '' ?>
<div class="feito">
  <?= icone('circle-check') ?>
  <div>
    <h1 class="conta-titulo"><?= e(t("marcacao.feito_{$feito}")) ?></h1>
    <p><?= e(t('marcacao.feito_texto', ['email' => utente_actual()['email'] ?? ''])) ?></p>
  </div>
</div>
<?php else: ?>
<div class="percurso-titulo"><h1 class="conta-titulo"><?= e($m['servico']) ?></h1><?= componente('estado-marcacao', ['estado' => $estado]) ?></div>
<?php endif ?>
<div class="conta-grelha<?= $qr !== null ? ' com-talao' : '' ?>">
<?php if ($qr !== null): ?>
  <div class="conta-talao">
    <?= componente('talao-codigo', ['m' => $m, 'qr' => $qr]) ?>
    <?= componente('button', ['texto' => t('marcacao.descarregar'), 'icone' => 'download', 'href' => url("marcacoes/{$m['id']}/comprovativo.pdf")]) ?>
    <?= componente('button', ['texto' => t('marcacao.calendario'), 'icone' => 'calendar-plus', 'href' => url("marcacoes/{$m['id']}/calendario.ics"), 'variante' => 'outline']) ?>
  </div>
<?php endif ?>
  <div class="conta-pilha">
    <section class="quadro">
<?php if ($qr === null): ?>
      <p class="mb-5 text-muted-foreground"><?= e(t('marcacao.codigo')) ?> <strong class="text-foreground tabular-nums"><?= e($m['codigo']) ?></strong></p>
<?php endif ?>
      <?= componente('resumo-marcacao', ['m' => $m]) ?>
<?php if ($senha !== null): ?>
      <div class="mt-6"><?= componente('button', ['texto' => t('senha.acompanhar', ['numero' => $senha['numero']]), 'icone' => 'ticket', 'href' => url("fila/{$senha['token']}")]) ?></div>
<?php endif ?>
<?php if ($m['motivo_cancelamento'] !== null): ?>
      <p class="mt-6"><?= e(t('marcacao.motivo_dado', ['motivo' => $m['motivo_cancelamento']])) ?></p>
<?php endif ?>
<?php if ($qr !== null): ?>
      <div class="mt-6 space-y-2 border-t pt-6"><?= componente('marcacao-accoes', ['m' => $m]) ?></div>
<?php endif ?>
    </section>
<?php if ($m['cancelada_por'] === 'POSTO'): ?>
    <div class="aviso-linha"><?= icone('triangle-alert') ?><p><strong><?= e(t('marcacao.cancelada_posto')) ?></strong> <?= e(t('marcacao.cancelada_posto_texto')) ?></p><a href="<?= e(url('marcar') . "?posto={$m['posto_id']}&servico={$m['servico_id']}") ?>"><?= e(t('marcacao.outra_data')) ?><?= icone('arrow-right') ?></a></div>
<?php endif ?>
<?php if ($qr !== null && $documentos !== []): ?>
    <section class="quadro">
      <h2><?= e(t('servico.documentos')) ?></h2>
      <?= componente('documentos', ['documentos' => $documentos]) ?>
    </section>
<?php endif ?>
<?php if ($avaliacao['nota'] !== null): ?>
    <p class="quadro flex items-center gap-3"><?= icone('star', 'size-5 shrink-0 text-primary') ?><?= e(t('avaliacao.obrigado', ['nota' => $avaliacao['nota'], 'texto' => t("avaliacao.{$avaliacao['nota']}")])) ?></p>
<?php elseif ($avaliacao['pode']): ?>
    <section class="quadro">
      <h2 id="avaliar"><?= e(t('avaliacao.titulo')) ?></h2>
      <form class="mt-5 grid gap-5" data-api="marcacoes/<?= (int) $m['id'] ?>/avaliacao" data-recarregar novalidate>
        <div data-campo="nota">
          <fieldset class="notas" aria-describedby="erro-nota">
            <legend class="sr-only"><?= e(t('avaliacao.nota')) ?></legend>
<?php foreach (range(1, 5) as $nota): ?>
            <label><input type="radio" class="sr-only" name="nota" value="<?= $nota ?>"><strong><?= $nota ?></strong><span><?= e(t("avaliacao.{$nota}")) ?></span></label>
<?php endforeach ?>
          </fieldset>
          <div role="alert" id="erro-nota" class="mt-2 text-sm text-destructive" data-erro></div>
        </div>
        <?= componente('campo', ['nome' => 'comentario', 'etiqueta' => t('avaliacao.comentario'), 'linhas' => 3, 'ajuda' => t('avaliacao.comentario_ajuda'), 'atributos' => ['maxlength' => 500]]) ?>
        <?= componente('enviar', ['texto' => t('avaliacao.enviar')]) ?>
      </form>
    </section>
<?php endif ?>
  </div>
<?php if ($feito === null): ?>
  <section class="quadro">
    <h2><?= e(t('marcacao.historico')) ?></h2>
    <ol class="rasto">
<?php foreach ($historico as $h): ?>
      <li><span><?= e($hora($h['criado_em'])) ?></span><?= e($h['data_hora_para'] !== null ? t('marcacao.mudou', ['de' => $hora($h['data_hora_de']), 'para' => $hora($h['data_hora_para'])]) : t("estado.{$h['estado_para']}")) ?></li>
<?php endforeach ?>
    </ol>
  </section>
<?php endif ?>
</div>
<?= componente('cancelar-marcacao') ?>
