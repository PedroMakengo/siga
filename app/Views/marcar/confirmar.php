<?php
/**
 * Passo 4: a hora está guardada; falta confirmar.
 *
 * @var array<string, mixed> $m a reserva
 * @var int $segundos que faltam para a reserva expirar
 * @var string $voltar
 * @var int|null $para pessoa a cargo escolhida (só nas clínicas, como os seguintes)
 * @var list<array<string, mixed>>|null $dependentes
 * @var array<int, string> $tipos de documento
 * @var bool $comIdade a consulta tem idade mínima
 */
$conta = utente_actual();
$semDocumento = $conta['numero_documento'] === null;
$semIdade = $comIdade && $conta['data_nascimento'] === null;
$documentos = json_decode($m['documentos_necessarios'] ?? '[]', true);
$uuid = bin2hex(random_bytes(16));
$chave = implode('-', [substr($uuid, 0, 8), substr($uuid, 8, 4), substr($uuid, 12, 4), substr($uuid, 16, 4), substr($uuid, 20)]);
?>
<div data-expirada<?= $segundos > 0 ? ' hidden' : '' ?> class="quadro passo">
  <?= componente('alert', ['titulo' => t('marcacao.reserva_expirada'), 'tipo' => 'aviso']) ?>
  <a class="btn justify-self-start" href="<?= e($voltar) ?>" data-passo><?= e(t('confirmar.outra_hora')) ?></a>
</div>
<?php if ($segundos > 0): ?>
<div data-reserva="<?= $segundos ?>" class="passo-principal">
  <section class="quadro passo">
    <p class="passo-relogio"><?= icone('clock') ?><span><?= e(t('confirmar.reservada')) ?></span> <strong data-contador role="timer"><?= sprintf('%02d:%02d', intdiv($segundos, 60), $segundos % 60) ?></strong></p>
    <?= componente('resumo-marcacao', ['m' => $m]) ?>
<?php if ($documentos !== []): ?>
    <div>
      <h2><?= e(t('servico.documentos')) ?></h2>
      <?= componente('documentos', ['documentos' => $documentos]) ?>
    </div>
<?php endif ?>
    <form id="form-confirmar" class="passo-campos" data-api="marcacoes/<?= (int) $m['id'] ?>/confirmar" data-idempotencia="<?= e($chave) ?>" novalidate>
<?php if (isset($dependentes)): ?>
      <?= componente('para-quem', ['eu' => $conta['nome_completo'], 'dependentes' => $dependentes, 'para' => $para, 'marcacao' => (int) $m['id']]) ?>
<?php endif ?>
<?php if ($semDocumento || $semIdade): ?>
      <fieldset class="passo-documento">
        <legend><?= e(t('confirmar.falta_pouco')) ?></legend>
        <p><?= e(t('confirmar.falta_pouco_texto')) ?></p>
<?php if ($semDocumento): ?>
        <?= componente('campo', ['nome' => 'tipo_documento_id', 'etiqueta' => t('campo.tipo_documento'), 'opcoes' => $tipos]) ?>
        <?= componente('campo', ['nome' => 'numero_documento', 'etiqueta' => t('campo.numero_documento'), 'atributos' => ['autocapitalize' => 'characters', 'autocomplete' => 'off', 'required' => true]]) ?>
<?php endif ?>
<?php if ($semIdade): ?>
        <?= componente('campo', ['nome' => 'data_nascimento', 'etiqueta' => t('campo.data_nascimento'), 'tipo' => 'date', 'atributos' => ['autocomplete' => 'bday']]) ?>
<?php endif ?>
      </fieldset>
<?php endif ?>
      <?= componente('campo', ['nome' => 'observacoes', 'etiqueta' => t('confirmar.observacoes'), 'linhas' => 2, 'atributos' => ['maxlength' => 500]]) ?>
      <?= componente('caixa', ['nome' => 'leu_documentos', 'html' => e(t($documentos === [] ? 'confirmar.li_sem_lista' : 'confirmar.li'))]) ?>
<?php if (isset($dependentes) && $conta['consentiu_saude_em'] === null): ?>
      <?= componente('caixa', ['nome' => 'consente_saude', 'html' => e(t('saude.consinto'))]) ?>
<?php endif ?>
      <p role="alert" data-mensagem class="text-destructive empty:hidden"></p>
    </form>
    <form id="form-voltar" data-api="marcacoes/<?= (int) $m['id'] ?>/reserva" data-metodo="DELETE" data-seguinte="<?= e($voltar) ?>"></form>
  </section>
  <?= componente('passo-botoes', ['anteriorForm' => 'form-voltar', 'seguinteForm' => 'form-confirmar', 'texto' => t('confirmar.botao')]) ?>
<?php if (isset($dependentes)): ?>
  <?= componente('dialogo-formulario', ['id' => 'form-dependente', 'botao' => t('dependentes.juntar'), 'campos' => '<input type="hidden" name="marcacao">' . componente('dependente-campos', ['prefixo' => 'nova', 'tipos' => $tipos, 'consente' => true])]) ?>
<?php endif ?>
</div>
<?php endif ?>
