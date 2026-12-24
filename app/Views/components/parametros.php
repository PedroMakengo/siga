<?php
/**
 * Valores próprios de um posto. O campo vazio usa o valor global.
 *
 * @var string $api
 * @var list<array{chave: string, descricao: string, global: string, valor: ?string, minimo: int, maximo: int}> $parametros
 */
?>
<form class="grid gap-5" data-api="<?= e($api) ?>" data-metodo="PUT" data-aviso="<?= e(t('admin.guardado')) ?>" novalidate>
<?php foreach ($parametros as $p): ?>
  <?= componente('campo', [
      'nome' => $p['chave'], 'etiqueta' => $p['descricao'], 'tipo' => 'number', 'valor' => $p['valor'], 'ajuda' => t('parametro.global', ['valor' => $p['global']]),
      'atributos' => ['min' => $p['minimo'], 'max' => $p['maximo'], 'placeholder' => $p['global']],
  ]) ?>
<?php endforeach ?>
  <?= componente('enviar', ['texto' => t('admin.guardar')]) ?>
</form>
