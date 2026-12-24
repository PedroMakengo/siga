<?php
/**
 * Diálogo de confirmação. Abre-se com `data-abrir="<id>"` num botão.
 *
 * @var string $id
 * @var string $titulo
 * @var string $texto
 * @var string $confirmar texto do botão que confirma
 * @var string|null $variante do botão que confirma. Por omissão, destructive
 * @var string $voltar texto do botão que não faz nada
 */
?>
<dialog id="<?= e($id) ?>" class="alert-dialog" aria-labelledby="<?= e($id) ?>-titulo" aria-describedby="<?= e($id) ?>-texto">
  <form method="dialog">
    <header>
      <h2 id="<?= e($id) ?>-titulo"><?= e($titulo) ?></h2>
      <p id="<?= e($id) ?>-texto"><?= e($texto) ?></p>
    </header>
    <footer>
      <button class="btn" data-variant="outline" value="voltar" autofocus><?= e($voltar) ?></button>
      <button class="btn"<?= atributos(['data-variant' => isset($variante) ? $variante : 'destructive']) ?> value="confirmar"><?= e($confirmar) ?></button>
    </footer>
  </form>
</dialog>
