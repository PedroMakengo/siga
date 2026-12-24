// Corre antes de a página ser desenhada, para não piscar em claro. Não é um módulo.
(() => {
  let guardado = null;
  try { guardado = localStorage.getItem('siga-tema'); } catch { /* armazenamento bloqueado */ }
  const escuro = guardado ? guardado === 'escuro' : matchMedia('(prefers-color-scheme: dark)').matches;
  document.documentElement.classList.toggle('dark', escuro);
  // O menu da área do utente fica como a pessoa o deixou.
  try { document.documentElement.classList.toggle('menu-curto', localStorage.getItem('siga-menu') === 'curto'); } catch { /* armazenamento bloqueado */ }
  document.documentElement.classList.add('com-js');
})();
