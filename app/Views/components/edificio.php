<?php
/**
 * O edifício de um posto: com as luzes acesas e a porta aberta, ou com as grades corridas.
 *
 * @var bool $aberto
 * @var bool|null $sinal logótipo no telhado (só em fundos escuros)
 */
?>
<?php if ($sinal ?? false): ?><img src="<?= e(asset('img/logo-claro.webp')) ?>" width="820" height="220" alt="" loading="lazy"><?php endif ?>
<svg class="edificio" viewBox="0 0 220 120" aria-hidden="true"><path class="edificio-parede" d="M12 34h196v86H12z"/><path class="c-azul" d="M0 14h220v24H0z"/><?php if ($aberto): ?><path class="c-noite" d="M88 58h44v62H88z"/><path class="c-ciano" d="M28 56h42v30H28zM150 56h42v30h-42z"/><path class="edificio-luz" d="M94 64h32v56H94z"/><?php else: ?><path class="c-noite" d="M88 58h44v62H88zM28 56h42v30H28zM150 56h42v30h-42z"/><path class="edificio-grade" d="M88 68h44M88 78h44M88 88h44M88 98h44M88 108h44M28 64h42M28 72h42M28 80h42M150 64h42M150 72h42M150 80h42"/><?php endif ?></svg>
