// Cabeça do posto: o menu de acções e, em ecrãs estreitos, o separador aberto à vista.
import '../core/menu.js';

const aberto = document.querySelector('.posto .tabs [aria-current]');
if (aberto) {
  const caixa = aberto.closest('.tabs').parentElement;
  caixa.scrollLeft = aberto.offsetLeft - (caixa.clientWidth - aberto.offsetWidth) / 2;
}
