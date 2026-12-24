<?php
/**
 * Ecrã do atendente (js/fila/balcao.js): escolher o balcão, chamar e atender.
 *
 * @var array<string, list<array<string, mixed>>> $balcoes por posto
 * @var array<int, string> $ocupados quem tem cada balcão aberto
 * @var array<string, mixed> $estado
 */
$botao = static fn (string $accao, string $icone, string $variante = 'outline', string $tecla = '', string $nome = ''): string =>
    '<button type="button" class="btn" data-variant="' . $variante . '" data-accao="' . $accao . '"' . ($tecla === '' ? '' : ' aria-keyshortcuts="' . $tecla . '"') . '>' . icone($icone) . e(t("balcao.{$accao}"))
    . ($tecla === '' ? '' : '<kbd aria-hidden="true">' . e($nome === '' ? $tecla : $nome) . '</kbd>') . '</button>';
?>
<div id="balcao" data-chamadas="<?= App\Modules\Fila\Services\BalcaoService::CHAMADAS ?>">
  <section class="quadro balcao-escolha" data-fechado hidden>
<?php if ($balcoes === []): ?>
    <?= componente('alert', ['titulo' => t('balcao.sem_balcoes'), 'tipo' => 'aviso']) ?>
<?php else: ?>
    <h2><?= e(t('balcao.escolher')) ?></h2>
    <p><?= e(t('balcao.escolher_texto')) ?></p>
    <form id="form-abrir" novalidate>
      <div data-campo="balcao_id">
<?php foreach ($balcoes as $posto => $lista): ?>
        <fieldset>
          <legend><?= e($posto) ?></legend>
<?php foreach ($lista as $b): $quem = $ocupados[(int) $b['id']] ?? null; ?>
          <label><input type="radio" class="sr-only" name="balcao_id" value="<?= (int) $b['id'] ?>"><span><?= e(t('balcao.numero_n', ['n' => $b['numero']])) ?></span><small<?= $quem === null ? ' data-livre' : '' ?>><?= e($quem ?? t('balcao.livre')) ?></small></label>
<?php endforeach ?>
        </fieldset>
<?php endforeach ?>
        <div role="alert" data-erro class="mt-2 text-sm text-destructive empty:hidden"></div>
      </div>
      <button type="submit" class="btn"><?= e(t('balcao.abrir')) ?></button>
    </form>
<?php endif ?>
  </section>

  <div data-aberto hidden>
    <div class="recepcao-estado">
      <p><strong data-balcao></strong> <span data-posto></span></p>
      <p class="recepcao-sinal" data-estado role="status"></p>
      <div class="balcao-sessao"><?= $botao('pausa', 'pause', 'ghost') ?><?= $botao('fechar', 'log-out', 'ghost') ?></div>
    </div>
    <p class="mb-4 text-sm text-aviso" data-sem-ligacao role="status" hidden><?= e(t('fila.sem_ligacao')) ?></p>

    <div class="balcao">
      <section class="quadro balcao-actual" aria-label="<?= e(t('balcao.actual')) ?>">
        <div class="balcao-topo">
          <p class="balcao-fase" data-fase></p>
          <p class="balcao-tempo"><span data-tempo></span><small data-previsto></small></p>
        </div>
        <div class="balcao-barra" data-barra hidden><span></span></div>
        <div class="balcao-senha" data-senha>
          <div aria-live="polite" aria-atomic="true">
            <p class="balcao-numero" data-numero></p>
            <p class="balcao-nome" data-nome></p>
            <p class="balcao-detalhe" data-detalhe></p>
          </div>
          <p class="balcao-chamadas" data-chamadas-feitas hidden><i></i><i></i><i></i><span></span></p>
          <p class="balcao-nota" data-observacoes></p>
          <fieldset class="balcao-documentos" data-documentos hidden><legend><?= e(t('balcao.documentos')) ?></legend><div></div></fieldset>
        </div>
        <div class="balcao-accoes" data-principal>
          <?= $botao('chamar', 'megaphone', 'primary', 'Space', t('balcao.tecla_espaco')) ?>
          <?= $botao('retomar', 'play', 'primary') ?>
          <?= $botao('iniciar', 'play', 'primary', 'I') ?>
          <?= $botao('concluir', 'check', 'primary', 'F') ?>
          <?= $botao('rechamar', 'megaphone', 'outline', 'R') ?>
          <?= $botao('ausente', 'user-x') ?>
          <?= $botao('incompleta', 'file-text') ?>
          <?= $botao('transferir', 'arrow-right-left') ?>
        </div>
      </section>

      <section class="quadro" aria-labelledby="em-espera">
        <div class="quadro-topo"><h2 id="em-espera"><?= e(t('recepcao.em_espera')) ?> <span class="balcao-conta" data-em-espera></span></h2><p data-hoje></p></div>
        <ol class="fila-lista" data-fila></ol>
        <p class="fila-vazia" data-fila-vazia><?= e(t('balcao.fila_vazia')) ?></p>
        <p class="quadro-nota" data-servicos></p>
      </section>
    </div>
  </div>
</div>
<template id="linha-fila">
  <li><span class="fila-numero" data-numero></span><p class="fila-quem"><strong data-quem></strong><span class="fila-etiqueta" data-prioritario hidden><?= e(t('balcao.prioritario')) ?></span><small data-detalhe></small></p><span class="fila-tempo" data-desde></span></li>
</template>
<?php
$dialogo = static function (string $id, string $campos, string $confirmar): string {
    return '<dialog id="' . $id . '" class="dialog" aria-labelledby="' . $id . '-titulo"><form method="dialog"><header><h2 id="' . $id . '-titulo">' . e(t("balcao.{$id}_titulo")) . '</h2></header>'
        . '<section>' . $campos . '</section><footer><button type="button" class="btn" data-variant="outline" data-fechar>' . e(t('admin.cancelar')) . '</button>'
        . '<button type="submit" class="btn" value="confirmar">' . e($confirmar) . '</button></footer></form></dialog>';
};
echo $dialogo('dialogo-pausa', componente('campo', ['nome' => 'motivo', 'etiqueta' => t('balcao.motivo_pausa'), 'atributos' => ['maxlength' => 100]]), t('balcao.pausa'));
echo $dialogo('dialogo-incompleta', '<fieldset class="balcao-documentos mb-4" data-em-falta><legend>' . e(t('balcao.em_falta')) . '</legend><div></div></fieldset>'
    . componente('campo', ['nome' => 'obs', 'etiqueta' => t('balcao.o_que_falta'), 'linhas' => 2, 'atributos' => ['maxlength' => 250]]), t('balcao.terminar'));
echo $dialogo('dialogo-transferir', componente('campo', ['nome' => 'servico_id', 'etiqueta' => t('balcao.para_servico'), 'opcoes' => [], 'ajuda' => t('balcao.transferir_ajuda')]), t('balcao.transferir'));
echo componente('confirmar', ['id' => 'dialogo-substituir', 'titulo' => t('balcao.substituir_titulo'), 'texto' => t('balcao.substituir_texto'), 'confirmar' => t('balcao.substituir'), 'voltar' => t('admin.cancelar')]);
?>
<dialog id="dialogo-transferida" class="dialog" aria-labelledby="transferida-titulo"><div><header><h2 id="transferida-titulo"><?= e(t('balcao.transferida')) ?></h2><p><?= e(t('balcao.transferida_texto')) ?></p></header>
  <section><p class="balcao-numero text-center" data-senha-nova></p></section><footer><button type="button" class="btn" data-fechar><?= e(t('balcao.percebi')) ?></button></footer></div></dialog>
<script type="application/json" id="textos-balcao"><?= json_encode([
    'balcao' => t('balcao.numero_n'), 'atende' => t('balcao.atende'), 'so_seus' => t('balcao.so_seus'), 'disponivel' => t('balcao.disponivel'), 'em_pausa' => t('balcao.pausado'), 'pausa_ha' => t('balcao.pausa_ha'), 'pronto' => t('balcao.pronto'), 'seguir' => t('balcao.a_seguir'),
    'vazia' => t('balcao.fila_vazia'), 'chamar' => t('balcao.a_chamar'), 'atender' => t('balcao.a_atender'), 'chamada' => t('balcao.chamada_n'), 'previsto' => t('balcao.previsto'),
    'hoje' => t('balcao.hoje'), 'media' => t('balcao.media'), 'espera' => t('balcao.espera_min'), 'WALKIN' => t('balcao.presencial'), 'MARCACAO' => t('balcao.marcado'),
    'prioritario' => t('balcao.prioritario'), 'mais' => t('balcao.e_mais'), 'marcada' => t('balcao.marcada_para'), 'sem_nome' => t('recepcao.sem_nome'), 'ver_observacoes' => t('agenda.observacoes_ver'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script type="application/json" id="estado-balcao"><?= json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script type="module" src="<?= e(asset('js/fila/balcao.js')) ?>"></script>
