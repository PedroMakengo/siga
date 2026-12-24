// Descarrega sem sair da página, para mostrar que está a ser feito e os erros junto dos campos.
import { comCarregamento, limparErros, mostrarErros, notificar } from '../core/ui.js';

const formularios = [...document.querySelectorAll('[data-relatorio]')];

function marcarAtalho({ elements, parentElement }) {
  for (const b of parentElement.querySelectorAll('[data-de]')) {
    b.setAttribute('aria-pressed', String(b.dataset.de === elements.de.value && b.dataset.ate === elements.ate.value));
  }
}

// As datas, o posto e o serviço escolhidos num relatório passam para os outros.
function copiar(origem) {
  for (const outro of formularios) {
    if (outro !== origem) {
      for (const nome of ['de', 'ate', 'posto_id', 'servico_id']) {
        const [de, para] = [origem.elements[nome], outro.elements[nome]];
        if (de && para && (para.type !== 'select-one' || [...para.options].some((o) => o.value === de.value))) para.value = de.value;
      }
    }
    if (outro.elements.de) marcarAtalho(outro);
  }
}

for (const formulario of formularios) {
  formulario.addEventListener('change', () => copiar(formulario));
  const atalhos = formulario.querySelector('.relatorio-atalhos');
  if (!atalhos) continue;
  atalhos.hidden = false;
  marcarAtalho(formulario);
  atalhos.addEventListener('click', (evento) => {
    const botao = evento.target.closest('button');
    if (!botao) return;
    formulario.elements.de.value = botao.dataset.de;
    formulario.elements.ate.value = botao.dataset.ate;
    limparErros(formulario);
    copiar(formulario);
  });
}

// /admin/relatorios#relatorio-mensal abre já esse relatório.
const pedido = location.hash.startsWith('#relatorio-') ? document.getElementById(location.hash.slice(1)) : null;
if (pedido) pedido.open = true;

document.addEventListener('submit', async (evento) => {
  const formulario = evento.target.closest('[data-relatorio]');
  if (!formulario) return;
  evento.preventDefault();
  limparErros(formulario);
  const botao = evento.submitter ?? formulario.querySelector('[type="submit"]');
  await comCarregamento(botao, async () => {
    const resposta = await fetch(`${botao.formAction}?${new URLSearchParams(new FormData(formulario))}`, { credentials: 'same-origin' }).catch(() => null);
    if (resposta?.redirected) {
      location.assign(resposta.url);
      return;
    }
    if (!resposta?.ok) {
      const erro = (await resposta?.json().catch(() => null))?.erro;
      if (erro?.campos) mostrarErros(formulario, erro.campos);
      if (!erro?.campos || !formulario.querySelector('[data-invalid]')) notificar(Object.values(erro?.campos ?? {})[0]?.[0] ?? erro?.mensagem ?? formulario.dataset.falhou, { tipo: 'error' });
      return;
    }
    const ligacao = document.createElement('a');
    ligacao.href = URL.createObjectURL(await resposta.blob());
    ligacao.download = /filename="([^"]+)"/.exec(resposta.headers.get('Content-Disposition') ?? '')?.[1] ?? '';
    ligacao.click();
    notificar(formulario.dataset.feito.replace('{nome}', ligacao.download));
    setTimeout(() => URL.revokeObjectURL(ligacao.href), 60000);
  });
});
