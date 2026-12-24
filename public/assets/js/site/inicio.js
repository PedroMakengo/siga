import { calmo } from './calmo.js';
import './passos.js';
import './demonstracao.js';
import './mapa.js';
import './historia.js';

// Bilhete da entrada: a fila avança até ser a vez, e o bilhete inclina-se com o rato.
const bilhete = document.querySelector('[data-bilhete]');
if (bilhete) {
  const fases = [...bilhete.querySelectorAll('[data-fase]')];
  const fase = (n) => fases.forEach((f, i) => { f.dataset.fase = i < n ? 'passou' : i === n ? 'agora' : ''; });
  if (calmo.matches) {
    fase(2);
  } else {
    fase(0);
    [2600, 4600].forEach((ms, i) => setTimeout(() => fase(i + 1), ms));
    if (matchMedia('(hover: hover)').matches) {
      document.querySelector('[data-capa]').addEventListener('pointermove', (e) => {
        bilhete.style.setProperty('--ry', `${((e.clientX / innerWidth - 0.5) * 14).toFixed(2)}deg`);
        bilhete.style.setProperty('--rx', `${((0.5 - e.clientY / innerHeight) * 10).toFixed(2)}deg`);
      });
    }
  }
}

// O texto acende palavra a palavra com o scroll.
const texto = document.querySelector('[data-acende]');
if (texto && !calmo.matches) {
  const palavras = [...texto.children];
  texto.classList.add('acende');
  const acender = () => {
    const r = texto.getBoundingClientRect();
    const feito = (innerHeight * 0.85 - r.top) / (r.height + innerHeight * 0.3);
    palavras.forEach((p, i) => p.toggleAttribute('data-aceso', i / palavras.length < feito));
  };
  addEventListener('scroll', acender, { passive: true });
  acender();
}

// Serviços: passar por um mostra logo o que é preciso levar.
const explora = document.querySelector('[data-explora]');
if (explora) {
  const ligacoes = [...explora.querySelectorAll('[data-servico]')];
  const escolher = (e) => {
    const a = e.target.closest('[data-servico]');
    if (!a || a.hasAttribute('data-escolhido')) return;
    ligacoes.forEach((l) => l.toggleAttribute('data-escolhido', l === a));
    explora.querySelectorAll('[data-ficha]').forEach((f) => { f.hidden = f.dataset.ficha !== a.dataset.servico; });
  };
  explora.addEventListener('pointerover', escolher);
  explora.addEventListener('focusin', escolher);
}
