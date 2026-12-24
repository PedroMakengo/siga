<?php
/**
 * @var bool $activo
 * @var string|null $de de que se fala, porque a palavra pode mudar de género: 'posto' ou 'servico'
 */
$de ??= 'admin';
?>
<span class="badge <?= $activo ? 'text-sucesso' : 'text-muted-foreground' ?>" data-variant="outline"><?= e(t($activo ? "{$de}.activo" : "{$de}.inactivo")) ?></span>
