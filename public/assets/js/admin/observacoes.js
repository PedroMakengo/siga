// Observações do paciente (RF-80): o texto só vem quando alguém o pede, e o pedido fica na auditoria.
import { http, ErroApi } from '../core/http.js';
import { comCarregamento, notificar } from '../core/ui.js';

export function botaoObservacoes(marcacao, texto) {
  const botao = document.createElement('button');
  botao.type = 'button';
  botao.className = 'btn';
  botao.dataset.variant = 'outline';
  botao.dataset.size = 'sm';
  botao.dataset.verObservacoes = marcacao;
  botao.textContent = texto;
  return botao;
}

document.addEventListener('click', (evento) => {
  const botao = evento.target.closest('[data-ver-observacoes]');
  if (!botao) return;
  comCarregamento(botao, async () => {
    try {
      const { observacoes } = await http('POST', `admin/agenda/${botao.dataset.verObservacoes}/observacoes`);
      const onde = botao.parentElement;
      onde.textContent = observacoes ?? '';
      onde.tabIndex = -1;
      onde.focus({ preventScroll: true });
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      if ([404, 409].includes(erro.estado)) notificar(erro.message, { tipo: 'error' });
    }
  });
});
