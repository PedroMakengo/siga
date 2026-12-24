<?php
/**
 * Rodapé do site, com o recorte de uma senha de papel em cima e o friso sona que se desenha ao chegar.
 *
 * @var array<string, mixed>|null $utente
 */
$grupos = [
    [t('rodape.atendimento'), ['marcar' => t('nav.marcar'), 'servicos' => t('nav.servicos'), 'postos' => t('nav.postos'), 'ajuda' => t('nav.ajuda')]],
    [t('nav.conta'), $utente === null
        ? ['entrar' => t('nav.entrar'), 'registo' => t('nav.registo'), 'recuperar-senha' => t('rodape.recuperar')]
        : ['conta/marcacoes' => t('nav.conta/marcacoes'), 'conta/perfil' => t('rodape.dados'), 'conta/seguranca' => t('rodape.seguranca')]],
    [t('rodape.informacao'), ['legal' => t('rodape.legal'), 'privacidade' => t('rodape.privacidade'), 'acessibilidade' => t('rodape.acessibilidade'), 'sugestoes' => t('rodape.sugestoes')]],
];
?>
<footer class="rodape">
  <div class="contentor rodape-cima">
    <div class="rodape-procura">
      <p id="rodape-titulo"><?= e(t('rodape.onde')) ?></p>
      <form action="<?= e(url('postos')) ?>#resultados" role="search" aria-labelledby="rodape-titulo">
        <label class="sr-only" for="rodape-q"><?= e(t('rodape.onde_campo')) ?></label>
        <input id="rodape-q" name="q" type="search" autocomplete="off" placeholder="<?= e(t('rodape.onde_campo')) ?>">
        <button aria-label="<?= e(t('rodape.onde_botao')) ?>"><?= icone('arrow-right') ?></button>
      </form>
    </div>
<?php foreach ($grupos as [$grupo, $itens]): ?>
    <nav aria-label="<?= e($grupo) ?>">
      <p><?= e($grupo) ?></p>
      <ul>
<?php foreach ($itens as $pagina => $texto): ?>
        <li><a href="<?= e(url($pagina)) ?>"><span><?= e($texto) ?></span></a></li>
<?php endforeach ?>
      </ul>
    </nav>
<?php endforeach ?>
  </div>
  <div class="rodape-friso" data-surge aria-hidden="true"><?= componente('sona', ['colunas' => 23, 'linhas' => 2, 'classe' => 'friso']) ?></div>
  <div class="contentor rodape-nota">
    <span class="marca"><?= componente('marca') ?></span>
    <p><?= e(t('rodape.sona')) ?></p>
    <button type="button" data-cimo><?= e(t('rodape.cimo')) ?><?= icone('arrow-up') ?></button>
  </div>
</footer>
