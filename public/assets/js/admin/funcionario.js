// Os postos só aparecem nos perfis limitados a postos, e os balcões só nos postos escolhidos (gestao.css).
// O servidor ignora os escondidos.
import '../core/menu.js';
import { mostrarErroCampo } from '../core/ui.js';

const formulario = document.getElementById('form-funcionario');

function actualizar() {
  const global = formulario.querySelector('[name="perfil_id"]:checked')?.dataset.ambito === 'GLOBAL';
  formulario.querySelector('[data-global]').hidden = !global;
  formulario.querySelector('[data-lugares]').hidden = global;
}

formulario.addEventListener('change', actualizar);
// Ao corrigir um campo, o erro sai logo.
formulario.addEventListener('input', (evento) => {
  const campo = evento.target.closest('[data-campo][data-invalid]');
  if (campo) mostrarErroCampo(formulario, campo.dataset.campo, '');
});
actualizar();

const simples = (texto) => texto.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
const procurar = formulario.querySelector('[data-procurar]');
procurar?.addEventListener('input', () => {
  const texto = simples(procurar.value.trim());
  let algum = false;
  for (const linha of formulario.querySelectorAll('.equipa-lugares > li')) {
    linha.hidden = !simples(linha.querySelector('label').textContent).includes(texto);
    algum ||= !linha.hidden;
  }
  formulario.querySelector('[data-nenhum]').hidden = algum;
});
// Aqui o Enter não pode enviar o formulário.
procurar?.addEventListener('keydown', (evento) => { if (evento.key === 'Enter') evento.preventDefault(); });
