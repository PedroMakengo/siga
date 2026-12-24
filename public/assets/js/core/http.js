import { notificar } from './ui.js';

const meta = (nome) => document.querySelector(`meta[name="${nome}"]`);

export class ErroApi extends Error {
  constructor(estado, erro) {
    super(erro.mensagem);
    this.estado = estado;
    this.codigo = erro.codigo;
    this.detalhes = erro.detalhes ?? {};
    this.campos = erro.campos ?? {};
  }
}

/**
 * Faz um pedido à API e devolve `data`. Em caso de erro lança ErroApi.
 *
 * 401 vai para o login, 419 renova o token e repete uma vez, 429 e 5xx mostram um aviso.
 * O 422 (campos) e o 409 (regra de negócio) ficam para quem chama, que sabe o que mostrar.
 *
 * @param {string} metodo GET, POST, PUT, DELETE
 * @param {string} caminho ex.: 'marcacoes/reservar'
 * @param {object} [dados] parâmetros do GET ou corpo JSON dos restantes
 * @param {{idempotencia?: string}} [opcoes] chave gerada uma vez por acção, com crypto.randomUUID()
 */
export async function http(metodo, caminho, dados, opcoes = {}) {
  let resposta = await enviar(metodo, caminho, dados, opcoes);
  if (resposta.status === 419 && await renovarCsrf()) {
    resposta = await enviar(metodo, caminho, dados, opcoes);
  }

  const conteudo = await resposta.json().catch(() => null);
  if (resposta.ok && conteudo?.ok) return conteudo.data;

  const erro = new ErroApi(resposta.status, conteudo?.erro ?? {
    codigo: 'RESPOSTA_INVALIDA',
    mensagem: 'O servidor não respondeu como esperado. Tente de novo daqui a pouco.',
  });
  if (erro.estado === 401) {
    const seguinte = encodeURIComponent(location.pathname + location.search);
    location.assign(`${meta('login-url').content}?next=${seguinte}`);
  } else if (![409, 422].includes(erro.estado)) {
    notificar(erro.message, { tipo: 'error' });
  }
  throw erro;
}

async function enviar(metodo, caminho, dados, { idempotencia }) {
  const url = new URL(`${meta('base-url').content}api/v1/${caminho}`, location.origin);
  const cabecalhos = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  const pedido = { method: metodo, headers: cabecalhos, credentials: 'same-origin' };

  if (metodo === 'GET') {
    for (const [chave, valor] of Object.entries(dados ?? {})) {
      if (valor !== null && valor !== undefined && valor !== '') url.searchParams.set(chave, valor);
    }
  } else {
    cabecalhos['Content-Type'] = 'application/json';
    cabecalhos['X-CSRF-Token'] = meta('csrf-token').content;
    if (idempotencia) cabecalhos['Idempotency-Key'] = idempotencia;
    pedido.body = JSON.stringify(dados ?? {});
  }

  try {
    return await fetch(url, pedido);
  } catch {
    const erro = new ErroApi(0, { codigo: 'SEM_LIGACAO', mensagem: 'Sem ligação. Verifique a internet e tente de novo.' });
    notificar(erro.message, { tipo: 'error' });
    throw erro;
  }
}

async function renovarCsrf() {
  const resposta = await fetch(meta('csrf-url').content, { headers: { Accept: 'application/json' } }).catch(() => null);
  const conteudo = await resposta?.json().catch(() => null);
  if (!conteudo?.ok) return false;
  meta('csrf-token').content = conteudo.data.token;
  return true;
}
