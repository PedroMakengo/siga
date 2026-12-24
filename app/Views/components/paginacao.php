<?php
/**
 * @var App\Shared\Pagina $pagina
 * @var string $caminho
 * @var array<string, string> $filtros
 */
$ligacao = static fn (int $n): string => url($caminho) . '?' . http_build_query(array_filter($filtros, static fn (string $v): bool => $v !== '') + ['pagina' => $n]);
?>
<nav class="flex flex-wrap items-center gap-3 text-sm" aria-label="<?= e(t('paginacao.titulo')) ?>">
  <p class="mr-auto text-muted-foreground"><?= e(t('paginacao.total', ['total' => $pagina->total])) ?></p>
<?php if ($pagina->ultima() > 1): ?>
<?php if ($pagina->actual > 1): ?>
  <?= componente('button', ['texto' => t('paginacao.anterior'), 'href' => $ligacao($pagina->actual - 1), 'variante' => 'outline', 'tamanho' => 'sm', 'icone' => 'chevron-left']) ?>
<?php endif ?>
  <p><?= e(t('paginacao.posicao', ['actual' => $pagina->actual, 'ultima' => $pagina->ultima()])) ?></p>
<?php if ($pagina->actual < $pagina->ultima()): ?>
  <?= componente('button', ['texto' => t('paginacao.seguinte'), 'href' => $ligacao($pagina->actual + 1), 'variante' => 'outline', 'tamanho' => 'sm']) ?>
<?php endif ?>
<?php endif ?>
</nav>
