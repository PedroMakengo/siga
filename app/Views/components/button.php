<?php
/**
 * @var string $texto
 * @var string|null $variante primary | secondary | outline | ghost | link | destructive
 * @var string|null $tamanho sm | lg
 * @var string|null $icone
 * @var string|null $href se existir, é uma ligação com aspecto de botão
 * @var array<string, string|int|bool|null>|null $atributos
 */
$atributos = ($atributos ?? []) + [
    'data-variant' => $variante ?? null,
    'data-size' => $tamanho ?? null,
];
$etiqueta = isset($href) ? 'a' : 'button';
$atributos += isset($href) ? ['href' => $href] : ['type' => 'button'];
$atributos['class'] = trim('btn ' . ($atributos['class'] ?? ''));
?>
<<?= $etiqueta . atributos($atributos) ?>><?= isset($icone) ? icone($icone) : '' ?><?= e($texto) ?></<?= $etiqueta ?>>
