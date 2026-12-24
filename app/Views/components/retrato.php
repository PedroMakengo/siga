<?php
/**
 * Fotografia de um médico ou, sem ela, as iniciais. O nome está sempre escrito ao lado.
 *
 * @var string $nome
 * @var string|null $fotografia
 */
?>
<?php if (($fotografia ?? null) === null): ?>
<?= componente('iniciais', ['nome' => (string) preg_replace('/^Dr\.?ª?\s+/u', '', $nome)]) ?>
<?php else: ?>
<span class="conta-iniciais retrato"><img src="<?= e(url("medicos/{$fotografia}.jpg")) ?>" alt="" width="80" height="80" loading="lazy"></span>
<?php endif ?>
