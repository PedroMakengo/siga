<?php
/**
 * Fotografia de public/assets/img/fotos, em WebP e em mais de um tamanho.
 *
 * @var string $nome
 * @var list<int> $larguras da mais pequena para a maior
 * @var string $alt vazio se for só decorativa
 * @var string|null $classe
 * @var string|null $tamanhos atributo sizes
 * @var bool|null $urgente está no primeiro ecrã
 */
$endereco = static fn (int $l): string => asset("img/fotos/{$nome}-{$l}.webp");
?>
<img<?= atributos([
    'src' => $endereco($larguras[0]),
    'srcset' => implode(', ', array_map(static fn (int $l): string => $endereco($l) . " {$l}w", $larguras)),
    'sizes' => $tamanhos ?? '100vw',
    'alt' => $alt,
    'class' => $classe ?? null,
    'loading' => ($urgente ?? false) ? null : 'lazy',
    'fetchpriority' => ($urgente ?? false) ? 'high' : null,
    'decoding' => 'async',
]) ?>>
