// <table data-ordenar>: cada título de coluna passa a botão. Os valores vêm de `data-valor`; os vazios ficam sempre no fim.
const lingua = document.documentElement.lang;
for (const tabela of document.querySelectorAll('table[data-ordenar]')) {
  const corpo = tabela.tBodies[0];
  if (corpo.rows.length < 2) continue;
  const titulos = [...tabela.tHead.rows[0].cells];
  titulos.forEach((titulo, coluna) => {
    const botao = document.createElement('button');
    botao.type = 'button';
    botao.append(...titulo.childNodes);
    titulo.append(botao);
    botao.addEventListener('click', () => {
      // Os números começam pelo maior, os nomes por A.
      const sentido = titulo.ariaSort ? (titulo.ariaSort === 'ascending' ? -1 : 1) : (coluna === 0 ? 1 : -1);
      titulos.forEach((t) => t.removeAttribute('aria-sort'));
      titulo.setAttribute('aria-sort', sentido === 1 ? 'ascending' : 'descending');
      const valor = (linha) => linha.cells[coluna].dataset.valor;
      corpo.append(...[...corpo.rows].sort((a, b) => {
        if (coluna === 0) return sentido * a.cells[0].textContent.localeCompare(b.cells[0].textContent, lingua);
        if (valor(a) === '' || valor(b) === '') return (valor(a) === '') - (valor(b) === '');
        return sentido * (valor(a) - valor(b));
      }));
    });
  });
}
