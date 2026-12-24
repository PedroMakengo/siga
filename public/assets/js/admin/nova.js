// Marcação feita pelo posto: a hora escolhida abre o diálogo que a confirma. O envio é do core/formulario.js.
import { limparErros } from '../core/ui.js';
import { iniciarCalendario } from '../marcar/calendario.js';

const dialogo = document.getElementById('form-marcar');
const formulario = dialogo.querySelector('form');
const mensagem = formulario.querySelector('[data-mensagem]');
let actualizar;

iniciarCalendario(document.getElementById('calendario'), (hora) => {
  limparErros(formulario);
  mensagem.textContent = '';
  formulario.elements.vaga_id.value = hora.vaga;
  dialogo.querySelector('[data-quando]').textContent = [hora.quando, hora.medico].filter(Boolean).join(' · ');
  actualizar = hora.actualizar;
  dialogo.showModal();
});

// Se a hora foi recusada, ao fechar mostra como as coisas estão agora.
dialogo.addEventListener('close', () => {
  if (mensagem.textContent !== '') actualizar();
});
