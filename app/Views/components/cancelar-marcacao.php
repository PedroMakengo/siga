<?php /** Diálogo de cancelamento. O botão que o abre está em `marcacao-accoes`. */ ?>
<dialog id="cancelar-marcacao" class="dialog" aria-labelledby="cancelar-marcacao-titulo">
  <form data-api="" data-recarregar novalidate>
    <header><h2 id="cancelar-marcacao-titulo"></h2><p><?= e(t('marcacao.cancelar_texto')) ?></p></header>
    <section><?= componente('campo', ['nome' => 'motivo', 'etiqueta' => t('marcacao.motivo'), 'atributos' => ['maxlength' => 255]]) ?></section>
    <p role="alert" data-mensagem class="text-destructive empty:hidden"></p>
    <footer>
      <button type="button" class="btn" data-variant="outline" data-fechar autofocus><?= e(t('marcacao.nao_cancelar')) ?></button>
      <button type="submit" class="btn" data-variant="destructive"><?= e(t('marcacao.sim_cancelar')) ?></button>
    </footer>
  </form>
</dialog>
