/** Notificação no canto do ecrã. tipo: success | error | info | warning */
export function notificar(titulo, { tipo = 'success', descricao } = {}) {
  // O Basecoat escapa o título e a descrição.
  document.getElementById('toaster')?.toast?.({ category: tipo, title: titulo, description: descricao });
}

/** Abre um diálogo do componente `confirmar` e responde true se a pessoa confirmou. */
export function confirmar(id) {
  const dialogo = document.getElementById(id);
  dialogo.returnValue = '';
  dialogo.showModal();
  return new Promise((resolver) => {
    dialogo.addEventListener('close', () => resolver(dialogo.returnValue === 'confirmar'), { once: true });
  });
}

/** Mostra os erros de um 422 junto dos campos e põe o foco no primeiro. */
export function mostrarErros(formulario, campos) {
  limparErros(formulario);
  let primeiro;
  for (const [nome, mensagens] of Object.entries(campos ?? {})) {
    const entrada = mostrarErroCampo(formulario, nome, mensagens[0]);
    primeiro ??= entrada;
  }
  primeiro?.dispatchEvent(new Event('mostrar', { bubbles: true })); // quem o esconde, mostra-o antes do foco
  primeiro?.focus();
}

/** Mostra o erro de um campo, ou limpa-o se a mensagem for vazia. Devolve a entrada. */
export function mostrarErroCampo(formulario, nome, mensagem) {
  const campo = formulario.querySelector(`[data-campo="${CSS.escape(nome)}"]`);
  if (!campo) return undefined;
  const entrada = campo.querySelector('input, select, textarea');
  campo.querySelector('[data-erro]').textContent = mensagem;
  if (mensagem) {
    campo.dataset.invalid = 'true';
    entrada?.setAttribute('aria-invalid', 'true');
  } else {
    delete campo.dataset.invalid;
    entrada?.removeAttribute('aria-invalid');
  }
  return entrada;
}

export function limparErros(formulario) {
  for (const campo of formulario.querySelectorAll('[data-campo]')) mostrarErroCampo(formulario, campo.dataset.campo, '');
}

/** Bloqueia o botão enquanto a acção corre, para impedir o duplo clique. */
export async function comCarregamento(botao, accao) {
  if (botao.disabled) return undefined;
  botao.disabled = true;
  botao.setAttribute('aria-busy', 'true');
  try {
    return await accao();
  } finally {
    botao.disabled = false;
    botao.removeAttribute('aria-busy');
  }
}

/**
 * Prepara o formulário de um diálogo com os `data-*` do botão que o abre: o endpoint, o método, o título e os
 * valores (JSON). Uma lista de valores marca as caixas `nome[]` correspondentes.
 */
function prepararFormulario(dialogo, { api, metodo, titulo, valores }) {
  const formulario = dialogo.querySelector('form');
  formulario.reset();
  limparErros(formulario);
  const mensagem = formulario.querySelector('[data-mensagem]');
  if (mensagem) mensagem.textContent = '';
  formulario.dataset.api = api;
  formulario.dataset.metodo = metodo ?? 'POST';
  dialogo.querySelector('h2').textContent = titulo;
  for (const [nome, valor] of Object.entries(JSON.parse(valores ?? '{}'))) {
    if (Array.isArray(valor)) {
      const escolhidos = valor.map(String);
      for (const caixa of formulario.querySelectorAll(`[name="${CSS.escape(nome)}[]"]`)) caixa.checked = escolhidos.includes(caixa.value);
    } else {
      formulario.elements[nome].value = valor ?? '';
    }
  }
}

/** Menu ao lado: largo, ou só com ícones. Se não couber todo em altura, os nomes passam para a dica do browser. */
function acertarMenu(botao) {
  const curto = document.documentElement.classList.contains('menu-curto');
  botao.setAttribute('aria-expanded', String(!curto));
  botao.setAttribute('aria-label', curto ? botao.dataset.mostrar : botao.dataset.esconder);
  const menu = document.querySelector('.gestao-nav');
  if (!menu) return;
  menu.toggleAttribute('data-corre', menu.scrollHeight > menu.clientHeight + 1);
  for (const ligacao of menu.querySelectorAll('a')) ligacao.title = curto && 'corre' in menu.dataset ? ligacao.textContent : '';
}
const recolher = document.querySelector('[data-recolher]');
if (recolher) {
  acertarMenu(recolher);
  addEventListener('resize', () => acertarMenu(recolher));
  recolher.addEventListener('click', () => {
    const curto = document.documentElement.classList.toggle('menu-curto');
    try { localStorage.setItem('siga-menu', curto ? 'curto' : 'largo'); } catch { /* armazenamento bloqueado */ }
    acertarMenu(recolher);
  });
}

/** O olho dos campos de senha. Ao enviar, a senha volta a ficar escondida. */
function verSenha(botao, visivel) {
  botao.parentElement.querySelector('input').type = visivel ? 'text' : 'password';
  botao.toggleAttribute('data-visivel', visivel);
  botao.setAttribute('aria-label', visivel ? botao.dataset.esconder : botao.dataset.mostrar);
}
// Carregar no olho não tira o cursor do campo nem fecha o teclado do telemóvel.
document.addEventListener('mousedown', (evento) => { if (evento.target.closest('[data-ver-senha]')) evento.preventDefault(); });
document.addEventListener('submit', (evento) => {
  for (const botao of evento.target.querySelectorAll('[data-ver-senha][data-visivel]')) verSenha(botao, false);
}, true);

document.addEventListener('click', (evento) => {
  const alvo = evento.target.closest('[data-mudar-tema], [data-abrir], [data-fechar], [data-notificar], [data-ver-senha]');
  if (!alvo) return;

  if ('mudarTema' in alvo.dataset) {
    const escuro = document.documentElement.classList.toggle('dark');
    try { localStorage.setItem('siga-tema', escuro ? 'escuro' : 'claro'); } catch { /* armazenamento bloqueado */ }
  } else if ('verSenha' in alvo.dataset) {
    verSenha(alvo, !('visivel' in alvo.dataset));
  } else if (alvo.dataset.abrir) {
    const dialogo = document.getElementById(alvo.dataset.abrir);
    if (alvo.dataset.api) prepararFormulario(dialogo, alvo.dataset);
    dialogo?.showModal();
  } else if ('fechar' in alvo.dataset) {
    alvo.closest('dialog').close();
  } else {
    notificar(alvo.dataset.notificar);
  }
});
