<?php
/**
 * @var string $titulo
 * @var string $conteudo HTML já montado pela view
 * @var string|null $activo chave do módulo aberto
 */
$activo ??= 'inicio';
$funcionario = funcionario_actual();
$permissoes = $funcionario['permissoes'] ?? [];
$nomes = array_values(preg_grep('/^\pL/u', explode(' ', (string) ($funcionario['nome'] ?? ''))) ?: []) ?: [''];
$iniciais = mb_strtoupper(mb_substr($nomes[0], 0, 1) . (count($nomes) > 1 ? mb_substr($nomes[1], 0, 1) : ''));
// O início só tem números: quem não os vê começa no seu ecrã.
$semInicio = !in_array('dashboard.ver', $permissoes, true) && array_intersect(['fila.checkin', 'fila.atender', 'agenda.ver'], $permissoes) !== [];
$menu = [];
foreach (require dirname(__DIR__, 3) . '/config/menu.php' as $grupo => $modulos) {
    foreach ($modulos as $modulo => $dados) {
        [$icone, $permissao] = $dados;
        if ((!isset($dados[2]) || ($funcionario['ambito'] ?? '') === 'GLOBAL' || in_array($dados[2], $funcionario['tipos'] ?? [], true)) && ($modulo === 'inicio' ? !$semInicio : in_array($permissao, $permissoes, true))) {
            $menu[$grupo][$modulo] = $icone;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<?= componente('cabeca', ['titulo' => $titulo, 'csrfUrl' => url('api/v1/admin/auth/csrf'), 'loginUrl' => url('admin/entrar')]) ?>
</head>
<body class="conta gestao">
  <a href="#conteudo" class="btn sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[60]"><?= e(t('app.saltar')) ?></a>

  <aside id="conta-menu" class="conta-lado" popover aria-label="<?= e(t('admin.menu')) ?>">
    <div class="conta-lado-topo">
      <a href="<?= e(url('admin')) ?>" class="marca" title="<?= e(t('admin.backoffice')) ?>"><?= componente('marca') ?><img class="marca-curta" src="<?= e(asset('img/icone-64.png')) ?>" width="64" height="64" alt="<?= e(t('app.nome')) ?>"></a>
      <button type="button" class="conta-fechar" popovertarget="conta-menu" popovertargetaction="hide" aria-label="<?= e(t('app.fechar')) ?>"><?= icone('x') ?></button>
    </div>
    <nav class="gestao-nav" aria-label="<?= e(t('admin.menu')) ?>">
<?php foreach ($menu as $grupo => $modulos): ?>
      <div class="conta-nav" role="group" aria-labelledby="grupo-<?= $grupo ?>">
        <p id="grupo-<?= $grupo ?>"><?= e(t("admin.grupo_{$grupo}")) ?></p>
<?php foreach ($modulos as $modulo => $icone): ?>
        <a href="<?= e(url($modulo === 'inicio' ? 'admin' : "admin/{$modulo}")) ?>"<?= $modulo === $activo ? ' aria-current="page"' : '' ?>><?= icone($icone) ?><span><?= e(t("admin.{$modulo}")) ?></span></a>
<?php endforeach ?>
      </div>
<?php endforeach ?>
    </nav>
    <button type="button" class="conta-recolher" data-recolher aria-expanded="true" aria-controls="conta-menu" data-mostrar="<?= e(t('conta.expandir')) ?>" data-esconder="<?= e(t('conta.recolher')) ?>" aria-label="<?= e(t('conta.recolher')) ?>"><?= icone('chevron-left') ?></button>
  </aside>

  <div class="conta-pagina">
    <header class="conta-topo">
      <h1><?= e($titulo) ?></h1>
      <?= componente('botao-tema') ?>
      <button type="button" class="conta-eu" popovertarget="conta-eu" aria-label="<?= e(t('conta.a_minha', ['nome' => $funcionario['nome'] ?? ''])) ?>"><span class="conta-iniciais"><?= e($iniciais) ?></span></button>
      <div id="conta-eu" class="conta-cartao" popover>
        <p><strong><?= e($funcionario['nome'] ?? '') ?></strong><span><?= e($funcionario['perfil'] ?? '') ?></span></p>
        <a href="<?= e(url('admin/senha')) ?>"><?= icone('key-round') ?><?= e(t('seguranca.mudar_senha')) ?></a>
        <form method="post" action="<?= e(url('admin/sair')) ?>"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button><?= icone('log-out') ?><?= e(t('nav.sair')) ?></button></form>
      </div>
      <button type="button" class="conta-abrir" popovertarget="conta-menu" aria-label="<?= e(t('app.abrir_menu')) ?>"><?= icone('menu') ?></button>
    </header>
    <main id="conteudo" class="gestao-corpo" tabindex="-1">
<?= $conteudo ?>
    </main>
  </div>

  <ol id="toaster" class="toaster" role="list" aria-label="<?= e(t('app.notificacoes')) ?>"></ol>
</body>
</html>
