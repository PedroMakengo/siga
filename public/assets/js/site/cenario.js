// A estrada das páginas do site: o horizonte anda mais devagar e o candongueiro acompanha o scroll.
import { calmo } from './calmo.js';
import { pagina, vigiar } from './posicao.js';

const estradas = calmo.matches ? [] : [...document.querySelectorAll('[data-cenario], [data-segue]')].map((el) => {
  const carro = el.querySelector('[data-carro]');
  return { el, carro, onde: vigiar(el), segue: el.matches('[data-segue]'), longe: el.querySelector('.historia-longe'), rodas: [...el.querySelectorAll('[data-h="roda"]')], x: null };
});

let pedido = 0;
const quadro = () => {
  pedido = 0;
  let falta = false;
  for (const e of estradas) {
    const topo = e.onde.topo - pagina.y;
    if (topo > innerHeight || topo + e.onde.alto < 0) continue;
    // No fim de um capítulo atravessa a página toda; na abertura, avança o que se desce.
    const destino = e.segue
      ? Math.min(1, Math.max(0, 1 - topo / Math.max(1, innerHeight - e.onde.alto * 0.5))) * (e.largura - e.posto)
      : Math.max(0, pagina.y) * 0.75;
    e.x = e.x === null ? destino : e.x + (destino - e.x) * 0.12;
    if (Math.abs(destino - e.x) < 0.3) e.x = destino;
    else falta = true;
    e.carro.style.transform = `translate3d(${e.x.toFixed(1)}px, 0, 0)`;
    if (e.longe) e.longe.style.transform = `translate3d(${(-e.x * 0.35).toFixed(1)}px, 0, 0)`;
    for (const r of e.rodas) r.style.transform = `rotate(${(e.x / 17).toFixed(2)}rad)`;
  }
  if (falta) pedir();
};
const pedir = () => { pedido ||= requestAnimationFrame(quadro); };

if (estradas.length > 0) {
  const medir = () => {
    for (const e of estradas) {
      e.largura = e.el.clientWidth;
      e.posto = e.carro.offsetWidth + (e.el.querySelector('.seguir-posto')?.offsetWidth ?? 0) * 1.4 + e.carro.offsetLeft;
    }
    pedir();
  };
  medir();
  new ResizeObserver(medir).observe(document.body);
  addEventListener('scroll', pedir, { passive: true });
}
