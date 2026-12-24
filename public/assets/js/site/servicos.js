// A pasta enche-se com os documentos do serviço por onde se passa, com o rato, o teclado ou o scroll.
const arquivo = document.querySelector('[data-arquivo]');
if (arquivo) {
  const ligacoes = [...arquivo.querySelectorAll('[data-servico]')];
  const fichas = [...arquivo.querySelectorAll('[data-ficha]')];
  let comRato = false;
  const escolher = (a) => {
    if (!a || a.hasAttribute('data-escolhido')) return;
    ligacoes.forEach((l) => l.toggleAttribute('data-escolhido', l === a));
    fichas.forEach((f) => { f.hidden = f.dataset.ficha !== a.dataset.servico; });
  };
  const lista = arquivo.querySelector('.arquivo-lista');
  lista.addEventListener('pointermove', (e) => {
    if (e.pointerType !== 'mouse') return;
    comRato = true;
    escolher(e.target.closest('[data-servico]'));
  });
  lista.addEventListener('focusin', (e) => escolher(e.target.closest('[data-servico]')));
  addEventListener('wheel', () => { comRato = false; }, { passive: true });
  const vigia = new IntersectionObserver((entradas) => {
    const dentro = entradas.find((e) => e.isIntersecting);
    if (dentro && !comRato) escolher(dentro.target);
  }, { rootMargin: '-42% 0px -52% 0px' });
  ligacoes.forEach((l) => vigia.observe(l));
}
