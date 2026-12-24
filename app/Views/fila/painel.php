<?php
/**
 * Página para a TV: ecrã inteiro, sempre escura e legível ao longe. Só mostra senhas e balcões.
 *
 * @var string $titulo
 * @var array<string, mixed> $posto
 * @var string $token
 * @var string $qr endereço do site, para marcar a próxima vez
 */
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<?= componente('cabeca', ['titulo' => $titulo, 'csrfUrl' => url('api/v1/auth/csrf'), 'loginUrl' => url('entrar')]) ?>
</head>
<body class="painel" data-codigo="<?= e($posto['codigo']) ?>" data-token="<?= e($token) ?>" data-fuso="<?= e($posto['fuso_horario']) ?>" data-fala="<?= e(t('painel.fala')) ?>">
  <header>
    <img class="logo" src="<?= e(asset('img/logo-claro.webp')) ?>" width="820" height="220" alt="<?= e(t('app.nome')) ?>">
    <h1><?= e($posto['nome']) ?></h1>
    <p class="painel-tempo"><span data-data></span><time data-relogio></time></p>
  </header>
  <main>
    <section class="painel-actual" aria-live="assertive" aria-atomic="true" data-actual data-vazia>
      <div class="painel-ondas" aria-hidden="true"><i></i><i></i><i></i></div>
      <div class="painel-espera" data-vazio>
        <div><h2><?= e(t('painel.vazio')) ?></h2><p><?= e(t('painel.vazio_texto')) ?></p></div>
        <figure><img src="<?= e($qr) ?>" width="240" height="240" alt=""><figcaption><?= e(t('painel.marcar')) ?></figcaption></figure>
      </div>
      <div class="painel-bilhete" data-bilhete hidden>
        <div class="painel-senha"><p><?= e(t('painel.senha')) ?></p><p class="painel-numero" data-numero></p></div>
        <div class="painel-destino"><p class="painel-balcao" data-balcao data-texto="<?= e(t('balcao.numero_n')) ?>"></p><span class="painel-seta" aria-hidden="true"><?= icone('arrow-right') ?></span></div>
      </div>
    </section>
    <section class="painel-anteriores">
      <h2><?= e(t('painel.anteriores')) ?></h2>
      <p data-nenhuma><?= e(t('painel.nenhuma')) ?></p>
      <ol data-anteriores></ol>
    </section>
  </main>
  <footer class="painel-rua">
    <?= componente('horizonte') ?><?= componente('candongueiro') ?>
    <div class="painel-chao">
    <p data-mensagens="<?= e(json_encode([t('painel.mensagem_1'), t('painel.mensagem_2'), t('painel.mensagem_3')], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>"><?= e(t('painel.mensagem_1')) ?></p>
    <p data-sem-ligacao role="status" hidden><?= e(t('painel.sem_ligacao')) ?></p>
    </div>
  </footer>
  <dialog id="comecar" class="dialog" aria-labelledby="comecar-titulo">
    <form method="dialog">
      <header><h2 id="comecar-titulo"><?= e(t('painel.comecar_titulo')) ?></h2><p><?= e(t('painel.comecar_texto')) ?></p></header>
      <section><label class="flex min-h-11 items-center gap-3"><input type="checkbox" class="input" name="voz" checked><span><?= e(t('painel.voz')) ?></span></label></section>
      <footer><button type="submit" class="btn"><?= e(t('painel.comecar')) ?></button></footer>
    </form>
  </dialog>
  <ol id="toaster" class="toaster" role="list" aria-label="<?= e(t('app.notificacoes')) ?>"></ol>
  <script type="module" src="<?= e(asset('js/fila/painel.js')) ?>"></script>
</body>
</html>
