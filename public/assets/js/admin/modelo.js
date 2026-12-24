// Editor de um modelo de email ou SMS: pré-visualização, variáveis, alterações por guardar e envio de teste. O formulario.js trata de guardar.
import '../core/menu.js';
import { http, ErroApi } from '../core/http.js';
import { comCarregamento, limparErros, mostrarErros, notificar } from '../core/ui.js';

const formulario = document.getElementById('form-modelo');
const { corpo, assunto, activo } = formulario.elements;
const dados = () => ({ assunto: assunto?.value ?? '', corpo: corpo.value });

// Os links aparecem como tal, mas não levam a lado nenhum: são de exemplo.
function escrever(elemento, texto) {
  elemento.replaceChildren(...texto.split(/(https?:\/\/\S+)/).map((parte, i) => {
    if (i % 2 === 0) return parte;
    const link = document.createElement('u');
    link.textContent = parte;
    return link;
  }));
}
for (const parte of document.querySelectorAll('[data-exemplo]')) escrever(parte, parte.textContent);

let espera;
let pedido = 0;
async function previsualizar() {
  const este = ++pedido;
  try {
    const exemplo = await http('POST', `${formulario.dataset.api}/previsualizar`, dados());
    if (este !== pedido) return; // entretanto o texto mudou
    for (const parte of document.querySelectorAll('[data-exemplo]')) escrever(parte, exemplo[parte.dataset.exemplo]);
  } catch (erro) {
    if (!(erro instanceof ErroApi)) throw erro;
  }
}

const barra = formulario.querySelector('[data-guardar]');
const mudou = () => [corpo, assunto].some((c) => c && c.value !== c.defaultValue) || (activo && activo.checked !== activo.defaultChecked);
const mostrarBarra = () => { barra.hidden = !mudou(); };
// A barra desaparece com o botão que estava em foco.
const fecharBarra = () => {
  mostrarBarra();
  document.getElementById('nome-modelo').focus({ preventScroll: true });
};
formulario.addEventListener('reset', () => setTimeout(() => { // o evento chega antes de os valores mudarem
  limparErros(formulario);
  clearTimeout(espera);
  previsualizar();
  fecharBarra();
}));
formulario.addEventListener('siga:guardado', ({ detail }) => {
  // O servidor pode ter arrumado o texto ({{ nome }} passa a {{nome}}).
  for (const c of [corpo, assunto]) if (c) c.value = c.defaultValue = detail[c.name];
  if (activo) activo.defaultChecked = activo.checked;
  document.querySelector('[data-alterado]').hidden = !detail.alterado;
  fecharBarra();
});
let aRepor = false;
document.getElementById('repor-modelo').addEventListener('close', ({ target }) => { aRepor = target.returnValue === 'confirmar'; });
window.addEventListener('beforeunload', (evento) => { if (!aRepor && mudou()) evento.preventDefault(); });
mostrarBarra();

formulario.addEventListener('input', () => {
  mostrarBarra();
  clearTimeout(espera);
  espera = setTimeout(previsualizar, 600);
});

// A variável entra onde o cursor ficou, no último campo usado
let campo = corpo;
formulario.addEventListener('focusin', ({ target }) => {
  if (target === corpo || target === assunto) campo = target;
});
formulario.addEventListener('click', ({ target }) => {
  const botao = target.closest('[data-variavel]');
  if (!botao) return;
  campo.setRangeText(`{{${botao.dataset.variavel}}}`, campo.selectionStart, campo.selectionEnd, 'end');
  campo.focus();
  campo.dispatchEvent(new Event('input', { bubbles: true }));
});
// Sem cursor ainda, entra no fim do texto
for (const c of [corpo, assunto]) c?.setSelectionRange(c.value.length, c.value.length);

document.getElementById('testar').addEventListener('click', ({ currentTarget }) => comCarregamento(currentTarget, async () => {
  limparErros(formulario);
  try {
    notificar((await http('POST', `${formulario.dataset.api}/testar`, dados())).mensagem);
  } catch (erro) {
    if (!(erro instanceof ErroApi)) throw erro;
    if (Object.keys(erro.campos).length) mostrarErros(formulario, erro.campos);
    else if ([409, 422].includes(erro.estado)) notificar(erro.message, { tipo: 'error' });
  }
}));
