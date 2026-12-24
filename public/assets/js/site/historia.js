import { calmo } from './calmo.js';
import { animarCena } from './cenas.js';
import { criarLinha } from './linha.js';
import { pagina, vigiar } from './posicao.js';

const limite = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
const mov = (x, y) => ({ transform: `translate(${x}px, ${y}px)` });

const seccao = document.querySelector('[data-historia]');
if (seccao?.animate && !calmo.matches && matchMedia('(min-height: 34rem)').matches) viajar();

function viajar() {
  seccao.classList.add('viva');
  const um = (nome) => seccao.querySelector(`[data-h="${nome}"]`);
  const ecra = seccao.querySelector('.historia-ecra');
  const faixa = um('faixa');
  const longe = um('longe');
  const estrada = um('estrada');
  const feita = um('feita').firstElementChild;
  const carro = um('carro');
  const rodas = [...seccao.querySelectorAll('[data-h="roda"]')];
  const cenas = [...seccao.querySelectorAll('.cena')].map((el) => ({ el, linha: animarCena(el.querySelector('.cena-arte')), x: 0 }));

  // O dia passa ao longo da viagem: manhã, tarde, noite da véspera e a manhã do atendimento.
  const ceu = criarLinha(cenas.length);
  ceu.animar(um('noite'), [[2.2, { opacity: 0 }], [3.6, { opacity: 1 }], [4.15, { opacity: 1 }], [4.8, { opacity: 0 }]]);
  ceu.animar(um('astro'), [
    [0, mov(0, 0), 'linear'], [1.5, { transform: 'translate(-26vw, -14svh)' }, 'linear'], [3.1, { transform: 'translate(-62vw, 70svh)' }],
    [3.11, { transform: 'translate(12vw, 70svh)' }], [3.7, { transform: 'translate(-8vw, -8svh)' }], [4.2, { transform: 'translate(-22vw, -8svh)' }],
    [4.55, { transform: 'translate(-50vw, 70svh)' }], [4.56, { transform: 'translate(6vw, 70svh)' }], [5, { transform: 'translate(0px, 0px)' }],
  ]);
  ceu.animar(um('luz'), [[2.9, { opacity: 0 }], [3.3, { opacity: 0.8 }], [4.3, { opacity: 0.8 }], [4.6, { opacity: 0 }]]);

  const [naPagina, preso] = [vigiar(seccao), vigiar(ecra)];
  let largura = 0;
  let fim = 0;
  let margem = 0;
  let chao = 0;
  let onda = 0;
  let carroLargo = 0;
  let recuo = 0;
  const alturaEm = (x) => chao + Math.sin(x / 190) * onda + Math.sin(x / 83) * onda * 0.35;

  const medir = () => {
    largura = ecra.clientWidth;
    const alto = ecra.clientHeight;
    faixa.style.setProperty('--ecra', `${largura}px`);
    const comprida = faixa.scrollWidth;
    cenas.forEach((c) => { c.x = c.el.offsetLeft; });
    margem = faixa.querySelector('.historia-abre').offsetLeft;
    fim = cenas.at(-1).x - margem;
    chao = alto * 0.86;
    onda = alto * 0.011;
    carroLargo = carro.clientWidth;
    recuo = Math.min(0.3, (um('longe').getBoundingClientRect().width - largura) / fim);
    seccao.style.height = `${alto + cenas.length * Math.max(620, Math.min(largura * 0.62, 900))}px`;
    [estrada, feita].forEach((s) => { s.setAttribute('viewBox', `0 0 ${comprida} ${alto}`); s.style.width = `${comprida}px`; });
    let d = `M0 ${alturaEm(0).toFixed(1)}`;
    for (let x = 24; x <= comprida + 24; x += 24) d += `L${x} ${alturaEm(x).toFixed(1)}`;
    const [terra, linha] = estrada.children;
    linha.setAttribute('d', d);
    feita.firstElementChild.setAttribute('d', d);
    terra.setAttribute('d', `${d}V${alto}H0Z`);
    const posto = um('posto');
    const px = fim + largura - margem - posto.offsetWidth;
    posto.style.left = `${px}px`;
    posto.style.top = `${alturaEm(px + posto.offsetWidth / 2) - posto.offsetHeight + 6}px`;
    cenas.forEach((c) => { c.el.querySelector('.cena-marco').style.bottom = `${c.el.offsetHeight + c.el.offsetTop - alturaEm(c.x + 30)}px`; });
  };

  /** O candongueiro abranda em cada paragem, para dar tempo de ler. */
  const paragens = (t) => { const i = Math.floor(t); const u = t - i; return i + u * 0.18 + 0.82 * u * u * u * (u * (6 * u - 15) + 10); };
  const alvo = () => limite((pagina.y - naPagina.topo) / Math.max(1, naPagina.alto - preso.alto)) * cenas.length;
  let agora = -1;
  let pedido = 0;
  const pedir = () => { pedido ||= requestAnimationFrame(quadro); };
  function quadro() {
    pedido = 0;
    const destino = alvo();
    if (destino === agora) return;
    const novo = agora < 0 ? destino : agora + (destino - agora) * 0.13;
    agora = Math.abs(destino - novo) < 0.0006 ? destino : novo;
    const t = paragens(agora);
    const i = Math.min(cenas.length - 1, Math.floor(t));
    const de = i === 0 ? 0 : cenas[i - 1].x - margem;
    const x = de + (cenas[i].x - margem - de) * (t - i);
    faixa.style.transform = `translate3d(${-x}px, 0, 0)`;
    longe.style.transform = `translate3d(${-x * recuo}px, 0, 0)`;
    cenas.forEach((c) => c.linha.ir(limite((largura - (c.x - x)) / (largura - margem))));
    ceu.ir(t);

    // De um lado ao outro do ecrã, inclinado com a estrada.
    const noEcra = margem + (largura * (largura < 1024 ? 0.26 : 0.56) - margem) * (t / cenas.length);
    const meio = x + noEcra + carroLargo / 2;
    const inclina = Math.atan2(alturaEm(meio + carroLargo * 0.3) - alturaEm(meio - carroLargo * 0.3), carroLargo * 0.6);
    carro.style.transform = `translate3d(${noEcra}px, ${alturaEm(meio) + 3}px, 0) translateY(-100%) rotate(${inclina}rad)`;
    rodas.forEach((r) => { r.style.transform = `rotate(${(meio / (carroLargo * 0.082)).toFixed(3)}rad)`; });
    // A janela desliza com o carro e a linha lá dentro desliza ao contrário: nada se volta a pintar.
    const janela = noEcra + carroLargo / 2 - largura;
    feita.parentElement.style.transform = `translate3d(${janela}px, 0, 0)`;
    feita.style.transform = `translate3d(${-x - janela}px, 0, 0)`;
    if (agora !== destino) pedir();
  }
  addEventListener('scroll', pedir, { passive: true });
  new ResizeObserver(() => { medir(); agora = -1; pedir(); }).observe(ecra);
  document.fonts.ready.then(() => { medir(); pedir(); });
  medir();
  quadro();
}
