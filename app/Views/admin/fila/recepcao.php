<?php
/**
 * Recepção: quem chega sem conseguir servir-se no aparelho, os pedidos de prioridade e a fila ao vivo (js/fila/recepcao.js).
 *
 * @var array<int, string> $postos
 * @var int $posto
 * @var array<string, mixed>|null $estado
 * @var bool $presencial
 * @var string $codigo já escolhido na agenda
 */
if ($postos === []) {
    echo componente('alert', ['titulo' => t('fila.sem_postos'), 'tipo' => 'aviso']);

    return;
}
?>
<div class="recepcao-estado">
<?php if (count($postos) > 1): ?>
  <form method="get" class="w-64" data-escolher-posto>
    <label class="sr-only" for="campo-posto_id"><?= e(t('campo.posto')) ?></label>
    <select class="select w-full" id="campo-posto_id" name="posto_id">
<?php foreach ($postos as $id => $nome): ?>
      <option value="<?= $id ?>"<?= $id === $posto ? ' selected' : '' ?>><?= e($nome) ?></option>
<?php endforeach ?>
    </select>
  </form>
<?php else: ?>
  <p><?= e($postos[$posto]) ?></p>
<?php endif ?>
  <p class="recepcao-sinal" data-sinal data-ligado="<?= e(t('recepcao.aparelho_ligado')) ?>" data-sem-sinal="<?= e(t('recepcao.aparelho_sem_sinal')) ?>" role="status" hidden></p>
</div>
<div class="recepcao" id="recepcao" data-posto="<?= $posto ?>">
  <div>
    <section class="quadro" aria-labelledby="com-marcacao">
      <h2 id="com-marcacao"><?= e(t('fila.com_marcacao')) ?></h2>
      <form id="form-codigo" class="recepcao-codigo" novalidate>
        <?= componente('campo', ['nome' => 'codigo', 'etiqueta' => t('fila.codigo'), 'valor' => $codigo === '' ? null : $codigo, 'atributos' => ['autofocus' => true, 'autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'maxlength' => 60, 'placeholder' => t('recepcao.ler_codigo')]]) ?>
        <button type="submit" class="btn" aria-label="<?= e(t('fila.procurar')) ?>" title="<?= e(t('fila.procurar')) ?>"><?= icone('search') ?></button>
      </form>
      <div id="marcacao" class="recepcao-ficha" tabindex="-1" hidden>
        <p data-mensagem-situacao role="status"></p>
        <dl data-dados></dl>
        <form id="form-checkin" class="grid gap-3">
        <label class="recepcao-visto"><input type="checkbox" class="input" name="prioritario"><span><?= e(t('fila.prioritario')) ?><small><?= e(t('fila.prioritario_ajuda')) ?></small></span></label>
          <button type="submit" class="btn"></button>
        </form>
      </div>
    </section>
<?php if ($presencial): ?>
    <section class="quadro" aria-labelledby="sem-marcacao">
      <h2 id="sem-marcacao"><?= e(t('fila.sem_marcacao')) ?></h2>
<?php if ($estado['servicos'] === []): ?>
      <p class="quadro-vazio"><?= e(t('fila.nenhum_presencial')) ?></p>
<?php else: ?>
      <form id="form-presencial" class="recepcao-presencial" novalidate>
      <?= componente('campo', ['nome' => 'servico_id', 'etiqueta' => t('fila.servico'), 'opcoes' => ['' => t('recepcao.escolher')] + array_column($estado['servicos'], 'nome', 'id')]) ?>
        <?= componente('campo', ['nome' => 'nome', 'etiqueta' => t('fila.nome'), 'atributos' => ['maxlength' => 150, 'autocomplete' => 'off']]) ?>
        <label class="recepcao-visto"><input type="checkbox" class="input" name="prioritario"><span><?= e(t('fila.prioritario')) ?></span></label>
        <p role="alert" data-mensagem class="text-sm text-destructive empty:hidden"></p>
        <?= componente('button', ['texto' => t('fila.emitir'), 'atributos' => ['type' => 'submit']]) ?>
      </form>
<?php endif ?>
    </section>
<?php endif ?>
  </div>

  <div>
    <section class="pedidos" aria-labelledby="pedidos" data-pedidos hidden>
      <h2 id="pedidos"><?= e(t('recepcao.pedidos')) ?></h2>
      <ul></ul>
    </section>
    <section class="quadro" aria-label="<?= e(t('recepcao.fila')) ?>">
      <div class="fila-topo">
        <div class="tabs" role="group" aria-label="<?= e(t('recepcao.fila')) ?>">
          <button type="button" data-ver="espera" aria-pressed="true"><?= e(t('recepcao.em_espera')) ?> <span data-n></span></button>
          <button type="button" data-ver="chegadas" aria-pressed="false"><?= e(t('recepcao.por_chegar')) ?> <span data-n></span></button>
        </div>
        <?= componente('campo', ['nome' => 'filtro', 'etiqueta' => t('recepcao.filtro'), 'tipo' => 'search', 'atributos' => ['placeholder' => t('recepcao.filtro'), 'autocomplete' => 'off']]) ?>
      </div>
      <ul class="fila-lista" data-lista="espera"></ul>
      <ul class="fila-lista" data-lista="chegadas" hidden></ul>
      <p class="fila-vazia" data-vazia role="status" hidden></p>
      <p class="fila-vazia" data-sem-ligacao role="status" hidden><?= e(t('fila.sem_ligacao')) ?></p>
    </section>
  </div>
</div>

<template id="linha-pedido">
  <li><span><strong data-numero></strong> <span data-quem></span></span><button type="button" class="btn" data-dar><?= e(t('recepcao.dar_prioridade')) ?></button><button type="button" class="btn" data-variant="outline" data-recusar><?= e(t('recepcao.recusar')) ?></button></li>
</template>
<template id="linha-espera">
  <li>
    <span class="fila-numero" data-numero></span>
    <p class="fila-quem"><strong data-quem></strong><span class="fila-etiqueta" data-prioritario hidden><?= e(t('balcao.prioritario')) ?></span><small data-detalhe></small></p>
    <span class="fila-tempo" data-tempo></span>
    <button type="button" class="btn" data-variant="ghost" data-size="icon-sm" data-prioridade title="<?= e(t('fila.prioritario')) ?>"><?= icone('star') ?></button>
    <button type="button" class="btn" data-variant="ghost" data-size="icon-sm" data-talao-de title="<?= e(t('fila.reimprimir')) ?>"><?= icone('printer') ?></button>
  </li>
</template>
<template id="linha-chegada">
  <li>
    <span class="fila-numero" data-numero></span>
    <p class="fila-quem"><strong data-quem></strong><span class="fila-etiqueta" data-falta hidden><?= e(t('recepcao.passou_a_hora')) ?></span><small data-detalhe></small></p>
    <button type="button" class="btn" data-variant="outline" data-size="sm" data-chegou><?= e(t('recepcao.chegou')) ?></button>
  </li>
</template>

<dialog id="senha-emitida" class="dialog" aria-labelledby="senha-titulo">
  <div>
    <header><h2 id="senha-titulo"><?= e(t('fila.emitida')) ?></h2></header>
    <section><?= componente('talao-senha') ?></section>
    <footer>
      <button type="button" class="btn" data-variant="outline" data-fechar><?= e(t('fila.seguinte')) ?></button>
      <button type="button" class="btn" data-imprimir><?= icone('printer') ?><?= e(t('fila.imprimir')) ?></button>
    </footer>
  </div>
</dialog>
<script type="application/json" id="estado-recepcao"><?= json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script type="application/json" id="textos-fila"><?= json_encode([
    'nome' => t('campo.nome'), 'documento' => t('fila.documento'), 'servico' => t('fila.servico'), 'quando' => t('fila.quando'), 'codigo' => t('fila.codigo_curto'), 'observacoes' => t('fila.observacoes'), 'ver_observacoes' => t('agenda.observacoes_ver'), 'responsavel' => t('agenda.responsavel'),
    'checkin' => t('fila.emitir'), 'forcar' => t('fila.emitir_mesmo_assim'), 'atrasada' => t('fila.emitir_atrasada'), 'reimprimir' => t('fila.reimprimir'),
    'restam' => t('recepcao.restam'), 'esgotado' => t('recepcao.esgotado'), 'sem_nome' => t('recepcao.sem_nome'), 'marcada' => t('balcao.marcada_para'), 'presencial' => t('balcao.presencial'), 'ha' => t('balcao.espera_min'),
    'vazia_espera' => t('balcao.fila_vazia'), 'vazia_chegadas' => t('recepcao.ninguem_por_chegar'), 'sem_resultados' => t('recepcao.sem_resultados'),
    'dar' => t('recepcao.dar_a', ['numero' => '{numero}']), 'tirar' => t('recepcao.tirar_a', ['numero' => '{numero}']), 'talao' => t('recepcao.talao_de', ['numero' => '{numero}']), 'chegou' => t('recepcao.chegou_quem', ['nome' => '{nome}']),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script type="module" src="<?= e(asset('js/fila/recepcao.js')) ?>"></script>
