// O que surge ao descer a página e os fundos que andam mais devagar. Sem este ficheiro, tudo aparece parado e completo.
import { calmo } from './calmo.js';
import { pagina, vigiar } from './posicao.js';

if (!calmo.matches) {
  document.documentElement.classList.add('com-movimento');
  const vigia = new IntersectionObserver((entradas) => {
    for (const { isIntersecting, target } of entradas) {
      if (isIntersecting) {
        target.dataset.surge = 'visto';
        vigia.unobserve(target);
      }
    }
  }, { rootMargin: '0px 0px -12% 0px' });
  document.querySelectorAll('[data-surge]').forEach((el) => vigia.observe(el));

  const fundos = [...document.querySelectorAll('[data-paralaxe]')].map((fundo) => ({ fundo, caixa: vigiar(fundo.parentElement) }));
  let pedido = 0;
  const mover = () => {
    pedido = 0;
    for (const { fundo, caixa } of fundos) {
      const topo = caixa.topo - pagina.y;
      if (topo + caixa.alto > 0 && topo < innerHeight) {
        fundo.style.transform = `translate3d(0, ${(-topo * Number(fundo.dataset.paralaxe)).toFixed(1)}px, 0)`;
      }
    }
  };
  if (fundos.length > 0) {
    addEventListener('scroll', () => { pedido ||= requestAnimationFrame(mover); }, { passive: true });
    mover();
  }
}
