<?php
/**
 * Desenho animado de uma pergunta da ajuda. Parado, mostra o fim; o movimento está em js/site/cenas.js.
 *
 * @var string $nome
 * @var array<string, int> $p parâmetros em vigor
 */
$dias = min(34, max(1, $p['antecedencia_max_dias']));
$faltas = min(5, max(1, $p['faltas_limite']));
$atraso = min(60, max(1, $p['tolerancia_atraso_min']));
$certo = '<path class="t-branco" d="M-9 0l6 7 12-14"/>';
?>
<svg class="cena-arte" data-cena="<?= e($nome) ?>" viewBox="0 0 480 360" aria-hidden="true"<?= $nome === 'atraso' ? ' data-minutos="' . $atraso . '"' : '' ?>>
<?php if ($nome === 'marcar'): ?>
  <rect class="c-branco" x="54" y="26" width="372" height="312" rx="30"/>
  <path class="c-noite" d="M84 26h312a30 30 0 0 1 30 30v36H54V56a30 30 0 0 1 30-30z"/>
  <path class="t-branco" d="M130 12v32M350 12v32"/>
<?php for ($d = 0; $d < 35; $d++): [$x, $y] = [82 + ($d % 7) * 46, 110 + intdiv($d, 7) * 43]; ?>
  <rect class="c-claro" x="<?= $x ?>" y="<?= $y ?>" width="38" height="34" rx="9"/>
<?php if ($d >= 1 && $d <= $dias): ?>
  <rect class="c-ciano" data-a="dia" x="<?= $x ?>" y="<?= $y ?>" width="38" height="34" rx="9"/>
<?php endif; endfor ?>
  <g transform="translate(<?= 101 + (min(17, $dias) % 7) * 46 ?> <?= 127 + intdiv(min(17, $dias), 7) * 43 ?>)"><g data-a="escolhido"><circle class="c-azul" r="33"/><g transform="scale(1.4)"><?= $certo ?></g></g></g>
<?php elseif ($nome === 'mudar'): ?>
  <path class="t-ciano" data-a="arco" pathLength="1" d="M112 74C160 4 320 4 366 68"/>
<?php foreach ([[14, 18, 'antes'], [18, 270, 'depois']] as [$numero, $x, $qual]): ?>
  <g transform="translate(<?= $x ?> 92)"><g data-a="<?= $qual ?>">
    <rect class="c-branco" width="192" height="206" rx="28"/>
    <path class="<?= $qual === 'antes' ? 'c-noite' : 'c-azul' ?>" d="M28 0h136a28 28 0 0 1 28 28v18H0V28A28 28 0 0 1 28 0z"/>
    <text class="cena-numero" x="96" y="146" text-anchor="middle"><?= $numero ?></text>
  </g></g>
<?php endforeach ?>
  <g transform="translate(366 306)"><g data-a="talao"><path class="c-ciano" d="M-78-34h156v20a14 14 0 0 0 0 28v20h-156v-20a14 14 0 0 0 0-28z"/><path class="t-noite" d="M-46-8h54M-46 10h34"/><g transform="translate(46 0)"><circle class="c-noite" r="19"/><?= $certo ?></g></g></g>
<?php elseif ($nome === 'faltar'): ?>
<?php $largura = min(130, intdiv(480 - ($faltas - 1) * 22, $faltas)); $inicio = (480 - $faltas * $largura - ($faltas - 1) * 22) / 2; ?>
<?php for ($f = 0; $f < $faltas; $f++): ?>
  <g transform="translate(<?= $inicio + $f * ($largura + 22) ?> 14)"><g data-a="falta">
    <rect class="c-branco" width="<?= $largura ?>" height="160" rx="20"/>
    <path class="t-claro" d="M<?= $largura / 2 - 24 ?> 122h48M<?= $largura / 2 - 14 ?> 138h28"/>
    <g transform="translate(<?= $largura / 2 ?> 64)"><g data-a="cruz"><circle class="c-noite" r="34"/><path class="t-branco" d="M-11-11l22 22m0-22l-22 22"/></g></g>
  </g></g>
<?php endfor ?>
  <path class="t-branco cena-argola" data-a="argola" d="M198 260v-26a42 42 0 0 1 84 0v26"/>
  <g data-a="cadeado"><rect class="c-ciano" x="168" y="248" width="144" height="106" rx="24"/><circle class="c-noite" cx="240" cy="292" r="13"/><path class="t-noite" d="M240 296v24"/></g>
<?php elseif ($nome === 'levar'): ?>
  <path class="c-ciano" d="M62 130a22 22 0 0 1 22-22h92l28 30h192a22 22 0 0 1 22 22v160H62z"/>
  <g data-a="coisa"><g transform="rotate(-6 150 160)"><rect class="c-branco" x="88" y="56" width="124" height="220" rx="12"/><path class="t-claro" d="M110 90h78M110 114h78M110 138h50"/></g></g>
  <g data-a="coisa"><g transform="rotate(5 270 130)"><rect class="c-claro" x="190" y="70" width="158" height="190" rx="16"/><circle class="c-azul" cx="228" cy="112" r="18"/><path class="c-azul" d="M200 160a28 28 0 0 1 56 0z"/><path class="t-azul" d="M274 104h50M274 126h36"/></g></g>
  <g data-a="coisa"><g transform="rotate(9 370 140)"><rect class="c-noite" x="320" y="22" width="104" height="220" rx="20"/><rect class="c-branco" x="329" y="33" width="86" height="190" rx="12"/><path class="c-noite" fill-rule="evenodd" d="M340 62h26v26h-26zM347 69v12h12V69zM378 62h26v26h-26zM385 69v12h12V69zM340 100h26v26h-26zM347 107v12h12v-12zM378 100h10v10h-10zM394 100h10v10h-10zM386 110h10v16h-18v-8h8z"/></g></g>
  <path class="c-azul" data-a="pasta" d="M40 206a20 20 0 0 1 20-22h360a20 20 0 0 1 20 22l-14 122a24 24 0 0 1-24 22H78a24 24 0 0 1-24-22z"/>
<?php foreach ([140, 240, 340] as $x): ?>
  <g transform="translate(<?= $x ?> 268)"><g data-a="visto"><circle class="c-branco" r="27"/><path class="t-azul" d="M-10 0l7 8 13-15"/></g></g>
<?php endforeach ?>
<?php elseif ($nome === 'atraso'): ?>
  <circle class="c-branco" cx="240" cy="180" r="170"/>
  <circle class="cena-sector" data-a="sector" stroke-dasharray="<?= $atraso ?> 60" cx="240" cy="180" r="69" pathLength="60" transform="rotate(90 240 180)"/>
  <path class="t-claro" d="M240 26v20M240 314v20M86 180h20M374 180h20M163 47l8 14M317 47l-8 14M163 313l8-14M317 313l-8-14M107 103l14 8M107 257l14-8M373 103l-14 8M373 257l-14-8"/>
  <g transform="translate(240 180)"><path class="t-noite cena-horas" data-a="horas" transform="rotate(<?= 285 + $atraso / 2 ?>)" d="M0 0v-78"/><path class="t-azul cena-minutos" data-a="minutos" transform="rotate(<?= 180 + $atraso * 6 ?>)" d="M0 0v-124"/><circle class="c-noite" r="13"/></g>
<?php elseif ($nome === 'comecar'): ?>
  <path class="t-ciano" data-a="caminho" pathLength="1" d="M70 284C70 190 150 262 178 192S262 226 300 190S330 84 410 76"/>
<?php foreach ([[70, 284, '<circle class="c-azul" cy="-12" r="12"/><path class="c-azul" d="M-24 24a24 24 0 0 1 48 0z"/>'], [178, 192, '<path class="t-azul" d="M-24-17h48v34h-48zM-24-17L0 4l24-21"/>'], [300, 190, '<path class="t-azul" d="M-22-18h44v38h-44zM-22-5h44M-10-26v12M10-26v12"/>']] as [$x, $y, $sinal]): ?>
  <g transform="translate(<?= $x ?> <?= $y ?>)"><g data-a="paragem"><circle class="c-branco" r="50"/><?= $sinal ?></g></g>
<?php endforeach ?>
  <g transform="translate(410 76)"><g data-a="paragem"><circle class="c-ciano" r="62"/><path class="t-noite cena-certo" d="M-24 1l16 18L25-18"/></g></g>
<?php elseif ($nome === 'semana'): ?>
<?php foreach ([54, 216] as $linha => $y): for ($d = 0; $d < 7; $d++): ?>
  <rect class="<?= $d > 4 ? 'c-claro' : 'c-branco' ?>" x="<?= 6 + $d * 68 ?>" y="<?= $y ?>" width="60" height="96" rx="14"/>
<?php endfor; endforeach ?>
  <g transform="translate(104 102)"><g data-a="primeira"><rect class="c-ciano" x="-30" y="-48" width="60" height="96" rx="14"/><path class="t-noite" d="M-13 0l9 11 18-21"/></g></g>
  <path class="t-ciano" data-a="arco" pathLength="1" d="M308 166C340 184 340 190 308 206"/>
  <g transform="translate(308 264)"><g data-a="proxima"><rect class="c-ciano" x="-30" y="-48" width="60" height="96" rx="14"/><path class="t-noite" d="M-13 0l9 11 18-21"/></g></g>
  <g transform="translate(308 102)"><g data-a="nega"><circle class="c-noite" r="36"/><path class="t-branco" d="M-12-12l24 24m0-24l-24 24"/></g></g>
<?php elseif ($nome === 'correio'): ?>
  <path class="c-claro" d="M70 170L240 50l170 120v170H70z"/>
  <g data-a="carta"><rect class="c-branco" x="104" y="26" width="272" height="250" rx="18"/><path class="t-claro" d="M140 72h120M140 102h200M140 132h160"/><circle class="c-ciano" cx="326" cy="70" r="24"/><path class="t-noite" d="M316 70l7 8 13-15"/></g>
  <path class="c-ciano" d="M70 170l170 104L70 340z"/><path class="c-ciano" d="M410 170L240 274l170 66z"/>
  <path class="c-azul" d="M70 340l150-92a38 38 0 0 1 40 0l150 92a14 14 0 0 1-14 14H84a14 14 0 0 1-14-14z"/>
<?php elseif ($nome === 'semrede'): ?>
  <rect class="c-noite" x="146" y="6" width="188" height="348" rx="36"/><rect class="c-branco" x="158" y="19" width="164" height="322" rx="25"/>
  <path class="c-noite" fill-rule="evenodd" d="M182 96h48v48h-48zM194 108v24h24v-24zM250 96h48v48h-48zM262 108v24h24v-24zM182 164h48v48h-48zM194 176v24h24v-24zM250 164h18v18h-18zM280 164h18v18h-18zM264 184h18v28h-32v-14h14zM288 194h10v18h-10z"/>
  <path class="t-claro" d="M196 246h88M212 268h56"/>
  <g transform="translate(406 110)"><g data-a="rede"><path class="t-branco cena-rede" d="M-52-18a74 74 0 0 1 104 0M-32 6a46 46 0 0 1 64 0"/><circle class="c-branco" cy="30" r="9"/></g><path class="t-ciano" data-a="risco" pathLength="1" d="M-48-50L48 46"/></g>
  <g transform="translate(150 292)"><g data-a="guardado"><circle class="c-ciano" r="44"/><path class="t-noite cena-certo" d="M-17 1l11 13 23-27"/></g></g>
<?php elseif ($nome === 'eliminar'): ?>
  <clipPath id="ranhura"><path d="M0-220h480V170H0z"/></clipPath>
  <g clip-path="url(#ranhura)"><g data-a="cartao"><rect class="c-branco" x="104" y="60" width="272" height="170" rx="20"/><circle class="c-azul" cx="160" cy="116" r="22"/><path class="c-azul" d="M126 172a34 34 0 0 1 68 0z"/><path class="t-claro" d="M222 106h116M222 134h84"/></g></g>
  <rect class="c-noite" x="66" y="160" width="348" height="36" rx="18"/>
<?php for ($i = 0; $i < 8; $i++): ?>
  <rect class="<?= $i % 3 === 1 ? 'c-ciano' : 'c-branco' ?>" data-a="tira" x="<?= 108 + $i * 34 ?>" y="204" width="24" height="<?= [120, 146, 108, 138, 126, 150, 112, 134][$i] ?>" rx="5"/>
<?php endfor ?>
<?php endif ?>
</svg>
