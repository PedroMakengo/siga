<?php
/**
 * Aparelho de senhas, num ecrã táctil à entrada do posto. Sem login e sem dados pessoais (js/fila/aparelho.js).
 *
 * @var string $titulo
 * @var array<string, mixed> $posto
 * @var string $token
 * @var bool $imprimir
 * @var list<array{id: int, nome: string, restantes: int, espera: int}> $servicos
 */
$voltar = '<button type="button" class="aparelho-botao" data-ir="inicio">' . icone('chevron-left') . e(t('aparelho.voltar')) . '</button>';
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<?= componente('cabeca', ['titulo' => $titulo, 'csrfUrl' => url('api/v1/auth/csrf'), 'loginUrl' => url('entrar')]) ?>
</head>
<body class="aparelho" data-ecra="inicio" data-codigo="<?= e($posto['codigo']) ?>" data-token="<?= e($token) ?>" data-fuso="<?= e($posto['fuso_horario']) ?>"<?= $imprimir ? ' data-imprimir' : '' ?>>
  <header><span class="marca"><?= componente('marca') ?></span><h1><?= e($posto['nome']) ?></h1><time data-relogio></time></header>
  <main>
    <section class="aparelho-ecra" data-e="inicio" aria-labelledby="a-inicio">
      <div><h2 id="a-inicio" tabindex="-1"><?= e(t('aparelho.bem_vindo')) ?></h2><p class="aparelho-sub"><?= e(t('aparelho.bem_vindo_texto')) ?></p></div>
      <div class="aparelho-escolhas">
        <button type="button" data-ir="codigo"><?= icone('qr-code') ?><strong><?= e(t('aparelho.com_marcacao')) ?></strong><span><?= e(t('aparelho.com_marcacao_texto')) ?></span></button>
        <button type="button" data-ir="servico"><?= icone('ticket') ?><strong><?= e(t('aparelho.sem_marcacao')) ?></strong><span><?= e(t('aparelho.sem_marcacao_texto')) ?></span></button>
      </div>
    </section>

    <section class="aparelho-ecra" data-e="codigo" aria-labelledby="a-codigo" hidden>
      <div class="aparelho-codigo">
        <div><span class="aparelho-leitor" aria-hidden="true"><?= icone('qr-code') ?></span><h2 id="a-codigo" tabindex="-1"><?= e(t('aparelho.leia')) ?></h2><p class="aparelho-sub"><?= e(t('aparelho.leia_texto')) ?></p></div>
        <div>
          <p class="aparelho-casas" data-casas role="status"><span></span><span></span><span></span><span></span></p>
          <div class="aparelho-teclas">
<?php foreach (str_split('0123456789ABCDEFGHJKLMNPQRSTUVWXYZ') as $tecla): ?>
            <button type="button" data-tecla="<?= $tecla ?>"><?= $tecla ?></button>
<?php endforeach ?>
            <button type="button" data-apagar aria-label="<?= e(t('aparelho.apagar')) ?>"><?= icone('chevron-left') ?></button>
          </div>
        </div>
      </div>
      <div class="aparelho-pe"><?= $voltar ?></div>
    </section>

    <section class="aparelho-ecra" data-e="servico" aria-labelledby="a-servico" hidden>
      <h2 id="a-servico" tabindex="-1"><?= e(t('aparelho.que_servico')) ?></h2>
<?php if ($servicos === []): ?>
      <p class="aparelho-sub"><?= e(t('aparelho.so_marcacoes')) ?></p>
<?php endif ?>
      <div class="aparelho-servicos">
<?php foreach ($servicos as $s): ?>
        <button type="button" data-servico="<?= $s['id'] ?>"<?= $s['restantes'] === 0 ? ' disabled' : '' ?>><strong><?= e($s['nome']) ?></strong><span data-espera></span></button>
<?php endforeach ?>
      </div>
      <div class="aparelho-pe"><?= $voltar ?></div>
    </section>

    <section class="aparelho-ecra" data-e="confirmar" aria-labelledby="a-confirmar" hidden>
      <h2 id="a-confirmar" tabindex="-1"><?= e(t('aparelho.confirme')) ?></h2>
      <div class="aparelho-resumo"><strong data-r="servico"></strong><p data-r="hora"></p><p data-r="mensagem"></p></div>
      <label class="aparelho-prioridade"><input type="checkbox" class="sr-only" data-prioridade><i aria-hidden="true"><?= icone('check') ?></i><span><strong><?= e(t('aparelho.prioridade')) ?></strong><small><?= e(t('aparelho.prioridade_texto')) ?></small></span></label>
      <div class="aparelho-pe"><?= $voltar ?><button type="button" class="aparelho-botao" data-forte data-tirar><?= icone('ticket') ?><?= e(t('aparelho.tirar')) ?></button></div>
    </section>

    <section class="aparelho-ecra" data-e="aviso" aria-labelledby="a-aviso" hidden>
      <div><h2 id="a-aviso" tabindex="-1"><?= e(t('aparelho.nao_deu')) ?></h2><p class="aparelho-sub" data-aviso role="alert"></p></div>
      <div class="aparelho-pe"><?= $voltar ?></div>
    </section>

    <section class="aparelho-ecra" data-e="senha" aria-labelledby="a-senha" hidden>
      <span class="aparelho-tempo" data-tempo aria-hidden="true"></span>
      <div class="aparelho-senha">
        <div>
          <h2 id="a-senha" tabindex="-1"><?= e(t('senha.titulo')) ?><span class="sr-only" data-s="falado"></span></h2>
          <p class="aparelho-numero" data-s="numero" aria-hidden="true"></p>
          <p class="aparelho-lugar" data-s="lugar"></p>
          <p class="aparelho-sub"><?= e(t($imprimir ? 'aparelho.retire' : 'aparelho.fotografe')) ?></p>
          <p class="aparelho-sub" data-s="prioridade" hidden><?= e(t('aparelho.va_a_recepcao')) ?></p>
        </div>
        <div class="aparelho-qr"><img alt="<?= e(t('fila.qr_acompanhar')) ?>" width="160" height="160"><p><?= e(t('aparelho.no_telemovel')) ?></p></div>
      </div>
      <div class="aparelho-pe"><button type="button" class="aparelho-botao" data-forte data-ir="inicio"><?= e(t('aparelho.terminar')) ?></button></div>
    </section>
  </main>
  <div class="aparelho-rua"><?= componente('horizonte') ?><?= componente('candongueiro') ?><p><?= e(t('aparelho.ajuda')) ?></p></div>
  <div class="aparelho-fora" data-fora role="alert" hidden><h2><?= e(t('aparelho.fora')) ?></h2><p><?= e(t('aparelho.fora_texto')) ?></p></div>
  <div hidden><?= componente('talao-senha') ?></div>
  <script type="application/json" id="textos-aparelho"><?= json_encode([
      'servicos' => $servicos, 'espera' => t('aparelho.espera'), 'ninguem' => t('aparelho.ninguem'), 'esgotado' => t('aparelho.esgotado'), 'marcada' => t('aparelho.marcada'), 'falhou' => t('aparelho.falhou'),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
  <script type="module" src="<?= e(asset('js/fila/aparelho.js')) ?>"></script>
</body>
</html>
