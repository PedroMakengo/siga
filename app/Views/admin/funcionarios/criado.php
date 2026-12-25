<?php
/**
 * Depois de criar a conta: o que ficou feito e o que se segue, sem formulário.
 *
 * @var array<string, mixed> $f
 * @var array<int, string> $postos
 */
$onde = $f['ambito'] === 'GLOBAL' ? t('metricas.todos_postos') : implode(', ', array_intersect_key($postos, array_flip($f['postos'])));
?>
<section class="quadro equipa-feito" role="status">
  <span class="equipa-feito-sinal"><?= icone('check') ?></span>
  <h2><?= e(t('funcionario.criado', ['nome' => $f['nome']])) ?></h2>
  <p><?= e(t('funcionario.criado_texto', ['email' => $f['email']])) ?></p>
  <dl class="utente-dados">
    <div><dt><?= e(t('funcionario.perfil')) ?></dt><dd><?= e($f['perfil']) ?></dd></div>
    <div><dt><?= e(t('funcionario.onde')) ?></dt><dd><?= e($onde) ?></dd></div>
  </dl>
  <div class="equipa-feito-accoes">
    <?= componente('button', ['texto' => t('funcionario.criar_outro'), 'icone' => 'user-plus', 'href' => url('admin/funcionarios/novo')]) ?>
    <?= componente('button', ['texto' => t('funcionario.ver_ficha'), 'variante' => 'outline', 'href' => url("admin/funcionarios/{$f['id']}")]) ?>
    <?= componente('button', ['texto' => t('funcionario.ir_lista'), 'variante' => 'ghost', 'href' => url('admin/funcionarios')]) ?>
  </div>
  <p class="quadro-nota"><?= e(t('funcionario.criado_ajuda')) ?></p>
</section>
