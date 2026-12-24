// Mostra os valores de um gráfico ao passar o rato ou tocar. Os mesmos valores estão na tabela por baixo.
const dica = document.createElement('div');
dica.className = 'dica';
dica.setAttribute('aria-hidden', 'true');
dica.hidden = true;
document.body.append(dica);

function mostrar(evento) {
  const zona = evento.target.closest?.('[data-dica]');
  dica.hidden = !zona;
  if (!zona) return;
  dica.textContent = zona.dataset.dica;
  const { width, height } = dica.getBoundingClientRect();
  const x = evento.clientX + 14 + width > innerWidth ? evento.clientX - width - 14 : evento.clientX + 14;
  const y = Math.min(evento.clientY + 14, innerHeight - height - 8);
  dica.style.transform = `translate(${Math.max(8, x)}px, ${Math.max(8, y)}px)`;
}

document.addEventListener('pointermove', mostrar);
document.addEventListener('pointerdown', mostrar);
document.addEventListener('scroll', () => { dica.hidden = true; }, { capture: true, passive: true });
