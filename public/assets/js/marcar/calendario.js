// Calendário de dias disponíveis e grelha de horas (SDD 07 §7.4, passo 3)
import { http, ErroApi } from '../core/http.js';
import { comCarregamento, confirmar, notificar } from '../core/ui.js';

/**
 * @param {HTMLElement} seccao o componente `calendario`
 * @param {(hora: {vaga: string, quando: string, medico: string, primeiro: boolean, actualizar: () => void}) => void} [aoEscolher] recebe a hora escolhida. Sem ela, é um reagendamento
 * @param {() => void} [aoLimpar] no assistente: mudou o dia, a hora deixou de estar escolhida
 */
export function iniciarCalendario(seccao, aoEscolher, aoLimpar) {
  const textos = JSON.parse(seccao.querySelector('[data-textos]').textContent);
  const { posto: posto_id, servico: servico_id, reagendar, base, utente } = seccao.dataset;
  const periodos = 'periodos' in seccao.dataset;
  // No backoffice, a marcação a reagendar diz qual é o posto, o serviço e o utente.
  const consulta = base ? `${base}/${reagendar ?? 'nova'}` : 'disponibilidade';
  const tabela = seccao.querySelector('table');
  const titulo = seccao.querySelector('[data-titulo]');
  const motivo = seccao.querySelector('[data-motivo]');
  const horas = seccao.querySelector('[data-horas]');
  const [anterior, seguinte] = seccao.querySelectorAll('[data-mes]');

  const texto = (chave, variaveis = {}) => textos[chave].replace(/\{(\w+)\}/g, (_, v) => variaveis[v] ?? '');
  // As datas AAAA-MM-DD são lidas em UTC, para o fuso do aparelho não as mudar de dia.
  const formatar = (data, opcoes) => new Intl.DateTimeFormat('pt-PT', { timeZone: 'UTC', ...opcoes }).format(new Date(data));
  const porExtenso = (data) => formatar(data, { weekday: 'long', day: 'numeric', month: 'long' });

  // Com que médico: o que está marcado na lista antes do calendário ou, num reagendamento feito pelo utente, sempre o mesmo.
  const medicos = seccao.parentElement.querySelector('[data-medicos]');
  const medico = () => seccao.dataset.medico ?? (medicos?.querySelector(':checked')?.value || undefined);

  const url = new URL(location.href);
  let data = /^\d{4}-\d{2}-\d{2}$/.test(url.searchParams.get('data') ?? '') ? url.searchParams.get('data') : null;
  let hora = periodos ? url.searchParams.get('hora') : null;
  const hoje = new Date();
  let mes = data?.slice(0, 7) ?? `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}`;
  let pedido = 0; // só a resposta ao último pedido é mostrada

  function mesVizinho(passo) {
    const [ano, m] = mes.split('-').map(Number);
    return new Date(Date.UTC(ano, m - 1 + passo, 1)).toISOString().slice(0, 7);
  }

  function explicacao(dia) {
    if (dia.estado === 'fechado' && dia.motivo) return `${texto('fechado')}: ${dia.motivo}`;
    if (dia.estado === 'limite_semanal') {
      return texto('limite_semanal', { data: formatar(dia.conflito.data, { weekday: 'short', day: '2-digit', month: '2-digit' }), hora: dia.conflito.hora });
    }
    return texto(dia.estado);
  }

  async function mostrarMes(procurar = false) {
    const numero = ++pedido;
    tabela.setAttribute('aria-busy', 'true');
    let resposta;
    try {
      resposta = await http('GET', `${consulta}/dias`, { posto_id, servico_id, mes, utente, marcacao_id: reagendar, medico_id: medico() });
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      if (numero === pedido) motivo.textContent = texto('erro');
      return;
    }
    if (numero !== pedido) return;

    const livres = resposta.dias.some((dia) => dia.estado === 'disponivel');
    // Ao abrir no fim do mês, passa logo para o mês seguinte se este já não tiver dias livres.
    if (procurar && !livres && mes < resposta.ultimo.slice(0, 7)) {
      mes = mesVizinho(1);
      await mostrarMes(false);
      return;
    }

    titulo.textContent = formatar(`${mes}-01`, { month: 'long', year: 'numeric' });
    anterior.disabled = mes <= resposta.primeiro.slice(0, 7);
    seguinte.disabled = mes >= resposta.ultimo.slice(0, 7);
    motivo.textContent = livres ? '' : texto('sem_dias');

    const corpo = tabela.tBodies[0];
    corpo.replaceChildren();
    let linha = corpo.insertRow();
    const primeiro = (new Date(resposta.dias[0].data).getUTCDay() + 6) % 7;
    for (let i = 0; i < primeiro; i += 1) linha.insertCell();
    for (const dia of resposta.dias) {
      if (linha.cells.length === 7) linha = corpo.insertRow();
      const botao = document.createElement('button');
      botao.type = 'button';
      botao.textContent = Number(dia.data.slice(8));
      botao.dataset.data = dia.data;
      botao.dataset.estado = dia.estado;
      botao.title = explicacao(dia);
      botao.setAttribute('aria-label', `${porExtenso(dia.data)}: ${explicacao(dia)}`);
      // Continua a receber foco e cliques, para se poder saber porque não está disponível.
      if (dia.estado !== 'disponivel') botao.setAttribute('aria-disabled', 'true');
      linha.insertCell().append(botao);
    }
    tabela.setAttribute('aria-busy', 'false');

    const escolhido = data && corpo.querySelector(`[data-data="${data}"]`);
    if (escolhido) escolher(escolhido);
  }

  function escolher(botao) {
    tabela.querySelector('[aria-pressed="true"]')?.removeAttribute('aria-pressed');
    if (data !== botao.dataset.data) hora = null;
    data = botao.dataset.data;
    aoLimpar?.();
    if (botao.dataset.estado !== 'disponivel') {
      motivo.textContent = `${porExtenso(data)}: ${botao.title}`;
      horas.replaceChildren(paragrafo(texto('escolha')));
      return;
    }
    motivo.textContent = '';
    botao.setAttribute('aria-pressed', 'true');
    guardarNoEndereco();
    mostrarHoras();
  }

  /** Ao recarregar a página, o dia e a hora mantêm-se. */
  function guardarNoEndereco() {
    url.searchParams.set('data', data);
    if (hora) url.searchParams.set('hora', hora);
    else url.searchParams.delete('hora');
    history.replaceState(null, '', url);
  }

  async function mostrarHoras() {
    const dia = data;
    const quem = medico();
    horas.setAttribute('aria-busy', 'true');
    let lista;
    try {
      ({ horas: lista } = await http('GET', `${consulta}/horas`, { posto_id, servico_id, utente, data: dia, medico_id: quem }));
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      if (dia === data) horas.replaceChildren(paragrafo(texto('erro')));
      return;
    } finally {
      horas.removeAttribute('aria-busy');
    }
    if (dia !== data || quem !== medico()) return;

    const cabecalho = document.createElement(titulo.tagName);
    cabecalho.className = 'calendario-dia';
    cabecalho.textContent = porExtenso(dia);
    horas.replaceChildren(cabecalho);
    if (!lista.some((h) => h.livres > 0)) horas.append(paragrafo(texto('sem_horas')));
    for (const [periodo, filtro] of [['manha', (h) => h.hora < '12:00'], ['tarde', (h) => h.hora >= '12:00']]) {
      const doPeriodo = lista.filter(filtro);
      if (doPeriodo.length === 0) continue;
      const nomePeriodo = document.createElement(titulo.tagName === 'H2' ? 'h3' : 'h4');
      nomePeriodo.className = 'calendario-periodo';
      nomePeriodo.textContent = texto(periodo);
      const grelha = document.createElement('div');
      grelha.className = 'grelha-horas';
      for (const { vaga_id: vaga, hora: inicio, fim, livres, medico: nome } of doPeriodo) {
        const botao = document.createElement('button');
        botao.type = 'button';
        botao.className = 'btn';
        botao.dataset.variant = 'outline';
        botao.dataset.vaga = vaga;
        botao.dataset.hora = inicio;
        botao.textContent = periodos ? `${inicio} – ${fim}` : inicio;
        botao.disabled = livres === 0;
        // Cada médico só tem um lugar por hora: em vez de "Última", diz quem é, se a pessoa não o escolheu.
        if (nome) botao.dataset.medico = nome;
        if (nome && livres > 0) {
          if (!quem) botao.append(Object.assign(document.createElement('small'), { textContent: nome }));
        } else if (livres <= 3) {
          const aviso = document.createElement('small');
          aviso.textContent = texto(['cheio', 'ultima'][livres] ?? 'ultimas', { n: livres });
          botao.append(aviso);
        }
        grelha.append(botao);
      }
      horas.append(nomePeriodo, grelha);
    }
    const guardada = hora && horas.querySelector(`[data-hora="${CSS.escape(hora)}"]:enabled`);
    if (guardada) marcarHora(guardada);
    else if (periodos && horas.getBoundingClientRect().top > innerHeight * 0.75) horas.scrollIntoView({ block: 'center' });
  }

  function marcarHora(botao) {
    horas.querySelector('[aria-pressed="true"]')?.removeAttribute('aria-pressed');
    botao.setAttribute('aria-pressed', 'true');
    hora = botao.dataset.hora;
    guardarNoEndereco();
    entregar(botao);
  }

  function entregar(botao) {
    aoEscolher({ vaga: botao.dataset.vaga, quando: `${porExtenso(data)}, ${botao.firstChild.textContent}`, medico: botao.dataset.medico ?? '', primeiro: Boolean(medicos) && !medico(), actualizar: () => mostrarMes() });
  }

  /** Entrega a hora a quem a pediu ou, ao reagendar, muda a marcação. */
  async function escolherHora(botao) {
    const dia = data;
    if (aoEscolher) {
      entregar(botao);
      return;
    }
    try {
      const dialogo = document.getElementById('confirmar-reagendar');
      dialogo.querySelector('header p').textContent = texto('reagendar', { data: porExtenso(dia), hora: botao.dataset.hora })
        + (botao.dataset.medico ? ` ${texto('medico', { nome: botao.dataset.medico })}` : '');
      if (!(await confirmar('confirmar-reagendar'))) return;
      location.assign((await http('POST', `${base ?? 'marcacoes'}/${reagendar}/reagendar`, { vaga_id: botao.dataset.vaga })).seguinte);
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      // Alguém ficou com a vaga, ou a semana já está ocupada: mostra como as coisas estão agora.
      if ([409, 422].includes(erro.estado)) notificar(erro.message, { tipo: 'error' });
      if (erro.estado === 409) mostrarMes();
    }
  }

  function paragrafo(conteudo) {
    const p = document.createElement('p');
    p.textContent = conteudo;
    return p;
  }

  seccao.addEventListener('click', (evento) => {
    const botao = evento.target.closest('button');
    if (!botao) return;
    if (botao.dataset.mes) {
      mes = mesVizinho(Number(botao.dataset.mes));
      mostrarMes();
    } else if (botao.dataset.data) {
      escolher(botao);
    } else if (botao.dataset.vaga && periodos) {
      marcarHora(botao);
    } else if (botao.dataset.vaga) {
      comCarregamento(botao, () => escolherHora(botao));
    }
  });

  medicos?.addEventListener('change', () => {
    hora = null;
    if (medico()) url.searchParams.set('medico', medico());
    else url.searchParams.delete('medico');
    url.searchParams.delete('hora');
    history.replaceState(null, '', url);
    aoLimpar?.();
    horas.replaceChildren(paragrafo(texto('escolha')));
    mostrarMes();
  });

  mostrarMes(data === null);
}
