<?php /** O candongueiro azul e branco que percorre o site. */ ?>
<svg class="candongueiro" data-h="carro" viewBox="0 0 220 104" aria-hidden="true">
  <linearGradient id="farol"><stop stop-color="#02cdff"/><stop offset="1" stop-color="#02cdff" stop-opacity="0"/></linearGradient>
  <path class="carro-luz" data-h="luz" d="M202 66l150-26v64l-150-24z"/>
  <path class="c-branco" d="M10 82V26C10 14 16 8 28 8h114c12 0 18 4 25 14l19 28c12 3 18 9 18 20v12z"/>
  <path class="carro-azul" d="M10 54h180c9 3 14 8 14 16v12H10z"/>
  <path class="c-noite" d="M22 20h32v26H22zM60 20h32v26H60zM98 20h32v26H98zM136 20h8c8 0 11 3 15 9l12 17h-35z"/>
  <circle class="c-branco" cx="197" cy="66" r="5"/>
<?php foreach ([52, 162] as $x): ?>
  <g transform="translate(<?= $x ?> 84)"><g data-h="roda"><circle class="c-noite" r="18"/><circle class="c-claro" r="9"/><path class="t-noite" d="M-7 0H7M0-7V7"/></g></g>
<?php endforeach ?>
</svg>
