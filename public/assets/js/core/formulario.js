/**
 * Carregado em todas as páginas. O ui.js entra só por import: com um <script> próprio, o endereço seria
 * outro (?v=), o browser criava dois módulos e cada clique era tratado duas vezes.
 *
 * Formulários enviados por AJAX, só com atributos no HTML:
 *
 *   data-api="auth/login"   endpoint, relativo a /api/v1/
 *   data-metodo="PUT"       por omissão, POST
 *
 *   data-confirmar="id"      pede confirmação no diálogo antes de enviar
 *
 * Os nomes `a[b][c]` e `a[]` dão objectos e listas, como num formulário PHP.
 *
 * Depois do sucesso, por esta ordem:
 *   `seguinte` na resposta  ou data-seguinte="url"   vai para a página
 *   data-recarregar                                  recarrega a página
 *   data-mostrar="id"                                troca o formulário pelo elemento; data-copia="campo" recebe o que se escreveu
 *   data-aviso="texto"                               mostra uma notificação e fica na página; o formulário recebe o evento siga:guardado, com a resposta em detail
 */
import { http, ErroApi } from './http.js';
import { comCarregamento, confirmar, limparErros, mostrarErros, notificar } from './ui.js';

document.addEventListener('submit', async (evento) => {
  const formulario = evento.target;
  if (!formulario.dataset.api) return;
  evento.preventDefault();
  if (formulario.dataset.confirmar && !(await confirmar(formulario.dataset.confirmar))) return;

  const mensagem = formulario.querySelector('[data-mensagem]');
  if (mensagem) mensagem.textContent = '';
  limparErros(formulario);

  await comCarregamento(evento.submitter ?? formulario.querySelector('[type="submit"]'), async () => {
    try {
      const dados = lerFormulario(formulario);
      const resposta = await http(formulario.dataset.metodo ?? 'POST', formulario.dataset.api, dados, { idempotencia: formulario.dataset.idempotencia });
      await concluir(formulario, resposta, dados);
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      const visiveis = Object.keys(erro.campos).filter((nome) => formulario.querySelector(`[data-campo="${CSS.escape(nome)}"]`));
      if (visiveis.length) mostrarErros(formulario, erro.campos);
      // Sem campo visível onde a mostrar, a mensagem fica junto do botão. O http() já avisa dos outros erros.
      else if ([409, 422].includes(erro.estado)) {
        const texto = Object.values(erro.campos)[0]?.[0] ?? erro.message;
        if (mensagem) mensagem.textContent = texto;
        else notificar(texto, { tipo: 'error' });
      }
    }
  });
});

window.addEventListener('load', () => {
  const aviso = sessionStorage.getItem('siga-aviso');
  if (!aviso) return;
  sessionStorage.removeItem('siga-aviso');
  notificar(aviso, { tipo: 'warning' });
});

/** Até a página nova aparecer, o formulário fica fechado: aberto e preenchido, parecia que nada tinha acontecido. */
async function sair(formulario, mudarDePagina) {
  formulario.inert = true;
  mudarDePagina();
  await new Promise((voltou) => { addEventListener('pageshow', voltou, { once: true }); }); // só com o botão Voltar do browser
  formulario.inert = false;
}

async function concluir(formulario, resposta, dados) {
  const seguinte = resposta?.seguinte ?? formulario.dataset.seguinte;
  if (seguinte) {
    await sair(formulario, () => location.assign(seguinte));
  } else if ('recarregar' in formulario.dataset) {
    // O aviso tem de sobreviver ao recarregar da página.
    if (resposta?.aviso) sessionStorage.setItem('siga-aviso', resposta.aviso);
    await sair(formulario, () => location.reload());
  } else if (formulario.dataset.mostrar) {
    const destino = document.getElementById(formulario.dataset.mostrar);
    for (const copia of destino.querySelectorAll('[data-copia]')) {
      copia['value' in copia ? 'value' : 'textContent'] = dados[copia.dataset.copia] ?? '';
    }
    formulario.hidden = true;
    destino.hidden = false;
    destino.focus();
  } else if (formulario.dataset.aviso) {
    notificar(formulario.dataset.aviso);
    if (resposta?.aviso) notificar(resposta.aviso, { tipo: 'warning' });
    formulario.dispatchEvent(new CustomEvent('siga:guardado', { detail: resposta }));
  }
}

function lerFormulario(formulario) {
  const dados = {};
  for (const [nome, valor] of new FormData(formulario)) {
    const chaves = nome.split('[').map((parte) => parte.replace(/\]$/, ''));
    const ultima = chaves.pop();
    let destino = dados;
    chaves.forEach((chave, i) => {
      destino = destino[chave] ??= (chaves[i + 1] ?? ultima) === '' ? [] : {};
    });
    if (ultima === '') destino.push(valor);
    else destino[ultima] = valor;
  }
  return dados;
}
