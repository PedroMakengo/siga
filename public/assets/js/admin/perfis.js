// Permissões de um perfil: conta as alterações, mostra a barra de guardar só quando as há e avisa antes de sair.
import '../core/menu.js';

const formulario = document.getElementById('form-permissoes');
const barra = formulario.querySelector('[data-guardar]');

if (barra) {
  const caixas = [...formulario.querySelectorAll('[type="checkbox"]')];
  const mudadas = () => caixas.filter((caixa) => caixa.checked !== caixa.defaultChecked);

  const mostrar = () => {
    const n = mudadas().length;
    barra.hidden = n === 0;
    if (n) barra.querySelector('[data-alteracoes]').textContent = n === 1 ? formulario.dataset.uma : formulario.dataset.varias.replace('{n}', n);
    for (const caixa of caixas) caixa.closest('label').toggleAttribute('data-mudada', caixa.checked !== caixa.defaultChecked);
    for (const grupo of formulario.querySelectorAll('.perfis-grupo')) {
      const todas = [...grupo.querySelectorAll('[type="checkbox"]')];
      grupo.querySelector('[data-conta]').textContent = `${todas.filter((caixa) => caixa.checked).length}/${todas.length}`;
    }
  };
  // A barra desaparece com o botão que estava em foco.
  const voltarAoTopo = () => document.getElementById('nome-perfil').focus({ preventScroll: true });

  formulario.addEventListener('change', mostrar);
  formulario.addEventListener('reset', () => setTimeout(() => { mostrar(); voltarAoTopo(); })); // o evento chega antes de os valores mudarem
  formulario.addEventListener('siga:guardado', () => {
    for (const caixa of caixas) caixa.defaultChecked = caixa.checked;
    mostrar();
    voltarAoTopo();
  });
  window.addEventListener('beforeunload', (evento) => { if (mudadas().length) evento.preventDefault(); });
  mostrar();
}
