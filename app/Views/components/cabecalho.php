<?php
/**
 * Cabeçalho do site: transparente sobre as fotografias, barra cheia ao descer, sempre com o contentor das secções (js/site/cabecalho.js).
 *
 * @var array<string, mixed>|null $utente
 */
$actual = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$ligacoes = ['servicos' => t('nav.servicos'), 'postos' => t('nav.postos'), 'ajuda' => t('nav.ajuda')];
$conta = $utente === null
    ? ['entrar' => t('nav.entrar'), 'registo' => t('nav.registo')]
    : ['conta' => t('nav.conta'), 'conta/marcacoes' => t('nav.conta/marcacoes')];
?>
<header class="topo" data-topo>
  <div class="topo-barra">
    <a href="<?= e(url()) ?>" class="marca"><?= componente('marca') ?></a>
    <nav class="topo-nav" aria-label="<?= e(t('nav.principal')) ?>" data-deslize>
      <span class="topo-deslize" aria-hidden="true"></span>
<?php foreach ($ligacoes as $pagina => $texto): ?>
      <a href="<?= e(url($pagina)) ?>"<?= str_contains($actual, "/{$pagina}") ? ' aria-current="page"' : '' ?>><?= e($texto) ?></a>
<?php endforeach ?>
    </nav>
    <div class="topo-accoes">
      <?= componente('botao-tema') ?>
<?php if ($utente === null): ?>
      <a class="topo-ligacao" href="<?= e(url('entrar')) ?>"><?= e(t('nav.entrar')) ?></a>
<?php else: ?>
      <a class="topo-ligacao" href="<?= e(url('conta/marcacoes')) ?>"><?= e(t('marcacoes.separador')) ?></a>
      <a class="topo-ligacao" href="<?= e(url('conta')) ?>" title="<?= e(t('nav.conta')) ?>"><?= icone('user') ?><?= e(explode(' ', (string) $utente['nome_completo'])[0]) ?></a>
      <form method="post" action="<?= e(url('sair')) ?>" class="topo-ligacao"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button aria-label="<?= e(t('nav.sair')) ?>" title="<?= e(t('nav.sair')) ?>"><?= icone('log-out') ?></button></form>
<?php endif ?>
      <a class="topo-marcar" href="<?= e(url('marcar')) ?>"><?= e(t('nav.marcar')) ?><?= icone('arrow-right') ?></a>
      <button type="button" class="topo-menu" popovertarget="menu-movel" aria-label="<?= e(t('app.abrir_menu')) ?>"><span></span><span></span></button>
    </div>
  </div>
  <span class="topo-progresso" aria-hidden="true"></span>
</header>

<div id="menu-movel" popover class="menu-movel">
  <div class="menu-topo">
    <span class="marca"><?= componente('marca') ?></span>
    <button type="button" class="menu-fechar" popovertarget="menu-movel" popovertargetaction="hide" aria-label="<?= e(t('app.fechar')) ?>"><?= icone('x') ?></button>
  </div>
  <nav aria-label="<?= e(t('nav.principal')) ?>">
<?php foreach ($ligacoes as $pagina => $texto): ?>
    <a class="menu-grande" href="<?= e(url($pagina)) ?>"><?= e($texto) ?><?= icone('arrow-right') ?></a>
<?php endforeach ?>
    <div class="menu-conta">
<?php foreach ($conta as $pagina => $texto): ?>
      <a href="<?= e(url($pagina)) ?>"><?= e($texto) ?></a>
<?php endforeach ?>
<?php if ($utente !== null): ?>
      <form method="post" action="<?= e(url('sair')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button><?= e(t('nav.sair')) ?></button></form>
<?php endif ?>
    </div>
    <a class="menu-marcar" href="<?= e(url('marcar')) ?>"><?= e(t('nav.marcar')) ?><?= icone('arrow-right') ?></a>
  </nav>
</div>
