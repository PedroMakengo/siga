// Cada pergunta aberta toca a sua cena; a primeira de cada capítulo espera por aparecer no ecrã.
import { calmo } from './calmo.js';
import { animarCena } from './cenas.js';

if (!calmo.matches) {
  const DURACAO = 2100;
  const tocar = (cena) => {
    cancelAnimationFrame(cena.pedido);
    const inicio = performance.now();
    const quadro = (agora) => {
      const k = Math.min(1, Math.max(0, (agora - inicio) / DURACAO));
      cena.linha.ir(0.36 + k * 0.64);
      if (k < 1) cena.pedido = requestAnimationFrame(quadro);
    };
    cena.linha.ir(0.36);
    cena.pedido = requestAnimationFrame(quadro);
  };

  document.querySelectorAll('[data-conversa]').forEach((capitulo) => {
    let visto = false;
    const cenas = [...capitulo.querySelectorAll('details')].map((d) => ({ d, linha: animarCena(d.querySelector('.cena-arte')), pedido: 0 }));
    cenas.forEach((c) => {
      c.linha.ir(0.36);
      c.d.addEventListener('toggle', () => { if (c.d.open && visto) tocar(c); });
    });
    const vigia = new IntersectionObserver(([e]) => {
      if (!e.isIntersecting) return;
      visto = true;
      vigia.disconnect();
      cenas.filter((c) => c.d.open).forEach(tocar);
    }, { rootMargin: '0px 0px -35% 0px' });
    vigia.observe(capitulo.querySelector('.conversa-perguntas'));
  });
}
