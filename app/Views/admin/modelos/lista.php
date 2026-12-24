<?php
/**
 * Uma linha por mensagem, com um botão para cada canal em que segue.
 *
 * @var array{utentes: list<array<string, mixed>>, funcionarios: list<array<string, mixed>>} $grupos
 */
$seccoes = ['marcacoes' => [], 'conta' => [], 'funcionarios' => []];
foreach ($grupos as $grupo => $modelos) {
    foreach ($modelos as $m) {
        $seccoes[$grupo === 'funcionarios' ? $grupo : (str_starts_with($m['chave'], 'conta_') ? 'conta' : 'marcacoes')][$m['chave']][] = $m;
    }
}
?>
<p class="text-sm text-muted-foreground"><?= e(t('modelo.texto')) ?></p>
<div class="modelos">
<?php foreach ($seccoes as $seccao => $mensagens): ?>
  <section class="quadro" aria-labelledby="modelos-<?= $seccao ?>">
    <h2 id="modelos-<?= $seccao ?>"><?= e(t("modelo.seccao_{$seccao}")) ?></h2>
    <ul>
<?php foreach ($mensagens as $chave => $canais): ?>
      <li>
        <div class="fila-quem"><strong><?= e(t("modelo.{$chave}")) ?></strong><small><?= e(t("modelo.{$chave}_quando")) ?></small></div>
<?php foreach ($canais as $m): $ligado = $m['activo'] === 1; ?>
        <a href="<?= e(url("admin/modelos/{$m['id']}")) ?>"<?= $ligado ? '' : ' data-desligada' ?>><?= icone($m['canal'] === 'EMAIL' ? 'mail' : 'smartphone') ?><span class="sr-only"><?= e(t("modelo.{$chave}")) ?>: </span><span class="modelos-canal"><?= e(t("modelo.canal_{$m['canal']}")) ?><?php if (!$ligado): ?> <small><?= e(t('modelo.desligada')) ?></small><?php endif ?></span><?php if ($m['alterado']): ?><i title="<?= e(t('modelo.alterado')) ?>"></i><span class="sr-only"> (<?= e(t('modelo.alterado')) ?>)</span><?php endif ?></a>
<?php endforeach ?>
      </li>
<?php endforeach ?>
    </ul>
  </section>
<?php endforeach ?>
</div>
