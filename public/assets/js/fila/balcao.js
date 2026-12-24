// Ecrã do atendente. O estado vem todo do servidor: as acções e a sondagem devolvem o mesmo formato.
import { botaoObservacoes } from '../admin/observacoes.js';
import { http, ErroApi } from '../core/http.js';
import { lerJson, preencher, sondar } from '../core/sondagem.js';
import { comCarregamento, confirmar, limparErros, mostrarErros, notificar } from '../core/ui.js';

const pagina = document.getElementById('balcao');
const textos = lerJson('textos-balcao');
const maximo = Number(pagina.dataset.chamadas);
const el = (nome) => pagina.querySelector(`[data-${nome}]`);
const botao = (nome) => pagina.querySelector(`[data-accao="${nome}"]`);
const barra = el('barra').firstElementChild;
let estado;
let ocupado = false;
let naFila;
let desenhada; // a senha que está no ecrã, para só a animar quando muda

function desenhar(novo) {
  estado = novo;
  const { sessao, actual, fila } = novo;
  el('fechado').hidden = sessao !== null;
  el('aberto').hidden = sessao === null;
  if (!sessao) {
    naFila = undefined;
    return;
  }

  const pausa = sessao.estado === 'EM_PAUSA';
  const chamada = actual?.estado === 'CHAMADA';
  const atender = actual?.estado === 'EM_ATENDIMENTO';
  el('balcao').textContent = preencher(textos.balcao, { n: sessao.balcao });
  el('posto').textContent = sessao.posto;
  el('servicos').textContent = sessao.servicos.length === 0 ? textos.so_seus : preencher(textos.atende, { servicos: sessao.servicos.join(', ') });
  el('estado').textContent = pausa ? textos.em_pausa : textos.disponivel;
  el('estado').dataset.sinal = pausa ? '' : 'ligado';

  el('fase').textContent = chamada ? textos.chamar : atender ? textos.atender : pausa ? '' : textos.pronto;
  el('fase').dataset.fase = actual?.estado ?? '';
  const senha = el('senha');
  if (desenhada !== undefined && desenhada !== (actual?.id ?? null)) {
    senha.removeAttribute('data-nova');
    void senha.offsetWidth; // recomeça a animação
    senha.setAttribute('data-nova', '');
  }
  el('numero').hidden = !actual;
  el('numero').textContent = actual?.numero ?? '';
  const [proxima] = fila;
  el('nome').textContent = actual ? actual.nome ?? textos.sem_nome : pausa ? sessao.motivo ?? textos.em_pausa : proxima ? preencher(textos.seguir, proxima) : textos.vazia;
  el('detalhe').textContent = actual ? [actual.servico, comoVeio(actual), actual.prioritario && textos.prioritario].filter(Boolean).join(', ') : '';
  porObservacoes(actual);

  const feitas = el('chamadas-feitas');
  feitas.hidden = !chamada;
  if (chamada) {
    feitas.querySelectorAll('i').forEach((ponto, n) => ponto.toggleAttribute('data-feita', n < actual.chamadas));
    feitas.querySelector('span').textContent = preencher(textos.chamada, { n: actual.chamadas, maximo });
  }
  if (desenhada !== (actual?.id ?? null)) porDocumentos(el('documentos'), actual?.documentos ?? []);
  el('documentos').hidden = !atender || actual.documentos.length === 0;
  desenhada = actual?.id ?? null;

  const mostrar = {
    pausa: !actual && !pausa, retomar: pausa, fechar: !actual, chamar: !actual && !pausa,
    iniciar: chamada, rechamar: chamada, ausente: chamada, concluir: atender, incompleta: atender, transferir: actual && novo.transferir.length > 0,
  };
  for (const [nome, visivel] of Object.entries(mostrar)) botao(nome).hidden = !visivel;
  botao('chamar').disabled = fila.length === 0;
  // Só ao fim de três chamadas se pode dar a pessoa como ausente.
  const esgotadas = chamada && actual.chamadas >= maximo;
  botao('rechamar').disabled = esgotadas;
  botao('ausente').disabled = !esgotadas;
  botao('ausente').dataset.variant = esgotadas ? 'destructive' : 'outline';

  el('em-espera').textContent = novo.em_espera;
  el('hoje').textContent = [preencher(textos.hoje, { n: novo.hoje.atendidos }), novo.hoje.media !== null && preencher(textos.media, { n: novo.hoje.media })].filter(Boolean).join(', ');
  el('fila-vazia').hidden = fila.length > 0;
  el('fila').replaceChildren(...fila.map((s) => {
    const linha = document.getElementById('linha-fila').content.firstElementChild.cloneNode(true);
    linha.toggleAttribute('data-novo', naFila !== undefined && !naFila.has(s.id));
    linha.querySelector('[data-numero]').textContent = s.numero;
    linha.querySelector('[data-quem]').textContent = s.nome ?? textos.sem_nome;
    linha.querySelector('[data-prioritario]').hidden = !s.prioritario;
    linha.querySelector('[data-detalhe]').textContent = `${s.servico}, ${comoVeio(s)}`;
    linha.querySelector('[data-desde]').dataset.desde = s.emitida;
    return linha;
  }), ...(novo.em_espera > fila.length ? [Object.assign(document.createElement('li'), { className: 'fila-tempo', textContent: preencher(textos.mais, { n: novo.em_espera - fila.length }) })] : []));
  naFila = new Set(fila.map((s) => s.id));
  relogio();
}

const comoVeio = (s) => (s.hora ? preencher(textos.marcada, { hora: s.hora }) : textos[s.tipo]);

function porDocumentos(grupo, documentos, marcado = () => false) {
  grupo.querySelector('div').replaceChildren(...documentos.map((nome) => {
    const linha = document.createElement('label');
    const caixa = Object.assign(document.createElement('input'), { type: 'checkbox', className: 'input', value: nome, checked: marcado(nome) });
    linha.append(caixa, Object.assign(document.createElement('span'), { textContent: nome }));
    return linha;
  }));
}
const marcados = (grupo) => [...grupo.querySelectorAll('input:checked')].map((caixa) => caixa.value);

function relogio() {
  if (!estado?.sessao) return;
  const agora = Date.now() / 1000;
  const { actual, sessao } = estado;
  const atender = actual?.estado === 'EM_ATENDIMENTO';
  const pausa = sessao.estado === 'EM_PAUSA';
  const s = Math.max(0, Math.floor(agora - (actual ?? sessao).desde));
  const tempo = [...(s >= 3600 ? [Math.floor(s / 3600)] : []), Math.floor(s / 60) % 60, s % 60].map((n) => String(n).padStart(2, '0')).join(':');
  el('tempo').textContent = actual ? tempo : '';
  if (pausa) el('fase').textContent = preencher(textos.pausa_ha, { tempo });
  el('previsto').textContent = atender ? preencher(textos.previsto, { n: actual.duracao }) : '';
  el('barra').hidden = !atender;
  if (atender) {
    const parte = s / (actual.duracao * 60);
    barra.style.transform = `scaleX(${Math.min(1, parte)})`;
    el('barra').toggleAttribute('data-passou', parte > 1);
  }
  for (const espera of el('fila').querySelectorAll('[data-desde]')) {
    espera.textContent = preencher(textos.espera, { n: Math.max(0, Math.floor((agora - espera.dataset.desde) / 60)) });
  }
}
setInterval(relogio, 1000);

const sondagem = sondar('admin/balcao', desenhar, { intervalo: 5000, ligacao: (ligado) => { el('sem-ligacao').hidden = ligado; } });

/** Faz a acção e mostra o estado que ela devolve. Um 409 quer dizer que o ecrã estava desactualizado: vai buscar o novo. */
async function fazer(origem, caminho, dados = {}) {
  if (ocupado) return undefined;
  ocupado = true;
  const continuar = sondagem.suspender();
  try {
    return await comCarregamento(origem, async () => {
      const novo = await http('POST', caminho, dados);
      desenhar(novo);
      return novo;
    });
  } catch (erro) {
    if (!(erro instanceof ErroApi)) throw erro;
    if ([409, 422].includes(erro.estado)) {
      notificar(Object.values(erro.campos)[0]?.[0] ?? erro.message, { tipo: 'error' });
      await http('GET', 'admin/balcao').then(desenhar).catch(() => {});
    }
    return undefined;
  } finally {
    ocupado = false;
    if (estado) desenhar(estado); // repõe os botões que o carregamento desligou
    continuar();
  }
}

/** Abre um diálogo com um campo e devolve os valores, ou null se a pessoa desistiu. */
function perguntar(id, preparar = () => {}) {
  const dialogo = document.getElementById(id);
  const formulario = dialogo.querySelector('form');
  formulario.reset();
  preparar();
  dialogo.showModal();
  return new Promise((resolver) => {
    // O evento close pode chegar bem depois do clique: a confirmação vem do submit.
    const parar = new AbortController();
    const responder = (dados) => { parar.abort(); resolver(dados); };
    formulario.addEventListener('submit', () => responder(Object.fromEntries(new FormData(formulario))), { signal: parar.signal });
    dialogo.addEventListener('close', () => { if (!dialogo.open) responder(null); }, { signal: parar.signal });
  });
}

const accoes = {
  chamar: (b) => fazer(b, 'admin/balcao/chamar-proxima'),
  rechamar: (b) => fazer(b, `admin/senhas/${estado.actual.id}/rechamar`),
  iniciar: (b) => fazer(b, `admin/senhas/${estado.actual.id}/iniciar`),
  ausente: (b) => fazer(b, `admin/senhas/${estado.actual.id}/ausente`),
  concluir: (b) => fazer(b, `admin/senhas/${estado.actual.id}/terminar`, { resultado: 'CONCLUIDA' }),
  retomar: (b) => fazer(b, 'admin/balcao/pausa', { retomar: true }),
  fechar: (b) => fazer(b, 'admin/balcao/fechar'),
  async pausa(b) {
    const dados = await perguntar('dialogo-pausa');
    if (dados) await fazer(b, 'admin/balcao/pausa', dados);
  },
  async incompleta(b) {
    const { id } = estado.actual;
    // Se já conferiu alguns, os outros são os que faltam.
    const conferidos = marcados(el('documentos'));
    const emFalta = document.querySelector('[data-em-falta]');
    emFalta.hidden = estado.actual.documentos.length === 0;
    const dados = await perguntar('dialogo-incompleta', () => porDocumentos(emFalta, estado.actual.documentos, (nome) => conferidos.length > 0 && !conferidos.includes(nome)));
    if (dados) await fazer(b, `admin/senhas/${id}/terminar`, { resultado: 'INCOMPLETA', obs: [marcados(emFalta).join(', '), dados.obs.trim()].filter(Boolean).join('. ').slice(0, 500) });
  },
  async transferir(b) {
    const { id } = estado.actual;
    document.getElementById('campo-servico_id').replaceChildren(...estado.transferir.map((s) => new Option(s.nome, s.id)));
    const dados = await perguntar('dialogo-transferir');
    const novo = dados && await fazer(b, `admin/senhas/${id}/transferir`, dados);
    if (!novo) return;
    const dialogo = document.getElementById('dialogo-transferida');
    dialogo.querySelector('[data-senha-nova]').textContent = novo.senha_nova;
    dialogo.showModal();
  },
};

pagina.addEventListener('click', (evento) => {
  const alvo = evento.target.closest('[data-accao]');
  if (alvo) accoes[alvo.dataset.accao](alvo);
});

const teclas = { ' ': 'chamar', i: 'iniciar', r: 'rechamar', f: 'concluir' };
document.addEventListener('keydown', (evento) => {
  const nome = teclas[evento.key.toLowerCase()];
  if (!nome || !estado?.sessao || evento.repeat || evento.ctrlKey || evento.altKey || evento.metaKey) return;
  if (document.querySelector('dialog[open]') || evento.target.closest('input:not([type="checkbox"]), select, textarea, [contenteditable]')) return;
  // Com o foco num botão ou numa ligação, o espaço é desse elemento.
  if (evento.key === ' ' && evento.target.closest('button, a, input')) return;
  const b = botao(nome);
  if (b.hidden || b.disabled) return;
  evento.preventDefault();
  accoes[nome](b);
});

/** Numa clínica, o texto só aparece a pedido. Depois de aberto fica à vista até à senha seguinte. */
function porObservacoes(actual) {
  const nota = el('observacoes');
  const de = String(actual?.observacoes_de ?? '');
  if (de && nota.dataset.de === de) return;
  nota.dataset.de = de;
  nota.replaceChildren(de ? botaoObservacoes(de, textos.ver_observacoes) : actual?.observacoes ?? '');
}

const formAbrir = document.getElementById('form-abrir');
// Quase sempre é o balcão de ontem; se só houver um, é esse.
const opcoes = [...(formAbrir?.querySelectorAll('[name="balcao_id"]') ?? [])];
const habitual = opcoes.find((o) => o.value === localStorage.getItem('siga-balcao')) ?? (opcoes.length === 1 ? opcoes[0] : undefined);
if (habitual) habitual.checked = true;
formAbrir?.addEventListener('submit', async (evento) => {
  evento.preventDefault();
  limparErros(formAbrir);
  const origem = formAbrir.querySelector('[type="submit"]');
  const abrir = (substituir) => comCarregamento(origem, async () => {
    const escolhido = new FormData(formAbrir).get('balcao_id') ?? '';
    desenhar(await http('POST', 'admin/balcao/abrir', { balcao_id: escolhido, substituir }));
    localStorage.setItem('siga-balcao', escolhido);
    return true;
  });
  const continuar = sondagem.suspender();
  try {
    await abrir(false);
  } catch (erro) {
    if (!(erro instanceof ErroApi)) throw erro;
    if (erro.detalhes.pode_substituir) {
      document.querySelector('#dialogo-substituir-texto').textContent = erro.message;
      if (await confirmar('dialogo-substituir')) await abrir(true).catch((e) => { if (e.estado === 409) notificar(e.message, { tipo: 'error' }); });
    } else {
      mostrarErros(formAbrir, Object.keys(erro.campos).length ? erro.campos : { balcao_id: [erro.message] });
    }
  } finally {
    continuar();
  }
});

desenhar(lerJson('estado-balcao'));
