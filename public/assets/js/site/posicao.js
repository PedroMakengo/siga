/** Posições guardadas: medir a página a meio de um fotograma, depois de lhe mexer, obriga o navegador a recalcular tudo. */
export const pagina = { y: scrollY, curso: 1 };
const medicoes = [() => { pagina.y = scrollY; pagina.curso = Math.max(1, document.documentElement.scrollHeight - innerHeight); }];

addEventListener('scroll', () => { pagina.y = scrollY; }, { passive: true, capture: true });
const medirTudo = () => medicoes.forEach((m) => m());
new ResizeObserver(medirTudo).observe(document.body);
addEventListener('resize', medirTudo);
medirTudo();

/** Topo e altura de um elemento na página, sempre actuais. */
export function vigiar(el) {
  const onde = { topo: 0, alto: 0 };
  const medir = () => {
    onde.topo = scrollY + el.getBoundingClientRect().top;
    onde.alto = el.offsetHeight;
  };
  medicoes.push(medir);
  medir();
  return onde;
}
