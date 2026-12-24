import { http, ErroApi } from '../core/http.js';
import { comCarregamento, limparErros, mostrarErros, notificar } from '../core/ui.js';

const formulario = document.getElementById('form-registo');
const campos = formulario.elements;

// Etapas: cada uma é confirmada pelo servidor antes de avançar, com as mesmas regras do envio final.
const etapas = [...formulario.querySelectorAll('[data-etapa]')];
const marcos = [...formulario.querySelectorAll('[data-etapas] li')];
const carro = formulario.querySelector('[data-carro]');
const contagem = formulario.querySelector('[data-contagem]');
const anterior = formulario.querySelector('[data-anterior]');
const enviar = formulario.querySelector('[type="submit"]');
let actual = 0;

function irPara(n, { foco = true } = {}) {
  formulario.classList.toggle('para-tras', n < actual);
  actual = n;
  etapas.forEach((etapa, i) => { etapa.hidden = i !== n; });
  marcos.forEach((marco, i) => {
    marco.toggleAttribute('data-feito', i < n);
    if (i === n) marco.setAttribute('aria-current', 'step');
    else marco.removeAttribute('aria-current');
  });
  carro.style.left = `${((n + 0.5) / etapas.length) * 100}%`;
  contagem.textContent = contagem.dataset.texto.replace('{n}', n + 1);
  anterior.hidden = n === 0;
  enviar.textContent = n === etapas.length - 1 ? enviar.dataset.criar : enviar.dataset.continuar;
  if (foco) etapas[n].querySelector('input, select').focus();
}

// O botão de voltar do telemóvel volta à etapa anterior, em vez de sair da página.
history.replaceState({ etapa: 0 }, '');
addEventListener('popstate', (e) => { if (!formulario.hidden) irPara(e.state?.etapa ?? 0); });
anterior.addEventListener('click', () => history.back());

formulario.addEventListener('submit', (evento) => {
  if (actual === etapas.length - 1) return; // segue para o formulario.js
  evento.preventDefault();
  evento.stopPropagation();
  const etapa = etapas[actual];
  const dados = Object.fromEntries([...etapa.elements].filter((c) => c.name).map((c) => [c.name, c.value]));
  comCarregamento(enviar, async () => {
    try {
      await http('POST', 'auth/registo/etapa', dados);
      limparErros(formulario);
      history.pushState({ etapa: actual + 1 }, '');
      irPara(actual + 1);
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      if (erro.estado === 422) mostrarErros(formulario, erro.campos);
    }
  });
});
// Um erro do envio final pode estar numa etapa anterior.
formulario.addEventListener('mostrar', (evento) => {
  const n = etapas.findIndex((etapa) => etapa.contains(evento.target));
  if (n < 0 || n === actual) return;
  history.pushState({ etapa: n }, '');
  irPara(n, { foco: false });
});

// Força da senha
const forca = document.getElementById('forca-senha');
campos.senha.addEventListener('input', () => {
  const senha = campos.senha.value;
  const variedade = [/\p{Ll}/u, /\p{Lu}/u, /\d/, /[^\p{L}\d]/u].filter((r) => r.test(senha)).length;
  let nivel = senha === '' ? '' : 'fraca';
  if (senha.length >= 8 && /\p{L}/u.test(senha) && /\d/.test(senha)) {
    nivel = senha.length >= 14 || (senha.length >= 11 && variedade >= 3) ? 'forte' : 'media';
  }
  forca.querySelector('[data-barra]').dataset.nivel = nivel;
  forca.querySelector('[data-texto]').textContent = forca.dataset[nivel] ?? '';
});

// Reenviar o email, com um minuto de espera à vista
const reenviar = document.querySelector('[data-reenviar]');
const textoInicial = reenviar.textContent;
function esperar(segundos) {
  reenviar.disabled = segundos > 0;
  reenviar.textContent = segundos > 0 ? reenviar.dataset.espera.replace('{segundos}', segundos) : textoInicial;
  if (segundos > 0) setTimeout(esperar, 1000, segundos - 1);
}
reenviar.addEventListener('click', async () => {
  reenviar.disabled = true;
  try {
    await http('POST', 'auth/reenviar-verificacao', { email: campos.email.value });
    notificar(reenviar.dataset.feito);
    esperar(60);
  } catch (erro) {
    reenviar.disabled = false;
    if (!(erro instanceof ErroApi)) throw erro;
  }
});
