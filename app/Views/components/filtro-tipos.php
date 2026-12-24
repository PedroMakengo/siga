<?php
/**
 * Tipos de estabelecimento, para mostrar só um. Com um único tipo não aparece nada.
 *
 * @var array<string, int> $tipos tipo => quantos estabelecimentos
 * @var string|null $tipo o escolhido
 * @var string $caminho
 * @var array<string, string>|null $filtros outros filtros a manter no endereço
 * @var string|null $ancora
 * @var bool|null $passo trocado pelo assistente de marcação, sem recarregar
 */
if (count($tipos) < 2) {
    return;
}
$configuracao = require dirname(__DIR__, 3) . '/config/tipos.php';
$para = static fn (string $escolhido): string => url($caminho) . rtrim('?' . http_build_query(array_filter(['tipo' => $escolhido] + ($filtros ?? []), static fn (string $v): bool => $v !== '')), '?') . ($ancora ?? '');
?>
<nav class="tipos" aria-label="<?= e(t('tipo.titulo')) ?>">
<?php foreach (['' => 0] + $tipos as $nome => $n): ?>
  <a href="<?= e($para((string) $nome)) ?>"<?= (string) $nome === ($tipo ?? '') ? ' aria-current="true"' : '' ?><?= ($passo ?? false) ? ' data-passo' : '' ?>><?= $nome === '' ? '' : icone($configuracao[$nome]['icone']) ?><?= e($nome === '' ? t('filtro.todos') : t("tipo.{$nome}")) ?></a>
<?php endforeach ?>
</nav>
