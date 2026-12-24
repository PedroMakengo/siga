// Métricas: filtros, valores dos gráficos, ordenação das tabelas e uma tabela de cada vez.
import '../core/filtros.js';
import '../core/graficos.js';
import '../core/ordenar.js';

const provincia = document.querySelector('[data-filtros] [name="provincia"]');
// Um posto de outra província não daria resultados. Corre antes do envio, que está no formulário.
provincia?.addEventListener('change', () => { provincia.form.elements.posto_id.value = ''; });

for (const quadro of document.querySelectorAll('[data-partes]')) {
  const separadores = quadro.querySelector('.tabs');
  if (!separadores) continue;
  const mostrar = (botao) => {
    for (const b of separadores.children) {
      b.setAttribute('aria-pressed', String(b === botao));
      document.getElementById(b.getAttribute('aria-controls')).hidden = b !== botao;
    }
  };
  separadores.hidden = false;
  quadro.dataset.partes = 'sim';
  mostrar(separadores.children[0]);
  separadores.addEventListener('click', (evento) => {
    const botao = evento.target.closest('button');
    if (botao) mostrar(botao);
  });
}
