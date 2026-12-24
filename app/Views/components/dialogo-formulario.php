<?php
/**
 * Diálogo com um formulário. O botão que o abre diz o que grava: ver `prepararFormulario` em ui.js.
 *
 * @var string $id
 * @var string $campos HTML já montado
 * @var string|null $botao texto do botão que confirma
 * @var bool|null $perigo se a acção não se puder anular
 * @var string|null $voltar texto do botão que fecha
 */
?>
<dialog id="<?= e($id) ?>" class="dialog" aria-labelledby="<?= e($id) ?>-titulo">
  <form data-api="" data-recarregar novalidate>
    <header><h2 id="<?= e($id) ?>-titulo"></h2></header>
    <section class="-m-1 grid min-h-0 gap-5 overflow-y-auto p-1"><?= $campos ?></section>
    <p role="alert" data-mensagem class="text-destructive empty:hidden"></p>
    <footer>
      <button type="button" class="btn" data-variant="outline" data-fechar><?= e($voltar ?? t('admin.cancelar')) ?></button>
      <button type="submit" class="btn"<?= ($perigo ?? false) ? ' data-variant="destructive"' : '' ?>><?= e($botao ?? t('admin.guardar')) ?></button>
    </footer>
  </form>
</dialog>
