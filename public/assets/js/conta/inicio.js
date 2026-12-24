// Painel do utente: o candongueiro anda até onde o tempo já o levou, o relógio do próprio dia e a lista do que levar.
import { calmo } from '../site/calmo.js';
import { preencher } from '../core/sondagem.js';

const viagem = document.querySelector('.viagem');
const [carro, posto, feita, longe] = ['.viagem-carro', '.viagem-posto', '.viagem-feita', '.historia-longe'].map((s) => viagem.querySelector(s));
const rodas = [...viagem.querySelectorAll('[data-h="roda"]')];
const curva = 'cubic-bezier(.3,0,.15,1)';
let animacoes = [];

function colocar(comViagem) {
  const inicio = carro.offsetLeft;
  const curso = Math.max(0, (posto ? posto.offsetLeft : viagem.clientWidth) - inicio - carro.offsetWidth - 12);
  const x = curso * Number(viagem.dataset.percurso);
  animacoes.forEach((a) => a.cancel());
  animacoes = [];
  carro.style.transform = `translateX(${x}px)`;
  feita.style.transform = `scaleX(${(x + inicio + carro.offsetWidth / 2) / viagem.clientWidth})`;
  longe.style.transform = `translateX(${-x * 0.25}px)`;
  if (!comViagem) return;
  const de = -inicio - carro.offsetWidth - 40;
  const tempo = { duration: 1500 + 900 * Number(viagem.dataset.percurso), easing: curva };
  animacoes = [
    carro.animate([{ transform: `translateX(${de}px)` }, { transform: `translateX(${x}px)` }], tempo),
    feita.animate([{ transform: 'scaleX(0)' }, {}], tempo),
    longe.animate([{ transform: 'none' }, {}], tempo),
    ...rodas.map((r) => r.animate([{ transform: `rotate(${(de - x) / 11}rad)` }, { transform: 'none' }], tempo)),
  ];
}
colocar(!calmo.matches);
let largura = viagem.clientWidth;
new ResizeObserver(() => {
  if (viagem.clientWidth === largura) return;
  largura = viagem.clientWidth;
  colocar(false);
}).observe(viagem);

const relogio = viagem.querySelector('[data-relogio]');
if (relogio) {
  const quando = Date.parse(relogio.dataset.relogio);
  const acertar = () => {
    const minutos = Math.ceil((quando - Date.now()) / 60000);
    relogio.hidden = minutos <= 0;
    relogio.textContent = preencher(relogio.dataset[minutos >= 60 ? 'horas' : 'minutos'], { h: Math.floor(minutos / 60), m: minutos % 60 });
  };
  acertar();
  setInterval(acertar, 10000);
}

// O que já está na pasta fica guardado só neste aparelho.
const levar = document.querySelector('[data-levar]');
if (levar) {
  const chave = `siga-levar-${levar.dataset.levar}`;
  const caixas = [...levar.querySelectorAll('input')];
  const conta = levar.querySelector('[data-conta-levar]');
  let guardadas = [];
  try { guardadas = JSON.parse(localStorage.getItem(chave) ?? '[]'); } catch { /* armazenamento bloqueado */ }
  caixas.forEach((c, i) => { c.checked = guardadas.includes(i); });
  const contar = () => {
    const n = caixas.filter((c) => c.checked).length;
    levar.toggleAttribute('data-completo', n === caixas.length);
    levar.querySelector('.levar-barra span').style.transform = `scaleX(${n / caixas.length})`;
    conta.textContent = n === caixas.length ? conta.dataset.pronto : preencher(conta.dataset.texto, { n, total: caixas.length });
  };
  levar.addEventListener('change', () => {
    contar();
    try { localStorage.setItem(chave, JSON.stringify(caixas.flatMap((c, i) => (c.checked ? [i] : [])))); } catch { /* armazenamento bloqueado */ }
  });
  contar();
}
