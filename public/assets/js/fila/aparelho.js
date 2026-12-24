// Aparelho de senhas: um ecrã de cada vez, e volta sempre ao início para a pessoa seguinte.
import { http, ErroApi } from '../core/http.js';
import { lerJson, preencher, sondar } from '../core/sondagem.js';
import { imprimirTalao, lugar, preencherTalao } from './talao.js';

const PARADO = 45000; // sem ninguém a tocar
const COM_SENHA = 15000; // tempo para ler o número e fotografar o QR

const corpo = document.body;
const { codigo: posto, token } = corpo.dataset;
const textos = lerJson('textos-aparelho');
const talao = document.getElementById('talao');
const ecra = (nome) => document.querySelector(`[data-e="${nome}"]`);
const prioridade = document.querySelector('[data-prioridade]');
const tirar = document.querySelector('[data-tirar]');
const casas = [...document.querySelectorAll('[data-casas] span')];
const barra = document.querySelector('[data-tempo]');
let pedido; // o que vai ser enviado: { codigo } ou { servico_id }
let ocupado = false;
let temporizador;

function ir(nome) {
  for (const seccao of document.querySelectorAll('[data-e]')) seccao.hidden = seccao.dataset.e !== nome;
  corpo.dataset.ecra = nome;
  if (nome === 'inicio') pedido = undefined;
  if (nome !== 'confirmar') prioridade.checked = false;
  escrever('');
  ecra(nome).scrollTop = 0;
  ecra(nome).querySelector('h2').focus({ preventScroll: true });
  esperar();
}

function esperar() {
  clearTimeout(temporizador);
  const actual = corpo.dataset.ecra;
  if (actual === 'inicio') return;
  const tempo = actual === 'senha' ? COM_SENHA : PARADO;
  temporizador = setTimeout(() => (ocupado ? esperar() : ir('inicio')), tempo);
  if (actual === 'senha') {
    for (const animacao of barra.getAnimations()) animacao.cancel();
    barra.animate([{ transform: 'scaleX(1)' }, { transform: 'scaleX(0)' }], { duration: tempo, fill: 'forwards' });
  }
}
document.addEventListener('pointerdown', esperar);
document.addEventListener('keydown', esperar);

function avisar(mensagem) {
  document.querySelector('[data-aviso]').textContent = mensagem;
  ir('aviso');
}

/** Um pedido de cada vez. O que correr mal é explicado no ecrã, porque aqui não há quem leia um aviso no canto. */
async function fazer(accao) {
  if (ocupado) return;
  ocupado = true;
  corpo.setAttribute('aria-busy', 'true');
  tirar.disabled = true;
  try {
    await accao();
  } catch (erro) {
    if (!(erro instanceof ErroApi)) throw erro;
    avisar([404, 409, 422, 429].includes(erro.estado) ? erro.message : textos.falhou);
  } finally {
    ocupado = false;
    corpo.removeAttribute('aria-busy');
    tirar.disabled = false;
  }
}

const consultar = (codigo) => fazer(async () => {
  const m = await http('POST', `aparelho/${posto}/consultar`, { token, codigo });
  if (!m.pode) return avisar(m.mensagem);
  pedido = { codigo: m.codigo };
  if (m.situacao === 'ja_tem_senha') return emitir(); // perdeu o talão: sai outra vez a mesma senha
  confirmar(m.servico, preencher(textos.marcada, m), m.situacao === 'a_horas' ? '' : m.mensagem);
});

function confirmar(servico, hora = '', mensagem = '') {
  for (const [nome, valor] of Object.entries({ servico, hora, mensagem })) document.querySelector(`[data-r="${nome}"]`).textContent = valor;
  ir('confirmar');
}

async function emitir() {
  const s = await http('POST', `aparelho/${posto}/senha`, { token, ...pedido, prioridade: prioridade.checked });
  preencherTalao(talao, s);
  const por = (nome, valor) => { document.querySelector(`[data-s="${nome}"]`).textContent = valor; };
  por('numero', s.numero);
  por('falado', ` ${s.numero}`);
  por('lugar', lugar(talao, s));
  document.querySelector('[data-s="prioridade"]').hidden = !s.pede_prioridade;
  ecra('senha').querySelector('img').src = s.qr;
  ir('senha');
  if ('imprimir' in corpo.dataset) {
    await imprimirTalao(talao);
    esperar();
  }
}
tirar.addEventListener('click', () => fazer(emitir));

document.addEventListener('click', (evento) => {
  const botao = evento.target.closest('[data-ir], [data-servico], [data-tecla], [data-apagar]');
  if (!botao || ocupado) return;
  if (botao.dataset.ir) {
    ir(botao.dataset.ir);
  } else if (botao.dataset.servico) {
    pedido = { servico_id: botao.dataset.servico };
    confirmar(botao.querySelector('strong').textContent);
  } else {
    escrever('apagar' in botao.dataset ? escrito.slice(0, -1) : (escrito + botao.dataset.tecla).slice(0, 4));
    if (escrito.length === 4) consultar(escrito);
  }
});

// ---- O código: do teclado do ecrã, de um teclado, ou do leitor de QR, que escreve muito depressa e acaba em Enter
let escrito = '';
let lido = '';
let ultima = 0;
function escrever(texto) {
  escrito = texto;
  lido = '';
  casas.forEach((casa, i) => { casa.textContent = texto[i] ?? ''; });
}
document.addEventListener('keydown', (evento) => {
  if (evento.ctrlKey || evento.altKey || evento.metaKey) return;
  if (evento.timeStamp - ultima > 2000) lido = '';
  if (evento.key === 'Enter' && (lido.length >= 8 || (lido.length === 4 && corpo.dataset.ecra === 'codigo'))) {
    evento.preventDefault(); // senão o Enter carregava também no botão com o foco
    const codigo = lido;
    lido = '';
    consultar(codigo);
  } else if (evento.key === 'Backspace') {
    escrever(escrito.slice(0, -1));
    lido = escrito;
  } else if (evento.key.length === 1 && evento.key !== ' ') {
    ultima = evento.timeStamp;
    lido += evento.key;
    if (corpo.dataset.ecra === 'codigo' && lido.length <= 4) {
      escrito = lido.toUpperCase();
      casas.forEach((casa, i) => { casa.textContent = escrito[i] ?? ''; });
    }
  }
});

// ---- Quantas pessoas esperam, e se o servidor responde
function servicos(lista) {
  for (const s of lista) {
    const botao = document.querySelector(`[data-servico="${s.id}"]`);
    if (!botao) continue;
    botao.disabled = s.restantes === 0;
    botao.querySelector('[data-espera]').textContent = s.restantes === 0 ? textos.esgotado : s.espera === 0 ? textos.ninguem : preencher(textos.espera, { n: s.espera });
  }
}
servicos(textos.servicos);
sondar(`aparelho/${posto}/estado?token=${encodeURIComponent(token)}`, (dados) => servicos(dados.servicos), {
  intervalo: 15000,
  escondida: true,
  ligacao: (ligado) => { document.querySelector('[data-fora]').hidden = ligado; },
});

const relogio = document.querySelector('[data-relogio]');
const horas = new Intl.DateTimeFormat('pt-PT', { hour: '2-digit', minute: '2-digit', timeZone: corpo.dataset.fuso });
const acertar = () => { relogio.textContent = horas.format(new Date()); };
acertar();
setInterval(acertar, 1000);
document.addEventListener('contextmenu', (evento) => evento.preventDefault());
