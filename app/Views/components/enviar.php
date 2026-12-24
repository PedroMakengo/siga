<?php
/** Mensagem geral do formulário e botão de envio. @var string $texto */
?>
<p role="alert" data-mensagem class="text-sm text-destructive empty:hidden"></p>
<?= componente('button', ['texto' => $texto, 'atributos' => ['type' => 'submit', 'class' => 'w-full sm:w-auto']]) ?>
