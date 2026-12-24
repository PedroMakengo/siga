// Assistente de marcação: muda de passo sem recarregar a página, com o endereço sempre certo
import { iniciarCalendario } from './calendario.js';
import { criarEscolha } from './escolha.js';
import { http, ErroApi } from '../core/http.js';
import { comCarregamento, mostrarErroCampo, mostrarErros, notificar } from '../core/ui.js';
import { calmo } from '../site/calmo.js';

let relogio;
let hora; // a que está escolhida no passo 3
let ultimo = 0; // só a resposta à última mudança de passo é mostrada

/** Vai buscar a página do passo e troca o conteúdo. Se já não for do assistente (ex.: login), abre-a normalmente. */
async function irPara(endereco, guardar = true) {
  const numero = ++ultimo;
  const actual = document.getElementById('assistente');
  actual.setAttribute('aria-busy', 'true');
  let resposta;
  let pagina;
  try {
    resposta = await fetch(endereco, { credentials: 'same-origin' });
    pagina = new DOMParser().parseFromString(await resposta.text(), 'text/html');
  } catch {
    location.assign(endereco);
    return;
  }
  if (numero !== ultimo) return;
  const novo = pagina.getElementById('assistente');
  if (!resposta.ok || !novo) {
    location.assign(resposta.ok ? resposta.url : endereco);
    return;
  }

  const antes = actual.querySelector('.passos-carro')?.offsetLeft;
  actual.replaceWith(document.importNode(novo, true));
  document.title = pagina.title;
  if (guardar) history.pushState(null, '', resposta.url);
  iniciar();
  mover(antes);
  window.scrollTo({ top: 0 });
  document.querySelector('#assistente h1').focus({ preventScroll: true });
}

/** O candongueiro segue do passo anterior para o novo, e o conteúdo entra do mesmo lado. */
function mover(antes) {
  const carro = document.querySelector('.passos-carro');
  if (!carro || antes === undefined || calmo.matches) return;
  const distancia = antes - carro.offsetLeft;
  if (distancia === 0) return;
  const tempo = { duration: 1100, easing: 'cubic-bezier(.4,0,.15,1)' };
  carro.animate([{ transform: `translateX(${distancia}px)` }, { transform: 'none' }], tempo);
  for (const roda of carro.querySelectorAll('[data-h="roda"]')) roda.animate([{ transform: `rotate(${distancia / 6}rad)` }, { transform: 'none' }], tempo);
  document.querySelector('.passo-principal')?.animate(
    [{ opacity: 0, transform: `translateX(${distancia < 0 ? 32 : -32}px)` }, { opacity: 1, transform: 'none' }],
    { duration: 450, easing: 'cubic-bezier(.16,1,.3,1)' },
  );
}

/** Escreve no bilhete ao lado o que já está escolhido. */
function resumir(nome, texto) {
  const linha = document.querySelector(`[data-resumo="${nome}"]`);
  if (!linha) return;
  linha.textContent = texto || linha.dataset.vazio;
  linha.parentElement.toggleAttribute('data-cheia', Boolean(texto));
}

/** Passo 1: posto, categoria e serviço. Mudar uma lista limpa as seguintes. */
function iniciarEscolhas(formulario) {
  const campo = (nome) => formulario.querySelector(`[data-campo="${nome}"]`);
  const textos = formulario.dataset;
  let pedido = 0;

  const posto = criarEscolha(campo('posto'), async (escolhido) => {
    mostrarErroCampo(formulario, 'posto', '');
    resumir('posto', escolhido.texto);
    servicos = [];
    mostrarCategorias('');
    const numero = ++pedido;
    categoria.carregar(true);
    try {
      const resposta = await http('GET', `catalogo/postos/${escolhido.valor}`);
      if (numero !== pedido) return;
      servicos = resposta.servicos.map((s) => ({ valor: String(s.id), texto: s.nome, grupo: s.categoria, detalhe: textos.minutos.replace('{n}', s.duracao_min) }));
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      if (numero === pedido) mostrarErroCampo(formulario, 'posto', erro.message);
      return;
    } finally {
      if (numero === pedido) categoria.carregar(false);
    }
    if (servicos.length === 0) mostrarErroCampo(formulario, 'posto', textos.semServicos);
    // Quem veio da página de um serviço já disse o que quer.
    const pedida = servicos.find((s) => s.valor === textos.pedido);
    mostrarCategorias(pedida?.grupo ?? '', pedida?.valor);
  });
  const categoria = criarEscolha(campo('categoria'), (escolhida) => {
    mostrarErroCampo(formulario, 'categoria', '');
    mostrarServicos(escolhida.valor);
  });
  const servico = criarEscolha(campo('servico'), (escolhido) => {
    mostrarErroCampo(formulario, 'servico', '');
    resumir('servico', escolhido.texto);
    guardar();
  });
  let servicos = servico.opcoes;

  function mostrarCategorias(valor, doServico) {
    const nomes = [...new Set(servicos.map((s) => s.grupo))];
    const unica = nomes.length === 1 ? nomes[0] : '';
    categoria.definir(nomes.map((nome) => ({ valor: nome, texto: nome })), valor || unica);
    mostrarServicos(valor || unica, doServico);
  }
  function mostrarServicos(nome, valor = '') {
    servico.definir(servicos.filter((s) => s.grupo === nome).map(({ grupo, ...resto }) => resto), valor);
    resumir('servico', servico.escolhida?.texto);
    guardar();
  }
  /** As escolhas ficam no endereço: recarregar não as perde. */
  function guardar() {
    const url = new URL(location.pathname, location.origin);
    for (const [nome, escolha] of Object.entries({ posto, categoria, servico })) {
      if (escolha.valor) url.searchParams.set(nome, escolha.valor);
    }
    if (servico.valor) url.searchParams.set('passo', 1);
    if (textos.tipo) url.searchParams.set('tipo', textos.tipo);
    // Sem posto, o serviço pedido continua no endereço.
    if (!posto.valor && textos.pedido !== '0') url.searchParams.set('servico', textos.pedido);
    history.replaceState(null, '', url);
  }

  const naoEscolhido = servico.escolhida?.grupo ?? new URL(location.href).searchParams.get('categoria') ?? '';
  if (posto.valor) mostrarCategorias(naoEscolhido, servico.valor);
  else mostrarCategorias('');

  formulario.addEventListener('submit', (evento) => {
    evento.preventDefault();
    for (const [nome, escolha] of Object.entries({ posto, categoria, servico })) {
      if (escolha.valor) continue;
      mostrarErros(formulario, { [nome]: [textos[`erro${nome[0].toUpperCase()}${nome.slice(1)}`]] });
      escolha.focar();
      return;
    }
    irPara(`${location.pathname}?posto=${posto.valor}&servico=${servico.valor}`);
  });

  const localizar = formulario.querySelector('[data-localizar]');
  if (localizar && 'geolocation' in navigator && window.isSecureContext) {
    localizar.hidden = false;
    localizar.addEventListener('click', () => comCarregamento(localizar, () => ordenarPorDistancia(localizar, posto)));
  }
}

/** Passo 3: a hora só é reservada ao carregar em Seguinte. */
function iniciarHoras(calendario) {
  hora = undefined;
  const falta = document.querySelector('[data-falta]');
  iniciarCalendario(calendario, (escolhida) => {
    hora = escolhida;
    falta.textContent = '';
    resumir('quando', escolhida.quando);
    resumir('medico', escolhida.medico);
  }, () => {
    hora = undefined;
    resumir('quando', '');
    resumir('medico', calendario.parentElement.querySelector('[data-medicos] :checked')?.dataset.nome);
  });
  resumir('medico', calendario.parentElement.querySelector('[data-medicos] :checked')?.dataset.nome);
  const botao = document.querySelector('[data-reservar]');
  botao.addEventListener('click', () => comCarregamento(botao, async () => {
    if (!hora) {
      falta.textContent = falta.dataset.falta;
      calendario.querySelector('td > button:not([aria-disabled])')?.focus();
      return;
    }
    try {
      const reserva = await http('POST', 'marcacoes/reservar', { vaga_id: hora.vaga, primeiro: hora.primeiro || undefined });
      await irPara(`${location.pathname}?marcacao=${reserva.marcacao_id}`);
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      // Alguém ficou com a vaga, ou a semana já está ocupada: mostra como as coisas estão agora.
      if ([409, 422].includes(erro.estado)) notificar(erro.message, { tipo: 'error' });
      if (erro.estado === 409) hora?.actualizar();
    }
  }));
}

function iniciar() {
  clearInterval(relogio);
  const calendario = document.getElementById('calendario');
  if (calendario && 'periodos' in calendario.dataset) iniciarHoras(calendario);
  else if (calendario) iniciarCalendario(calendario);
  const escolhas = document.querySelector('[data-escolhas]');
  if (escolhas) iniciarEscolhas(escolhas);
  const reserva = document.querySelector('[data-reserva]');
  if (reserva) contar(reserva);
}

function contar(reserva) {
  const contador = reserva.querySelector('[data-contador]');
  // Pela hora a que acaba, e não por segundos contados: num telemóvel bloqueado os temporizadores param.
  const fim = Date.now() + Number(reserva.dataset.reserva) * 1000;
  const mostrar = () => {
    const faltam = Math.max(0, Math.round((fim - Date.now()) / 1000));
    contador.textContent = `${String(Math.floor(faltam / 60)).padStart(2, '0')}:${String(faltam % 60).padStart(2, '0')}`;
    if (faltam > 0) return;
    clearInterval(relogio);
    reserva.hidden = true;
    document.querySelector('[data-expirada]').hidden = false;
  };
  relogio = setInterval(mostrar, 1000);
  mostrar();
}

async function ordenarPorDistancia(botao, posto) {
  let aqui;
  try {
    ({ coords: aqui } = await new Promise((sim, nao) => {
      navigator.geolocation.getCurrentPosition(sim, nao, { timeout: 10_000, maximumAge: 300_000 });
    }));
  } catch {
    notificar(botao.dataset.erro, { tipo: 'warning' });
    return;
  }
  const rad = Math.PI / 180;
  const quilometros = ({ latitude, longitude }) => {
    if (!latitude || !longitude) return Infinity;
    const x = (longitude - aqui.longitude) * rad * Math.cos(((Number(latitude) + aqui.latitude) / 2) * rad);
    return Math.hypot(x, (latitude - aqui.latitude) * rad) * 6371;
  };
  const opcoes = posto.opcoes.map((o) => ({ ...o, km: quilometros(o) })).sort((a, b) => a.km - b.km);
  posto.definir(opcoes.map(({ km, grupo, ...o }) => ({ ...o, extra: Number.isFinite(km) ? botao.dataset.distancia.replace('{km}', km < 10 ? km.toFixed(1).replace('.', ',') : Math.round(km)) : '' })), posto.valor);
  posto.abrir();
}

document.addEventListener('click', (evento) => {
  const ligacao = evento.target.closest('#assistente a[data-passo]');
  if (ligacao && !evento.ctrlKey && !evento.metaKey && !evento.shiftKey) {
    evento.preventDefault();
    irPara(ligacao.href);
  }
});

window.addEventListener('popstate', () => irPara(location.href, false));

iniciar();
