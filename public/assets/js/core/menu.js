// Menu de acções (.agenda-menu, com popover): abre junto do seu botão, encostado à direita dele ou, com data-esquerda, à esquerda.
for (const menu of document.querySelectorAll('.agenda-menu')) {
  menu.addEventListener('toggle', (evento) => {
    if (evento.newState !== 'open') return;
    const botao = document.querySelector(`[popovertarget="${menu.id}"]`).getBoundingClientRect();
    const cabe = botao.bottom + menu.offsetHeight + 8 < innerHeight;
    menu.style.top = `${cabe ? botao.bottom + 4 : botao.top - menu.offsetHeight - 4}px`;
    menu.style.left = `${Math.max(8, 'esquerda' in menu.dataset ? botao.left : botao.right - menu.offsetWidth)}px`;
  });
}
// O menu fica preso ao ecrã: ao deslizar a página já não estaria junto do botão.
addEventListener('scroll', () => document.querySelector('.agenda-menu:popover-open')?.hidePopover(), { passive: true });
