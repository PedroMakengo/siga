<?php
/**
 * Cabeça comum aos separadores de um posto (js/admin/posto.js).
 *
 * @var array<string, mixed> $posto
 * @var string $separador
 * @var list<string> $separadores
 * @var bool $global
 * @var array<string, bool> $pronto o que falta para activar; vazio se já estiver activo
 */
$base = "admin/postos/{$posto['id']}";
$itens = [];
foreach ($separadores as $nome) {
    $itens["{$base}/{$nome}"] = t("posto.separador_{$nome}");
}
$activo = (int) $posto['activo'] === 1;
?>
<a class="gestao-voltar" href="<?= e(url('admin/postos')) ?>"><?= icone('chevron-left') ?><?= e(t('admin.postos')) ?></a>
<section class="quadro">
  <div class="utente-topo">
    <span class="relatorio-icone"><?= icone((require dirname(__DIR__, 3) . '/config/tipos.php')[$posto['tipo']]['icone']) ?></span>
    <div><h2><?= e($posto['nome']) ?></h2><p class="equipa-perfil"><?= componente('activo', ['activo' => $activo, 'de' => 'posto']) ?><?= e(t("tipo.{$posto['tipo']}") . " · {$posto['codigo']} · {$posto['municipio']}, {$posto['provincia']}") ?></p></div>
<?php if ($activo): ?>
    <a class="btn" data-variant="outline" data-size="icon" href="<?= e(url('postos/' . strtolower($posto['codigo']))) ?>" target="_blank" rel="noopener" title="<?= e(t('posto.ver_portal')) ?>" aria-label="<?= e(t('posto.ver_portal')) ?>"><?= icone('eye') ?></a>
<?php endif ?>
<?php if ($global && $activo): ?>
    <button type="button" class="btn" data-variant="outline" data-size="icon" popovertarget="menu-posto" aria-label="<?= e(t('agenda.mais', ['codigo' => $posto['nome']])) ?>"><?= icone('ellipsis-vertical') ?></button>
    <div id="menu-posto" class="agenda-menu" popover>
      <form data-api="<?= e($base) ?>/desactivar" data-confirmar="confirmar-posto" data-recarregar><button type="submit" data-perigo><?= icone('ban') ?><?= e(t('posto.desactivar')) ?></button></form>
    </div>
<?php endif ?>
  </div>
</section>
<?php if (!$activo): ?>
<section class="inicio-avisos posto-pronto" aria-label="<?= e(t('admin.estado')) ?>">
  <p><strong><?= e(t('posto.por_abrir')) ?></strong> <?= e(t('posto.inactivo_aviso')) ?></p>
  <ul>
<?php foreach ($pronto as $nome => $feito): ?>
    <li<?= $feito ? ' data-feito' : '' ?>><?= icone($feito ? 'circle-check' : 'circle-alert') ?><?php if (in_array($nome, $separadores, true)): ?><a href="<?= e(url("{$base}/{$nome}")) ?>"><?= e(t("posto.separador_{$nome}")) ?></a><?php else: ?><?= e(t("posto.separador_{$nome}")) ?><?php endif ?><span class="sr-only">: <?= e(t($feito ? 'posto.feito' : 'posto.falta')) ?></span></li>
<?php endforeach ?>
  </ul>
<?php if ($global): ?>
  <form data-api="<?= e($base) ?>/activar" data-recarregar><?= componente('button', ['texto' => t('posto.activar'), 'tamanho' => 'sm', 'variante' => in_array(false, $pronto, true) ? 'outline' : null, 'atributos' => ['type' => 'submit']]) ?></form>
<?php endif ?>
</section>
<?php endif ?>
<?= componente('separadores', ['etiqueta' => $posto['nome'], 'activo' => "{$base}/{$separador}", 'itens' => $itens]) ?>
<?= componente('confirmar', ['id' => 'confirmar-posto', 'titulo' => t('posto.desactivar_titulo'), 'texto' => t('posto.desactivar_texto'), 'confirmar' => t('posto.desactivar'), 'voltar' => t('admin.cancelar')]) ?>
<script type="module" src="<?= e(asset('js/admin/posto.js')) ?>"></script>
