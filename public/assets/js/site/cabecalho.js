import { calmo } from './calmo.js';
import { pagina } from './posicao.js';

const topo = document.querySelector('[data-topo]');
const progresso = topo.querySelector('.topo-progresso');
let pedido = 0;
const medir = () => {
  pedido = 0;
  topo.toggleAttribute('data-rolou', pagina.y > 24);
  progresso.style.transform = `scaleX(${Math.min(1, pagina.y / pagina.curso).toFixed(4)})`;
};
const pedir = () => { pedido ||= requestAnimationFrame(medir); };
addEventListener('scroll', pedir, { passive: true });
addEventListener('resize', pedir);
medir();

// Uma só marca desliza entre as ligações, em vez de cada uma ter a sua.
const nav = topo.querySelector('[data-deslize]');
const marca = nav.querySelector('.topo-deslize');
const ir = (a) => {
  marca.toggleAttribute('data-ver', Boolean(a));
  if (a) {
    marca.style.width = `${a.offsetWidth}px`;
    marca.style.transform = `translateX(${a.offsetLeft}px)`;
  }
};
const repor = () => ir(nav.querySelector('[aria-current]'));
nav.addEventListener('pointerover', (e) => { if (e.target.closest('a')) ir(e.target.closest('a')); });
nav.addEventListener('focusin', (e) => ir(e.target));
nav.addEventListener('pointerleave', repor);
nav.addEventListener('focusout', repor);
document.fonts.ready.then(repor);

document.querySelector('[data-cimo]').addEventListener('click', () => {
  scrollTo({ top: 0, behavior: calmo.matches ? 'auto' : 'smooth' });
  topo.querySelector('.marca').focus({ preventScroll: true });
});
