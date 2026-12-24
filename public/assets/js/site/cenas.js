import { criarLinha, mola } from './linha.js';

const mov = (x, y, resto = '') => ({ transform: `translate(${x}px, ${y}px) ${resto}` });
const surgir = (de, ate) => [[de, { transform: 'scale(0)' }, mola], [ate, { transform: 'scale(1)' }]];

/** O que acontece em cada cena, de 0 (entra pela direita) a 1 (parada diante de quem lê). */
const CENAS = {
  marcar(l, todos) {
    const dias = todos('dia');
    dias.forEach((d, i) => { const t = 0.4 + (i / dias.length) * 0.36; l.animar(d, surgir(t, t + 0.1)); });
    l.animar(todos('escolhido')[0], surgir(0.84, 0.97));
  },
  mudar(l, todos) {
    l.animar(todos('arco')[0], [[0.52, { strokeDashoffset: 1 }], [0.84, { strokeDashoffset: 0 }]]);
    l.animar(todos('talao')[0], [
      [0.5, mov(-252, 0, 'rotate(-5deg)')], [0.6, mov(-210, -150, 'rotate(-14deg)')], [0.74, mov(-60, -170, 'rotate(12deg)')], [0.9, mov(0, 0, 'rotate(0deg)')],
    ]);
    l.animar(todos('antes')[0], [[0.52, { opacity: 1, transform: 'scale(1)' }], [0.7, { opacity: 0.45, transform: 'scale(.92)' }]]);
    l.animar(todos('depois')[0], [[0.52, { opacity: 0.45, transform: 'scale(.92)' }], [0.86, { opacity: 0.6, transform: 'scale(.92)' }, mola], [0.97, { opacity: 1, transform: 'scale(1)' }]]);
  },
  faltar(l, todos) {
    const n = todos('falta').length;
    const passo = 0.32 / n;
    todos('cruz').forEach((c, i) => l.animar(c, surgir(0.44 + i * passo, 0.44 + (i + 0.8) * passo)));
    todos('falta').forEach((f, i) => l.animar(f, [[0.44 + (i + 0.4) * passo, { ...mov(0, 0, 'rotate(0deg)'), opacity: 1 }], [0.44 + (i + 1) * passo, { ...mov(0, 8, `rotate(${i % 2 ? 4 : -4}deg)`), opacity: 0.62 }]]));
    l.animar(todos('cadeado')[0], [[0.7, { ...mov(0, 120), opacity: 0 }, mola], [0.84, { ...mov(0, 0), opacity: 1 }]]);
    l.animar(todos('argola')[0], [[0.7, { ...mov(0, 90), opacity: 0 }, mola], [0.84, { ...mov(0, -26), opacity: 1 }], [0.89, { ...mov(0, -26), opacity: 1 }, 'cubic-bezier(.6,0,1,.6)'], [0.95, { ...mov(0, 0), opacity: 1 }]]);
  },
  levar(l, todos) {
    todos('coisa').forEach((c, i) => {
      const t = 0.42 + i * 0.13;
      l.animar(c, [[t, { ...mov(0, -190, `rotate(${[-24, 18, 30][i]}deg)`), opacity: 0 }, 'cubic-bezier(.4,0,.5,1.3)'], [t + 0.18, { ...mov(0, 0, 'rotate(0deg)'), opacity: 1 }]]);
      l.animar(todos('visto')[i], surgir(t + 0.18, t + 0.28));
    });
    l.animar(todos('pasta')[0], [[0.4, mov(0, 0, 'scaleY(.82)')], [0.88, mov(0, 0, 'scaleY(.82)'), mola], [0.98, mov(0, 0, 'scaleY(1)')]]);
  },
  atraso(l, todos, arte) {
    const m = Number(arte.dataset.minutos);
    l.animar(todos('minutos')[0], [[0.46, { transform: 'rotate(180deg)' }, 'linear'], [0.94, { transform: `rotate(${180 + m * 6}deg)` }]]);
    l.animar(todos('horas')[0], [[0.46, { transform: 'rotate(285deg)' }, 'linear'], [0.94, { transform: `rotate(${285 + m / 2}deg)` }]]);
    l.animar(todos('sector')[0], [[0.46, { strokeDasharray: '0 60' }, 'linear'], [0.94, { strokeDasharray: `${m} 60` }]]);
  },
  comecar(l, todos) {
    l.animar(todos('caminho')[0], [[0.4, { strokeDashoffset: 1 }], [0.88, { strokeDashoffset: 0 }]]);
    todos('paragem').forEach((x, i) => l.animar(x, surgir(0.38 + i * 0.15, 0.52 + i * 0.15)));
  },
  semana(l, todos) {
    l.animar(todos('primeira')[0], surgir(0.4, 0.52));
    l.animar(todos('nega')[0], [[0.54, { transform: 'scale(0) rotate(-90deg)' }, mola], [0.68, { transform: 'scale(1) rotate(0deg)' }]]);
    l.animar(todos('arco')[0], [[0.7, { strokeDashoffset: 1 }], [0.84, { strokeDashoffset: 0 }]]);
    l.animar(todos('proxima')[0], surgir(0.82, 0.97));
  },
  correio(l, todos) {
    l.animar(todos('carta')[0], [[0.42, mov(0, 190)], [0.8, mov(0, -14), mola], [0.95, mov(0, 0)]]);
  },
  semrede(l, todos) {
    l.animar(todos('risco')[0], [[0.5, { strokeDashoffset: 1 }], [0.64, { strokeDashoffset: 0 }]]);
    l.animar(todos('rede')[0], [[0.6, { opacity: 1 }], [0.74, { opacity: 0.45 }]]);
    l.animar(todos('guardado')[0], surgir(0.76, 0.95));
  },
  eliminar(l, todos) {
    l.animar(todos('cartao')[0], [[0.4, mov(0, -90)], [0.88, mov(0, 60)]]);
    todos('tira').forEach((x, i) => l.animar(x, [[0.52 + (i % 3) * 0.03, { transform: 'scaleY(0)' }, 'linear'], [0.9 + (i % 4) * 0.02, { transform: 'scaleY(1)' }]]));
  },
};

/** Prepara um desenho (components/cena.php) e devolve a sua linha de tempo, de 0 a 1. */
export function animarCena(arte) {
  const linha = criarLinha(1);
  CENAS[arte.dataset.cena](linha, (nome) => [...arte.querySelectorAll(`[data-a="${nome}"]`)], arte);
  return linha;
}
