// Pergunta à API de tempos a tempos se algo mudou (SDD 04). Usa ETag: sem mudanças, o servidor responde 304.
const meta = (nome) => document.querySelector(`meta[name="${nome}"]`).content;

/**
 * @param {string} caminho relativo a /api/v1/
 * @param {(dados: any) => void} receber só é chamado quando os dados mudam
 * @param {{intervalo: number, escondida?: boolean, ligacao?: (ligado: boolean) => void}} opcoes `escondida`: continua a perguntar com a página escondida
 * @returns {{suspender: () => () => void}} para usar durante uma acção: o resultado dela é mais recente do que qualquer pergunta já feita
 */
export function sondar(caminho, receber, { intervalo, escondida = false, ligacao = () => {} }) {
  const url = `${meta('base-url')}api/v1/${caminho}`;
  let etiqueta = '';
  let falhas = 0;
  let volta = 0;
  let suspensas = 0;
  let temporizador;

  async function perguntar() {
    const minha = ++volta;
    let espera = intervalo;
    if (suspensas === 0 && (escondida || !document.hidden)) {
      try {
        const resposta = await fetch(url, {
          headers: { Accept: 'application/json', ...(etiqueta && { 'If-None-Match': etiqueta }) },
          credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(10000),
        });
        if (resposta.status === 401) {
          location.assign(`${meta('login-url')}?next=${encodeURIComponent(location.pathname + location.search)}`);
          return;
        }
        if (resposta.status !== 304) {
          const conteudo = await resposta.json();
          if (!resposta.ok || !conteudo.ok) throw new Error(`HTTP ${resposta.status}`);
          if (minha === volta) {
            etiqueta = resposta.headers.get('ETag') ?? '';
            receber(conteudo.data);
          }
        }
        falhas = 0;
        ligacao(true);
      } catch {
        // Espera cada vez mais, até meio minuto, para não sobrecarregar um servidor em dificuldades.
        falhas++;
        espera = Math.min(30000, intervalo * 2 ** Math.min(falhas, 4));
        if (falhas > 1) ligacao(false);
      }
    }
    if (minha === volta) temporizador = setTimeout(perguntar, espera);
  }

  function recomecar(atraso) {
    volta++; // as respostas que ainda vierem a caminho são ignoradas
    clearTimeout(temporizador);
    temporizador = setTimeout(perguntar, atraso);
  }

  document.addEventListener('visibilitychange', () => { if (!document.hidden) recomecar(0); });
  window.addEventListener('online', () => recomecar(0));
  recomecar(intervalo);

  return {
    suspender() {
      suspensas++;
      volta++;
      clearTimeout(temporizador);
      return () => { suspensas--; etiqueta = ''; recomecar(intervalo); };
    },
  };
}

/** Troca {nome} pelos valores. */
export const preencher = (texto, valores) => texto.replace(/\{(\w+)\}/g, (_, nome) => valores[nome] ?? '');
export const lerJson = (id) => JSON.parse(document.getElementById(id).textContent);
