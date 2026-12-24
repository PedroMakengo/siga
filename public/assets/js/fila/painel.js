// Painel da TV: mostra as chamadas, toca e, se quiserem, lê a senha em voz alta.
import { preencher, sondar } from '../core/sondagem.js';

const corpo = document.body;
const el = (nome) => corpo.querySelector(`[data-${nome}]`);
let conhecidas = null; // as chamadas que já foram anunciadas
let emDestaque = ''; // a chamada que está no talão
let naLista = null; // as que já estavam em "Últimas chamadas"
let som;
let voz = false;
const porAnunciar = [];
let aAnunciar = false;

function desenhar({ chamadas }) {
  // Quem já foi atendido, ou não apareceu, sai do destaque. O servidor manda primeiro as que ainda chamam.
  const actual = chamadas.find((c) => c.activa);
  const anteriores = chamadas.filter((c) => c !== actual).slice(0, 6);
  el('vazio').hidden = Boolean(actual);
  el('bilhete').hidden = !actual;
  el('actual').toggleAttribute('data-vazia', !actual);
  // Só muda o número com outra chamada: se mudar o resto da fila, o que está no ecrã não pisca.
  if ((actual?.chave ?? '') !== emDestaque) {
    emDestaque = actual?.chave ?? '';
    el('numero').replaceChildren(...[...(actual?.numero ?? '')].map((letra) => { // cada algarismo entra por sua vez
      const parte = document.createElement('span');
      parte.textContent = letra;
      return parte;
    }));
  }
  el('balcao').textContent = actual ? preencher(el('balcao').dataset.texto, { n: actual.balcao }) : '';
  el('anteriores').replaceChildren(...anteriores.map((c) => {
    const linha = document.createElement('li');
    const numero = document.createElement('strong');
    const sitio = document.createElement('span');
    numero.textContent = c.numero;
    sitio.textContent = preencher(el('balcao').dataset.texto, { n: c.balcao });
    linha.append(numero, ' ', sitio);
    linha.toggleAttribute('data-activa', c.activa);
    linha.toggleAttribute('data-novo', naLista !== null && !naLista.has(c.chave));
    return linha;
  }));
  naLista = new Set(anteriores.map((c) => c.chave));
  el('nenhuma').hidden = anteriores.length > 0;

  // Ao abrir o painel não anuncia o que já estava chamado.
  if (conhecidas !== null) {
    porAnunciar.push(...chamadas.filter((c) => c.activa && !conhecidas.has(c.chave)).reverse());
    anunciar();
  }
  conhecidas = new Set(chamadas.map((c) => c.chave));
}

/** Duas chamadas quase ao mesmo tempo são lidas uma de cada vez. */
async function anunciar() {
  if (aAnunciar) return;
  aAnunciar = true;
  while (porAnunciar.length) {
    const chamada = porAnunciar.shift();
    const destaque = el('actual');
    destaque.classList.remove('a-chamar');
    void destaque.offsetWidth; // recomeça a animação
    destaque.classList.add('a-chamar');
    await tocar();
    await dizer(chamada);
  }
  aAnunciar = false;
}

async function tocar() {
  // O som pode demorar a ligar, ou ser suspenso pelo sistema. Se não ligar, a chamada segue sem ele.
  if (som?.state !== 'running') await Promise.race([som?.resume(), new Promise((r) => { setTimeout(r, 1000); })]).catch(() => {});
  if (som?.state !== 'running') return;
  [[880, 0], [660, 0.25]].forEach(([frequencia, atraso]) => {
    const inicio = som.currentTime + atraso;
    const nota = som.createOscillator();
    const volume = som.createGain();
    nota.frequency.value = frequencia;
    volume.gain.setValueAtTime(0.5, inicio);
    volume.gain.exponentialRampToValueAtTime(0.001, inicio + 0.7);
    nota.connect(volume).connect(som.destination);
    nota.start(inicio);
    nota.stop(inicio + 0.7);
  });
  await new Promise((r) => { setTimeout(r, 1000); });
}

function dizer({ numero, balcao }) {
  if (!voz || !('speechSynthesis' in window)) return Promise.resolve();
  // "A015" lido letra a letra: "A, 15"
  const fala = new SpeechSynthesisUtterance(preencher(corpo.dataset.fala, { senha: `${numero[0]}, ${Number(numero.slice(1))}`, balcao }));
  fala.lang = 'pt-PT';
  fala.rate = 0.9;
  return new Promise((resolver) => {
    fala.onend = resolver;
    fala.onerror = resolver;
    setTimeout(resolver, 8000); // há browsers que nunca avisam que acabaram
    speechSynthesis.speak(fala);
  });
}

const hora = new Intl.DateTimeFormat('pt-PT', { hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: corpo.dataset.fuso });
const data = new Intl.DateTimeFormat('pt-PT', { weekday: 'long', day: 'numeric', month: 'long', timeZone: corpo.dataset.fuso });
const segundos = document.createElement('small');
el('relogio').append('', segundos);
function relogio() {
  const [h, m, s] = hora.format(new Date()).split(':');
  el('relogio').firstChild.data = `${h}:${m}`;
  segundos.textContent = s;
  const dia = data.format(new Date());
  el('data').textContent = dia[0].toUpperCase() + dia.slice(1);
  setTimeout(relogio, 1000 - (Date.now() % 1000)); // na viragem do segundo, para nunca saltar nenhum
}
relogio();

const lugar = el('mensagens');
const mensagens = JSON.parse(lugar.dataset.mensagens);
let n = 0;
setInterval(() => {
  lugar.toggleAttribute('data-sai', true);
  setTimeout(() => { lugar.textContent = mensagens[++n % mensagens.length]; lugar.toggleAttribute('data-sai', false); }, 400);
}, 12000);

// O browser só deixa tocar, ir a ecrã inteiro e manter o ecrã ligado depois de um clique.
const inicio = document.getElementById('comecar');
inicio.addEventListener('close', async () => {
  voz = inicio.querySelector('[name="voz"]').checked;
  som = new AudioContext();
  document.documentElement.requestFullscreen?.().catch(() => {});
  manterLigado();
  tocar();
});
inicio.showModal();
function manterLigado() { navigator.wakeLock?.request('screen').catch(() => {}); }
document.addEventListener('visibilitychange', () => { if (!document.hidden && som) manterLigado(); });

sondar(`painel/${corpo.dataset.codigo}/estado?token=${encodeURIComponent(corpo.dataset.token)}`, desenhar, {
  intervalo: 3000,
  escondida: true, // atrás de outra janela, continua a tocar
  ligacao: (ligado) => { el('sem-ligacao').hidden = ligado; },
});
