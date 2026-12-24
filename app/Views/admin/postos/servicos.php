<?php
/**
 * @var array<string, mixed> $posto
 * @var list<array<string, mixed>> $servicos por categoria
 */
$categorias = [];
foreach ($servicos as $servico) {
    $categorias[$servico['categoria']][] = $servico;
}
?>
<div class="posto">
  <?= componente('posto-cabeca', compact('posto', 'separador', 'separadores', 'global', 'pronto')) ?>
<?php if ($servicos === []): ?>
  <section class="quadro"><p class="fila-vazia"><?= e(t('servico.nenhum')) ?></p></section>
<?php else: ?>
  <form class="quadro posto-form" data-api="admin/postos/<?= (int) $posto['id'] ?>/servicos" data-metodo="PUT" <?= $pronto === [] ? 'data-aviso="' . e(t('admin.guardado')) . '"' : 'data-recarregar' ?> novalidate>
    <h2><?= e(t('posto.que_servicos')) ?></h2>
    <p class="equipa-nota"><?= e(t('posto.servicos_ajuda')) ?></p>
<?php foreach ($categorias as $categoria => $lista): ?>
    <h3 class="posto-categoria"><?= e($categoria) ?></h3>
    <ul class="posto-servicos">
<?php foreach ($lista as $servico): $nome = "servicos[{$servico['id']}]"; ?>
      <li data-campo="servicos.<?= (int) $servico['id'] ?>">
        <label><input type="checkbox" class="input" name="<?= e($nome) ?>[activo]"<?= (int) $servico['no_posto'] === 1 ? ' checked' : '' ?>><span class="posto-letra" title="<?= e(t('campo.letra_senha')) ?>"><?= e($servico['letra_senha']) ?></span><span><?= e($servico['nome']) ?></span></label>
        <div class="posto-limites">
          <label><?= e(t('posto.quota')) ?><input class="input" type="number" min="0" max="100" name="<?= e($nome) ?>[quota]" value="<?= e($servico['quota_walkin_pct']) ?>" aria-label="<?= e(t('posto.quota') . ': ' . $servico['nome']) ?>"></label>
          <label><?= e(t('posto.maximo')) ?><input class="input" type="number" min="1" name="<?= e($nome) ?>[maximo]" value="<?= e($servico['capacidade_max_dia']) ?>" placeholder="<?= e(t('posto.sem_maximo')) ?>" aria-label="<?= e(t('posto.maximo') . ': ' . $servico['nome']) ?>"></label>
        </div>
        <div role="alert" data-erro class="equipa-erro"></div>
      </li>
<?php endforeach ?>
    </ul>
<?php endforeach ?>
    <div class="equipa-enviar"><?= componente('enviar', ['texto' => t('admin.guardar')]) ?></div>
  </form>
<?php endif ?>
</div>
