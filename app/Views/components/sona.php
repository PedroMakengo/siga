<?php
/**
 * Desenho inspirado nos sona, a arte cokwe de desenhar na areia: uma só linha contorna todos os pontos e volta ao início.
 * A linha é a de uma bola de bilhar num rectângulo; é única quando colunas e linhas não têm divisores comuns.
 *
 * @var int $colunas
 * @var int $linhas
 * @var string $classe
 */
$onda = static function (float $t, int $lado): float {
    $t = fmod($t, 2 * $lado);

    return $t <= $lado ? $t : 2 * $lado - $t;
};
[$largura, $altura] = [2 * $colunas, 2 * $linhas];
$ponto = static fn (float $t): array => [$onda($t + 1, $largura), $onda($t, $altura)];
$txt = static fn (float $x, float $y): string => round($x * 10, 1) . ' ' . round($y * 10, 1);

$linha = 'M' . $txt(...$ponto(0.5));
for ($t = 1; $t <= 4 * $colunas * $linhas; $t++) {
    [$x, $y] = $ponto($t);
    $meio = $txt(...$ponto($t + 0.5));
    // Nas bordas a linha dá a volta ao ponto, em vez de fazer bico.
    $foraX = $x <= 0 ? -0.45 : ($x >= $largura ? 0.45 : 0);
    $foraY = $y <= 0 ? -0.45 : ($y >= $altura ? 0.45 : 0);
    $linha .= $foraX === 0 && $foraY === 0 ? 'L' . $meio : 'Q' . $txt($x + $foraX, $y + $foraY) . ' ' . $meio;
}
$pontos = '';
for ($c = 0; $c < $colunas; $c++) {
    for ($l = 0; $l < $linhas; $l++) {
        $pontos .= 'M' . $txt(2 * $c + 1, 2 * $l + 1) . 'h0';
    }
}
?>
<svg class="sona <?= e($classe) ?>" viewBox="-5 -5 <?= $largura * 10 + 10 ?> <?= $altura * 10 + 10 ?>" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
  <path class="sona-pontos" d="<?= $pontos ?>"/>
  <path class="sona-linha" pathLength="1" d="<?= $linha ?>Z"/>
</svg>
