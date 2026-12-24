// Recepção: ler o código, confirmar os dados e emitir a senha; e a fila ao vivo, com os pedidos de prioridade.
// O leitor de QR escreve no campo e carrega em Enter.
import { botaoObservacoes } from '../admin/observacoes.js';
import { http, ErroApi } from '../core/http.js';
import { lerJson, preencher, sondar } from '../core/sondagem.js';
import { comCarregamento, limparErros, mostrarErros, notificar } from '../core/ui.js';
import { imprimirTalao, preencherTalao } from './talao.js';

const pagina = document.getElementById('recepcao');
document.querySelector('[data-escolher-posto]')?.addEventListener('change', (evento) => evento.currentTarget.submit());

if (pagina) {
  const textos = lerJson('textos-fila');
  const posto = pagina.dataset.posto;
  const formCodigo = document.getElementById('form-codigo');
  const formCheckin = document.getElementById('form-checkin');
  const formPresencial = document.getElementById('form-presencial');
  const cartao = document.getElementById('marcacao');
  const dialogo = document.getElementById('senha-emitida');
  const talao = document.getElementById('talao');
  const filtro = pagina.querySelector('[name="filtro"]');
  const pedidos = pagina.querySelector('[data-pedidos]');
  const vazia = pagina.querySelector('[data-vazia]');
  const sinal = document.querySelector('[data-sinal]');
  let estado = lerJson('estado-recepcao');
  let vista = 'espera';
  let vistas = new Set(estado.espera.map((s) => s.id));
  let actual;

  // ---- A fila ao vivo

  const sondagem = sondar(`admin/recepcao/estado?posto_id=${posto}`, (novo) => { estado = novo; desenhar(); }, {
    intervalo: 5000,
    ligacao: (ligado) => { pagina.querySelector('[data-sem-ligacao]').hidden = ligado; },
  });

  async function actualizar() {
    const retomar = sondagem.suspender();
    try {
      estado = await http('GET', 'admin/recepcao/estado', { posto_id: posto });
      desenhar();
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
    } finally {
      retomar();
    }
  }

  const semAcentos = (texto) => texto.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
  const passaFiltro = (...partes) => {
    const procura = semAcentos(filtro.value.trim());
    return procura === '' || semAcentos(partes.filter(Boolean).join(' ')).includes(procura);
  };
  function linha(modelo, valores) {
    const li = document.getElementById(modelo).content.firstElementChild.cloneNode(true);
    for (const [nome, valor] of Object.entries(valores)) li.querySelector(`[data-${nome}]`).textContent = valor;
    return li;
  }
  function comNome(botao, texto) {
    botao.setAttribute('aria-label', texto);
    botao.title = texto;
    return botao;
  }

  function desenhar() {
    const foco = document.activeElement?.closest?.('[data-chave]');
    const focado = foco && [foco.closest('[data-lista], [data-pedidos]'), foco.dataset.chave, [...foco.querySelectorAll('button')].indexOf(document.activeElement)];

    const aPedir = estado.espera.filter((s) => s.pede_prioridade && !s.prioritario);
    pedidos.hidden = aPedir.length === 0;
    pedidos.querySelector('ul').replaceChildren(...aPedir.map((s) => {
      const li = linha('linha-pedido', { numero: s.numero, quem: [s.nome, s.servico].filter(Boolean).join(', ') });
      li.dataset.chave = s.id;
      li.querySelector('[data-dar]').addEventListener('click', (e) => mudarPrioridade(e.currentTarget, s, true));
      li.querySelector('[data-recusar]').addEventListener('click', (e) => mudarPrioridade(e.currentTarget, s, false));
      return li;
    }));

    const espera = estado.espera.filter((s) => passaFiltro(s.numero, s.nome, s.servico)).map((s) => {
      const li = linha('linha-espera', { numero: s.numero, quem: s.nome ?? textos.sem_nome, detalhe: `${s.servico}, ${s.hora ? preencher(textos.marcada, { hora: s.hora }) : textos.presencial}` });
      li.dataset.chave = s.id;
      li.toggleAttribute('data-novo', !vistas.has(s.id));
      li.querySelector('[data-tempo]').dataset.desde = s.desde;
      li.querySelector('[data-prioritario]').hidden = !s.prioritario;
      const estrela = comNome(li.querySelector('[data-prioridade]'), preencher(s.prioritario ? textos.tirar : textos.dar, s));
      estrela.setAttribute('aria-pressed', String(s.prioritario));
      estrela.addEventListener('click', () => mudarPrioridade(estrela, s, !s.prioritario));
      const ver = comNome(li.querySelector('[data-talao-de]'), preencher(textos.talao, s));
      ver.addEventListener('click', () => comCarregamento(ver, async () => {
        try { emitida(await http('GET', `admin/senhas/${s.id}/talao`)); } catch (erro) { if (!(erro instanceof ErroApi)) throw erro; }
      }));
      return li;
    });
    vistas = new Set(estado.espera.map((s) => s.id));

    const chegadas = estado.chegadas.filter((m) => passaFiltro(m.nome, m.codigo, m.servico, m.hora)).map((m) => {
      const li = linha('linha-chegada', { numero: m.hora, quem: m.nome, detalhe: `${m.servico}, ${m.documento}` });
      li.dataset.chave = m.codigo;
      li.querySelector('[data-falta]').hidden = !m.faltou;
      comNome(li.querySelector('[data-chegou]'), preencher(textos.chegou, m)).addEventListener('click', () => {
        formCodigo.elements.codigo.value = m.codigo;
        formCodigo.requestSubmit();
      });
      return li;
    });

    for (const [nome, linhas] of Object.entries({ espera, chegadas })) {
      const lista = pagina.querySelector(`[data-lista="${nome}"]`);
      lista.replaceChildren(...linhas);
      lista.hidden = vista !== nome;
      const botao = pagina.querySelector(`[data-ver="${nome}"]`);
      botao.querySelector('[data-n]').textContent = estado[nome].length;
      botao.setAttribute('aria-pressed', String(vista === nome));
    }
    const visiveis = vista === 'espera' ? espera : chegadas;
    vazia.hidden = visiveis.length > 0;
    vazia.textContent = estado[vista].length > 0 ? textos.sem_resultados : textos[`vazia_${vista}`];

    sinal.hidden = estado.aparelho === null;
    sinal.dataset.sinal = estado.aparelho ?? '';
    const texto = estado.aparelho === 'ligado' ? sinal.dataset.ligado : sinal.dataset.semSinal;
    if (sinal.textContent !== texto) sinal.textContent = texto;

    for (const s of formPresencial ? estado.servicos : []) {
      const opcao = formPresencial.querySelector(`option[value="${s.id}"]`);
      if (!opcao) continue;
      opcao.textContent = `${s.nome}, ${s.restantes === 0 ? textos.esgotado : preencher(textos.restam, { n: s.restantes })}`;
      opcao.disabled = s.restantes === 0;
    }
    contar();
    // Redesenhar a lista não pode tirar o cursor a quem anda com o teclado.
    if (focado) focado[0]?.querySelector(`[data-chave="${CSS.escape(focado[1])}"]`)?.querySelectorAll('button')[focado[2]]?.focus();
  }

  function contar() {
    for (const tempo of pagina.querySelectorAll('[data-desde]')) tempo.textContent = preencher(textos.ha, { n: Math.max(0, Math.floor((Date.now() / 1000 - tempo.dataset.desde) / 60)) });
  }
  setInterval(contar, 20000);

  function mudarPrioridade(botao, s, prioritario) {
    comCarregamento(botao, async () => {
      try {
        await http('POST', `admin/senhas/${s.id}/prioridade`, { prioritario });
      } catch (erro) {
        if (!(erro instanceof ErroApi)) throw erro;
        if (erro.estado === 409) notificar(erro.message, { tipo: 'warning' });
      }
      await actualizar();
    });
  }

  for (const botao of pagina.querySelectorAll('[data-ver]')) {
    botao.addEventListener('click', () => { vista = botao.dataset.ver; desenhar(); });
  }
  filtro.addEventListener('input', desenhar);
  desenhar();

  // ---- Dar a senha

  const enviar = (formulario, accao) => comCarregamento(formulario.querySelector('[type="submit"]'), async () => {
    limparErros(formulario);
    const mensagem = formulario.querySelector('[data-mensagem]');
    if (mensagem) mensagem.textContent = '';
    try {
      await accao();
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      if (Object.keys(erro.campos).length) mostrarErros(formulario, erro.campos);
      else if (mensagem) mensagem.textContent = erro.message;
      else if (erro.estado === 409) cartao.querySelector('[data-mensagem-situacao]').textContent = erro.message;
    }
  });

  formCodigo.addEventListener('submit', (evento) => {
    evento.preventDefault();
    cartao.hidden = true;
    enviar(formCodigo, async () => {
      const codigo = formCodigo.elements.codigo.value;
      actual = { ...await http('POST', 'admin/checkin/consultar', { codigo, posto_id: posto }), lido: codigo };
      mostrar(actual);
    });
  });
  // Escape larga a marcação e volta ao campo, pronto para a pessoa seguinte.
  cartao.addEventListener('keydown', (evento) => { if (evento.key === 'Escape') recomecar(); });

  function recomecar() {
    cartao.hidden = true;
    formCodigo.elements.codigo.value = '';
    formCodigo.elements.codigo.focus();
  }

  function mostrar(m) {
    cartao.querySelector('[data-mensagem-situacao]').textContent = m.mensagem;
    const linhas = [['nome', m.nome], ['responsavel', m.responsavel], ['documento', m.documento], ['servico', m.servico], ['quando', `${m.data.split('-').reverse().join('/')}, ${m.hora}`], ['codigo', m.codigo], ['observacoes', m.observacoes ?? (m.observacoes_de && botaoObservacoes(m.observacoes_de, textos.ver_observacoes))]];
    cartao.querySelector('[data-dados]').replaceChildren(...linhas.filter(([, valor]) => valor).flatMap(([chave, valor]) => {
      const dt = document.createElement('dt');
      dt.textContent = textos[chave];
      const dd = document.createElement('dd');
      dd.append(valor);
      return [dt, dd];
    }));
    formCheckin.reset();
    formCheckin.hidden = m.accao === null;
    formCheckin.querySelector('label').hidden = !['checkin', 'forcar'].includes(m.accao);
    cartao.hidden = false;
    if (m.accao) {
      const botao = formCheckin.querySelector('button');
      botao.textContent = textos[m.accao];
      botao.focus(); // Enter outra vez emite a senha
    } else {
      formCodigo.elements.codigo.select();
    }
  }

  formCheckin.addEventListener('submit', (evento) => {
    evento.preventDefault();
    enviar(formCheckin, async () => {
      const dados = { codigo: actual.lido, posto_id: posto, prioritario: formCheckin.elements.prioritario.checked, forcar: actual.accao === 'forcar' };
      emitida(await http('POST', actual.accao === 'atrasada' ? 'admin/senhas/walkin' : 'admin/checkin', dados));
      cartao.hidden = true;
      actualizar();
    });
  });

  formPresencial?.addEventListener('submit', (evento) => {
    evento.preventDefault();
    enviar(formPresencial, async () => {
      try {
        emitida(await http('POST', 'admin/senhas/walkin', { ...Object.fromEntries(new FormData(formPresencial)), posto_id: posto }));
        formPresencial.reset();
      } finally {
        actualizar();
      }
    });
  });

  function emitida(s) {
    preencherTalao(talao, s);
    dialogo.showModal();
    dialogo.querySelector('[data-imprimir]').focus();
  }

  dialogo.querySelector('[data-imprimir]').addEventListener('click', async () => {
    await imprimirTalao(talao);
    dialogo.close();
  });
  dialogo.addEventListener('close', recomecar);

  // Veio da agenda com a marcação escolhida: mostra-a logo. Ao recarregar já não a repete.
  if (formCodigo.elements.codigo.value) {
    history.replaceState(null, '', `${location.pathname}?posto_id=${posto}`);
    formCodigo.requestSubmit();
  }
}
