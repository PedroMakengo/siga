import { calmo } from './calmo.js';
import { criarLinha, mola } from './linha.js';
import { pagina, vigiar } from './posicao.js';

// Uma só linha de tempo de 0 a 4 (um passo por unidade), que a posição do scroll faz andar para a frente e para trás.
const PASSOS = 4;
const { animar, ir } = criarLinha(PASSOS);
const ver = (...ts) => ts.map(([t, o]) => [t, { opacity: o }]);
const mov = (x, y, resto = '') => ({ transform: `translate3d(${x}px, ${y}px, 0) ${resto}` });

function encenar(s) {
  const um = (nome) => s.querySelector(`[data-m="${nome}"]`);
  const todos = (nome) => [...s.querySelectorAll(`[data-m="${nome}"]`)];

  animar(s.querySelector('.pista-sona .sona-linha'), [[0, { strokeDashoffset: 1 }, 'linear'], [4, { strokeDashoffset: 0 }]]);
  animar(um('telemovel'), [
    [0, mov(0, 90, 'rotateX(24deg) rotateY(-34deg) rotateZ(8deg) scale(.86)')],
    [0.28, mov(0, 0, 'rotateX(4deg) rotateY(-12deg) rotateZ(1deg) scale(1)')],
    [0.95, mov(0, 0, 'rotateX(2deg) rotateY(-6deg) rotateZ(0deg) scale(1)')],
    [1.3, mov(80, 0, 'rotateX(3deg) rotateY(-16deg) rotateZ(2deg) scale(1)')],
    [1.95, mov(80, -8, 'rotateX(2deg) rotateY(-11deg) rotateZ(1deg) scale(1)')],
    [2.32, mov(-128, 34, 'rotateX(12deg) rotateY(26deg) rotateZ(-7deg) scale(.88)')],
    [2.68, mov(-112, 30, 'rotateX(10deg) rotateY(22deg) rotateZ(-6deg) scale(.88)')],
    [2.98, mov(-128, 34, 'rotateX(8deg) rotateY(16deg) rotateZ(-4deg) scale(.88)')],
    [3.32, mov(186, 104, 'rotateX(4deg) rotateY(-14deg) rotateZ(3deg) scale(.74)')],
    [4, mov(186, 96, 'rotateX(2deg) rotateY(-10deg) rotateZ(2deg) scale(.74)')],
  ]);

  // 1. Dia, hora e confirmar
  animar(um('ec1'), ver([0.97, 1], [1.07, 0]));
  animar(um('dedo'), [
    [0.22, { ...mov(210, 470, 'scale(1)'), opacity: 0 }],
    [0.3, { ...mov(200, 430, 'scale(1)'), opacity: 1 }],
    [0.42, { ...mov(134, 274, 'scale(1)'), opacity: 1 }],
    [0.45, { ...mov(134, 274, 'scale(.7)'), opacity: 1 }],
    [0.48, { ...mov(134, 274, 'scale(1)'), opacity: 1 }],
    [0.62, { ...mov(162, 412, 'scale(1)'), opacity: 1 }],
    [0.65, { ...mov(162, 412, 'scale(.7)'), opacity: 1 }],
    [0.68, { ...mov(162, 412, 'scale(1)'), opacity: 1 }],
    [0.82, { ...mov(130, 474, 'scale(1)'), opacity: 1 }],
    [0.86, { ...mov(130, 474, 'scale(.7)'), opacity: 1 }],
    [0.9, { ...mov(130, 474, 'scale(1)'), opacity: 1 }],
    [0.98, { ...mov(130, 500, 'scale(1)'), opacity: 0 }],
  ]);
  animar(um('dia'), [[0.44, { transform: 'scale(0)' }, mola], [0.52, { transform: 'scale(1)' }]]);
  animar(um('horas'), [[0.46, { ...mov(0, 26), opacity: 0 }], [0.57, { ...mov(0, 0), opacity: 1 }]]);
  animar(um('hora'), [[0.64, { transform: 'scale(0)' }, mola], [0.72, { transform: 'scale(1)' }]]);
  animar(um('botao'), [[0.7, { opacity: 0.35, transform: 'scale(1)' }], [0.76, { opacity: 1, transform: 'scale(1)' }], [0.84, { opacity: 1, transform: 'scale(1)' }], [0.87, { opacity: 1, transform: 'scale(.93)' }], [0.91, { opacity: 1, transform: 'scale(1)' }]]);

  // 2. O código junta-se a partir de fora do telemóvel, e aparece o que levar
  animar(um('ec2'), ver([0.99, 0], [1.1, 1], [3.02, 1], [3.12, 0]));
  animar(um('certo'), [[1.08, { transform: 'scale(0) rotate(-40deg)' }, mola], [1.24, { transform: 'scale(1) rotate(0deg)' }]]);
  s.querySelectorAll('.qr-exemplo path').forEach((bloco, i) => {
    const volta = i * 2.4;
    const longe = 26 + (i % 5) * 5;
    const atraso = ((i * 7) % 25) / 25 * 0.2;
    animar(bloco, [
      [1.08 + atraso, { transform: `translate(${(Math.cos(volta) * longe).toFixed(1)}px, ${(Math.sin(volta) * longe).toFixed(1)}px) rotate(${(i % 2 ? 1 : -1) * 120}deg) scale(.3)`, opacity: 0 }, 'cubic-bezier(.2,.8,.2,1)'],
      [1.42 + atraso, { transform: 'translate(0px, 0px) rotate(0deg) scale(1)', opacity: 1 }],
    ]);
  });
  animar(um('qr'), ver([1.04, 0], [1.08, 1], [3.02, 1], [3.1, 0]));
  ['levar1', 'levar2'].forEach((nome, i) => animar(um(nome), [
    [1.55 + i * 0.1, { ...mov(-90, 40, 'rotate(-8deg)'), opacity: 0 }, mola],
    [1.74 + i * 0.1, { ...mov(0, 0, 'rotate(0deg)'), opacity: 1 }],
    [2, { ...mov(0, 0, 'rotate(0deg)'), opacity: 1 }],
    [2.14, { ...mov(-120, 0, 'rotate(0deg)'), opacity: 0 }],
  ]));
  todos('visto').forEach((v, i) => animar(v, [[1.7 + i * 0.1, { transform: 'scale(0)' }, mola], [1.84 + i * 0.1, { transform: 'scale(1)' }]]));

  // 3. O leitor lê o código e sai a senha
  animar(um('leitor'), [
    [2.02, { ...mov(260, -30, 'rotateY(-50deg)'), opacity: 0 }], [2.3, { ...mov(0, 0, 'rotateY(-14deg)'), opacity: 1 }],
    [3, { ...mov(0, 0, 'rotateY(-10deg)'), opacity: 1 }], [3.2, { ...mov(240, -40, 'rotateY(-40deg)'), opacity: 0 }],
  ]);
  animar(um('feixe'), [
    [2.3, { ...mov(0, 0), opacity: 0 }], [2.34, { ...mov(0, 0), opacity: 1 }], [2.44, { ...mov(0, 116), opacity: 1 }],
    [2.54, { ...mov(0, 0), opacity: 1 }], [2.62, { ...mov(0, 116), opacity: 1 }], [2.66, { ...mov(0, 116), opacity: 0 }],
  ]);
  animar(um('feixe2'), [
    [2.32, { ...mov(0, -10), opacity: 0 }], [2.36, { ...mov(0, -10), opacity: 1 }], [2.46, { ...mov(0, 184), opacity: 1 }],
    [2.56, { ...mov(0, -10), opacity: 1 }], [2.63, { ...mov(0, 184), opacity: 1 }], [2.67, { ...mov(0, 184), opacity: 0 }],
  ]);
  animar(um('luz'), [[2.62, { transform: 'scale(0)' }, mola], [2.7, { transform: 'scale(1)' }]]);
  animar(um('talao'), [
    [2.68, { ...mov(0, -190, 'rotate(0deg) scale(1)'), clipPath: 'inset(190px 0 0 0)' }, 'steps(9)'],
    [2.92, { ...mov(0, 0, 'rotate(0deg) scale(1)'), clipPath: 'inset(0px 0 0 0)' }],
    [3.02, { ...mov(0, 14, 'rotate(2deg) scale(1)'), clipPath: 'inset(0px 0 0 0)' }],
    [3.34, { ...mov(-330, 62, 'rotate(-9deg) scale(1)'), clipPath: 'inset(0px 0 0 0)' }],
  ]);

  // 4. O painel chama; o telemóvel avisa ao mesmo tempo
  animar(um('tv'), [[3.04, { ...mov(0, -90, 'rotateX(-24deg) scale(.7)'), opacity: 0 }], [3.34, { ...mov(0, 0, 'rotateX(0deg) scale(1)'), opacity: 1 }]]);
  animar(um('rolo'), [[3.4, { transform: 'translateY(0%)' }], [3.48, { transform: 'translateY(-33.333%)' }], [3.58, { transform: 'translateY(-33.333%)' }], [3.68, { transform: 'translateY(-66.667%)' }]]);
  animar(um('tv-clarao'), ver([3.66, 0], [3.71, 1], [3.76, 0.25], [3.81, 1], [3.86, 0.25], [3.91, 1]));
  todos('onda').forEach((o, i) => animar(o, [[3.68 + i * 0.05, { transform: 'scale(.55)', opacity: 0 }], [3.74 + i * 0.05, { transform: 'scale(.8)', opacity: 0.7 }], [3.92 + i * 0.03, { transform: 'scale(1.35)', opacity: 0 }]]));
  animar(um('ec4'), ver([3.04, 0], [3.14, 1]));
  animar(um('falta'), ver([3.42, 1], [3.46, 0]));
  animar(um('falta1'), ver([3.44, 0], [3.48, 1], [3.63, 1], [3.67, 0]));
  animar(um('coral'), [[3.66, { transform: 'scale(0)' }], [3.8, { transform: 'scale(1)' }]]);
  animar(um('vez'), [[3.68, { ...mov(0, 16), opacity: 0 }, mola], [3.8, { ...mov(0, 0), opacity: 1 }]]);
  animar(um('treme'), [...Array(9).keys()].map((i) => [3.68 + i * 0.025, { transform: `rotate(${i === 0 || i === 8 ? 0 : i % 2 ? 2.5 : -2.5}deg)` }]));
}

const seccao = document.querySelector('[data-passos]');
if (seccao?.animate) {
  encenar(seccao);
  seccao.classList.add('viva');
  const caixa = seccao.querySelector('.palco-caixa');
  const palco = seccao.querySelector('.palco');
  new ResizeObserver(() => {
    palco.style.transform = `translate(-50%, -50%) scale(${Math.min(caixa.clientWidth / 570, caixa.clientHeight / 640, 1.15)})`;
  }).observe(caixa);

  const itens = [...seccao.querySelectorAll('.pista-lista > li')];
  const botoes = [...seccao.querySelectorAll('[data-ir]')];
  let agora = -1;
  let passo = -1;
  let pedido = 0;

  const ecra = seccao.querySelector('.pista-ecra');
  const [naPagina, preso] = [vigiar(seccao), vigiar(ecra)];
  const curso = () => naPagina.alto - preso.alto;
  const alvo = () => Math.min(1, Math.max(0, (pagina.y - naPagina.topo) / curso())) * PASSOS;
  const quadro = () => {
    pedido = 0;
    const destino = alvo();
    if (destino === agora && !calmo.matches) return;
    const actual = Math.min(PASSOS - 1, Math.floor(destino));
    // Com menos movimento, cada passo aparece já terminado, sem percurso.
    const novo = calmo.matches ? actual + 0.95 : agora < 0 ? destino : agora + (destino - agora) * 0.14;
    agora = Math.abs(destino - novo) < 0.0008 ? destino : novo;
    if (calmo.matches) agora = novo;
    ir(agora);
    botoes.forEach((b, i) => { b.firstElementChild.style.transform = `scaleX(${Math.min(1, Math.max(0, agora - i))})`; });
    if (actual !== passo) {
      passo = actual;
      itens.forEach((li, i) => { li.toggleAttribute('data-activo', i === passo); li.toggleAttribute('data-passado', i < passo); });
      botoes.forEach((b, i) => (i === passo ? b.setAttribute('aria-current', 'step') : b.removeAttribute('aria-current')));
    }
    if (!calmo.matches && agora !== destino) pedir();
  };
  const pedir = () => { pedido ||= requestAnimationFrame(quadro); };
  addEventListener('scroll', pedir, { passive: true });
  addEventListener('resize', pedir);
  botoes.forEach((b, i) => b.addEventListener('click', () => {
    scrollTo({ top: naPagina.topo + curso() * (i + 0.97) / PASSOS, behavior: calmo.matches ? 'auto' : 'smooth' });
  }));
  quadro();
}
