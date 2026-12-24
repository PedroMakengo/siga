// Lista com pesquisa (components/escolha.php). O <select> continua a guardar o valor; só deixa de se ver.
const simplificar = (texto) => texto.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
const comRato = matchMedia('(pointer: fine)');

/**
 * @param {HTMLElement} campo o componente `escolha`
 * @param {(opcao: {valor: string, texto: string}) => void} aoMudar só quando a pessoa escolhe
 */
export function criarEscolha(campo, aoMudar) {
  const select = campo.querySelector('select');
  const botao = campo.querySelector('.escolha-botao');
  const visor = campo.querySelector('.escolha-valor');
  const painel = campo.querySelector('.escolha-painel');
  const entrada = painel.querySelector('input');
  const lista = painel.querySelector('ul');
  const semOpcoes = painel.querySelector('[data-sem]');
  let opcoes = [...select.options].filter((o) => o.value !== '').map((o) => ({ ...o.dataset, valor: o.value, texto: o.textContent }));
  let visiveis = [];
  let activa = -1;

  campo.hidden = false;
  select.hidden = true;
  botao.hidden = false;
  campo.querySelector('label').htmlFor = botao.id;

  const escolhida = () => opcoes.find((o) => o.valor === select.value);

  function mostrarValor() {
    const opcao = escolhida();
    const aCarregar = campo.getAttribute('aria-busy') === 'true';
    visor.replaceChildren(aCarregar ? campo.dataset.carregar : opcao?.texto ?? (opcoes.length ? campo.dataset.vazio : campo.dataset.espera || campo.dataset.vazio));
    if (opcao?.detalhe && !aCarregar) visor.append(elemento('small', opcao.detalhe));
    botao.toggleAttribute('data-escolhida', Boolean(opcao));
    botao.disabled = aCarregar || opcoes.length === 0;
  }

  function elemento(nome, texto) {
    const e = document.createElement(nome);
    e.textContent = texto;
    return e;
  }

  function filtrar() {
    const palavras = simplificar(entrada.value).split(/\s+/).filter(Boolean);
    visiveis = opcoes.filter((o) => {
      const texto = simplificar(`${o.texto} ${o.detalhe ?? ''} ${o.grupo ?? ''}`);
      return palavras.every((p) => texto.includes(p));
    });
    lista.replaceChildren();
    let grupo;
    visiveis.forEach((o, i) => {
      if (o.grupo && o.grupo !== grupo) {
        const cabeca = elemento('li', o.grupo);
        cabeca.setAttribute('role', 'presentation');
        lista.append(cabeca);
      }
      grupo = o.grupo;
      const item = document.createElement('li');
      item.id = `${lista.id}-${i}`;
      item.setAttribute('role', 'option');
      item.setAttribute('aria-selected', String(o.valor === select.value));
      item.dataset.indice = i;
      const texto = document.createElement('span');
      texto.append(elemento('strong', o.texto));
      if (o.detalhe) texto.append(elemento('small', o.detalhe));
      item.append(texto);
      const nota = [o.extra, o.nota].filter(Boolean).join('. ');
      if (nota) item.append(elemento('em', nota));
      lista.append(item);
    });
    semOpcoes.hidden = visiveis.length > 0;
    activar(Math.max(palavras.length ? 0 : visiveis.findIndex((o) => o.valor === select.value), visiveis.length ? 0 : -1));
  }

  function activar(indice) {
    activa = indice;
    for (const item of lista.querySelectorAll('[role="option"]')) item.toggleAttribute('data-activa', Number(item.dataset.indice) === indice);
    for (const alvo of [entrada, lista]) {
      if (indice < 0) alvo.removeAttribute('aria-activedescendant');
      else alvo.setAttribute('aria-activedescendant', `${lista.id}-${indice}`);
    }
    // Só a lista anda; a página fica onde está.
    const item = lista.querySelector('[data-activa]');
    if (!item) return;
    const [cima, baixo] = [item.offsetTop, item.offsetTop + item.offsetHeight];
    if (cima < lista.scrollTop) lista.scrollTop = cima - 40;
    else if (baixo > lista.scrollTop + lista.clientHeight) lista.scrollTop = baixo - lista.clientHeight;
  }

  function abrir() {
    if (botao.disabled) return;
    painel.hidden = false;
    botao.setAttribute('aria-expanded', 'true');
    entrada.value = '';
    filtrar();
    // Num telemóvel o teclado só abre se a pessoa quiser pesquisar.
    (comRato.matches ? entrada : lista).focus({ preventScroll: true });
    painel.scrollIntoView({ block: 'nearest' });
  }

  function fechar(comFoco) {
    if (painel.hidden) return;
    painel.hidden = true;
    botao.setAttribute('aria-expanded', 'false');
    if (comFoco) botao.focus();
  }

  function escolher(opcao) {
    const mudou = opcao.valor !== select.value;
    select.value = opcao.valor;
    mostrarValor();
    fechar(true);
    if (mudou) aoMudar(opcao);
  }

  botao.addEventListener('click', () => (painel.hidden ? abrir() : fechar(true)));
  botao.addEventListener('keydown', (evento) => {
    if (evento.key !== 'ArrowDown' && evento.key !== 'ArrowUp') return;
    evento.preventDefault();
    abrir();
  });
  entrada.addEventListener('input', filtrar);
  painel.addEventListener('keydown', (evento) => {
    const ultimo = visiveis.length - 1;
    const destino = { ArrowDown: activa >= ultimo ? 0 : activa + 1, ArrowUp: activa <= 0 ? ultimo : activa - 1 }[evento.key]
      ?? (evento.target === lista ? { Home: 0, End: ultimo }[evento.key] : undefined);
    if (destino !== undefined) {
      evento.preventDefault();
      if (visiveis.length) activar(destino);
    } else if (evento.key === 'Enter') {
      evento.preventDefault();
      if (visiveis[activa]) escolher(visiveis[activa]);
    } else if (evento.key === 'Escape') {
      evento.preventDefault();
      fechar(true);
    }
  });
  lista.addEventListener('click', (evento) => {
    const item = evento.target.closest('[role="option"]');
    if (item) escolher(visiveis[item.dataset.indice]);
  });
  lista.addEventListener('pointermove', (evento) => {
    const item = evento.target.closest('[role="option"]');
    if (item && Number(item.dataset.indice) !== activa) activar(Number(item.dataset.indice));
  });
  campo.addEventListener('focusout', (evento) => {
    if (evento.relatedTarget && !campo.contains(evento.relatedTarget)) fechar(false);
  });
  const fora = (evento) => {
    if (!campo.isConnected) document.removeEventListener('pointerdown', fora);
    else if (!campo.contains(evento.target)) fechar(false);
  };
  document.addEventListener('pointerdown', fora);

  mostrarValor();
  return {
    get opcoes() { return opcoes; },
    get valor() { return select.value; },
    get escolhida() { return escolhida(); },
    abrir,
    focar: () => botao.focus(),
    carregar(sim) {
      if (sim) campo.setAttribute('aria-busy', 'true');
      else campo.removeAttribute('aria-busy');
      mostrarValor();
    },
    definir(novas, valor = '') {
      opcoes = novas;
      select.replaceChildren(new Option(campo.dataset.vazio, ''), ...novas.map((o) => new Option(o.texto, o.valor)));
      select.value = novas.some((o) => o.valor === valor) ? valor : '';
      mostrarValor();
    },
  };
}
