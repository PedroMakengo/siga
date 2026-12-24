import { calmo } from './calmo.js';

// Uma fila de brincar: nada disto fala com o servidor.
const demo = document.querySelector('[data-demo]');
if (demo) {
  const t = JSON.parse(demo.dataset.textos);
  const q = (s) => demo.querySelector(s);
  const [botao, rolo, estado, movel, aviso] = ['[data-chamar]', '[data-rolo]', '[data-estado]', '[data-movel]', '[data-aviso]'].map(q);
  let n = 1;

  const mostrar = (chamou) => {
    const senha = `F00${n}`;
    const minha = n === 3;
    q('[data-atender]').textContent = senha;
    botao.lastElementChild.textContent = minha ? t.repetir : t.chamar;
    demo.dataset.n = n;
    const depois = () => {
      rolo.style.transform = `translateY(${-100 * (n - 1) / 3}%)`;
      estado.textContent = minha ? `${t.vez}. ${t.balcao}` : n === 2 ? t.falta_uma : t.faltam.replace('{n}', 3 - n);
      movel.toggleAttribute('data-vez', minha);
      if (chamou) aviso.textContent = `${t.aviso.replace('{senha}', senha)} ${estado.textContent}`;
    };
    if (!chamou || calmo.matches) return depois();
    demo.querySelectorAll('.pulso').forEach((p) => p.animate([{ strokeDashoffset: 0.25 }, { strokeDashoffset: -1 }], { duration: 700, easing: 'ease-in-out' }));
    setTimeout(() => {
      depois();
      q('.demo-tv').animate([{ transform: 'scale(1)' }, { transform: 'scale(1.025)' }, { transform: 'scale(1)' }], { duration: 420, easing: 'ease-out' });
      if (minha) movel.animate([0, 2, -2, 2, -2, 0].map((g) => ({ transform: `rotate(${g}deg)` })), { duration: 420 });
    }, 480);
  };
  botao.addEventListener('click', () => {
    n = (n % 3) + 1;
    mostrar(true);
  });
  mostrar(false);
}
