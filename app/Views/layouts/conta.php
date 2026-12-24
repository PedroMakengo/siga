<?php
/**
 * Área do utente: menu ao lado, que se pode recolher, e um topo com a conta. No telemóvel, barra em baixo e o mesmo menu numa gaveta.
 *
 * @var string $titulo
 * @var string $conteudo HTML já montado pela view
 * @var string $activo inicio | marcacoes | marcar | dependentes | perfil | seguranca
 */
$utente = utente_actual();
$menu = [
    'inicio' => ['conta', 'house', t('conta.menu_inicio')],
    'marcacoes' => ['conta/marcacoes', 'calendar-days', t('marcacoes.separador')],
    'dependentes' => ['conta/dependentes', 'users', t('dependentes.titulo')],
    'perfil' => ['conta/perfil', 'id-card', t('perfil.titulo')],
    'seguranca' => ['conta/seguranca', 'shield-check', t('seguranca.titulo')],
];
$nomes = array_values(preg_grep('/^\pL/u', explode(' ', (string) ($utente['nome_completo'] ?? ''))) ?: []) ?: [''];
$curto = count($nomes) > 1 ? "{$nomes[0]} " . end($nomes) : $nomes[0];
$site = ['servicos' => t('nav.servicos'), 'postos' => t('nav.postos'), 'ajuda' => t('nav.ajuda')];
$aqui = static fn (string $pagina): string => $pagina === $activo ? ' aria-current="page"' : '';
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<?= componente('cabeca-site', ['titulo' => $titulo]) ?>
</head>
<body class="conta">
  <a href="#conteudo" class="btn sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"><?= e(t('app.saltar')) ?></a>

  <aside id="conta-menu" class="conta-lado" popover aria-label="<?= e(t('nav.conta')) ?>">
    <div class="conta-lado-topo">
      <a href="<?= e(url()) ?>" class="marca" title="<?= e(t('conta.ir_ao_site')) ?>"><?= componente('marca') ?><img class="marca-curta" src="<?= e(asset('img/icone-64.png')) ?>" width="64" height="64" alt="<?= e(t('app.nome')) ?>"></a>
      <button type="button" class="conta-fechar" popovertarget="conta-menu" popovertargetaction="hide" aria-label="<?= e(t('app.fechar')) ?>"><?= icone('x') ?></button>
    </div>
    <nav class="conta-nav" aria-label="<?= e(t('nav.conta')) ?>">
<?php foreach ($menu as $pagina => [$caminho, $icone, $texto]): ?>
      <a href="<?= e(url($caminho)) ?>"<?= $aqui($pagina) ?>><?= icone($icone) ?><span><?= e($texto) ?></span></a>
<?php endforeach ?>
    </nav>
    <nav class="conta-nav conta-nav-site" aria-label="<?= e(t('nav.principal')) ?>">
<?php foreach ($site as $caminho => $texto): ?>
      <a href="<?= e(url($caminho)) ?>"><?= e($texto) ?></a>
<?php endforeach ?>
    </nav>
    <button type="button" class="conta-recolher" data-recolher aria-expanded="true" aria-controls="conta-menu" data-mostrar="<?= e(t('conta.expandir')) ?>" data-esconder="<?= e(t('conta.recolher')) ?>" aria-label="<?= e(t('conta.recolher')) ?>"><?= icone('chevron-left') ?></button>
  </aside>

  <div class="conta-pagina">
    <header class="conta-topo">
      <a href="<?= e(url()) ?>" class="marca"><?= componente('marca') ?></a>
      <nav class="conta-site" aria-label="<?= e(t('nav.principal')) ?>">
<?php foreach ($site as $caminho => $texto): ?>
        <a href="<?= e(url($caminho)) ?>"><?= e($texto) ?></a>
<?php endforeach ?>
      </nav>
      <a class="btn conta-marcar" href="<?= e(url('marcar')) ?>"<?= $aqui('marcar') ?>><?= icone('plus') ?><?= e(t('nav.marcar')) ?></a>
      <?= componente('botao-tema') ?>
      <button type="button" class="conta-eu" popovertarget="conta-eu" aria-label="<?= e(t('conta.a_minha', ['nome' => $curto])) ?>"><span class="conta-iniciais"><?= e(mb_strtoupper(mb_substr($nomes[0], 0, 1) . (count($nomes) > 1 ? mb_substr((string) end($nomes), 0, 1) : ''))) ?></span></button>
      <div id="conta-eu" class="conta-cartao" popover>
        <p><strong><?= e($curto) ?></strong><span><?= e($utente['email'] ?? '') ?></span></p>
        <form method="post" action="<?= e(url('sair')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button><?= icone('log-out') ?><?= e(t('nav.sair')) ?></button></form>
      </div>
      <button type="button" class="conta-abrir" popovertarget="conta-menu" aria-label="<?= e(t('app.abrir_menu')) ?>"><?= icone('menu') ?></button>
    </header>
<?= componente('email-por-verificar', ['utente' => $utente]) ?>
    <p id="sem-ligacao" class="border-b bg-muted px-4 py-3 text-center text-sm" role="status" hidden><?= e(t('offline.aviso')) ?></p>
    <main id="conteudo" class="conta-corpo" tabindex="-1">
<?= $conteudo ?>
    </main>
  </div>

  <nav class="conta-barra" aria-label="<?= e(t('conta.atalhos')) ?>">
<?php foreach (['inicio', 'marcacoes', 'marcar', 'perfil', 'seguranca'] as $pagina): [$caminho, $icone, $texto] = $menu[$pagina] ?? ['marcar', 'calendar-plus', t('marcar.curto')]; ?>
    <a href="<?= e(url($caminho)) ?>"<?= $aqui($pagina) . ($pagina === 'marcar' ? ' class="conta-barra-marcar"' : '') ?>><?= icone($icone) ?><span><?= e($pagina === 'perfil' ? t('perfil.curto') : $texto) ?></span></a>
<?php endforeach ?>
  </nav>

  <ol id="toaster" class="toaster" role="list" aria-label="<?= e(t('app.notificacoes')) ?>"></ol>
</body>
</html>
