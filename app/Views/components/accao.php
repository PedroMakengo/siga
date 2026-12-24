<?php
/**
 * Botão que faz um pedido à API e recarrega a página.
 *
 * @var string $api
 * @var string $texto
 * @var string|null $metodo
 * @var string|null $confirmar id do diálogo `confirmar`
 * @var string|null $sobre o registo a que se refere, para quem usa leitor de ecrã
 */
?>
<form<?= atributos(['data-api' => $api, 'data-metodo' => $metodo ?? null, 'data-confirmar' => $confirmar ?? null, 'data-recarregar' => true]) ?>>
  <button type="submit" class="btn" data-variant="outline" data-size="sm"><?= e($texto) ?><?php if (isset($sobre)): ?><span class="sr-only"> <?= e($sobre) ?></span><?php endif ?></button>
</form>
