// O talão da senha: preencher e imprimir. Serve a recepção e o aparelho de senhas.
import { preencher } from '../core/sondagem.js';

export function preencherTalao(talao, s) {
  for (const campo of talao.querySelectorAll('[data-talao]')) campo.textContent = s[campo.dataset.talao];
  talao.querySelector('[data-prioritario]').hidden = !s.prioritario;
  talao.querySelector('[data-pede-prioridade]').hidden = !s.pede_prioridade;
  talao.querySelector('[data-lugar]').textContent = lugar(talao, s);
  talao.querySelector('img').src = s.qr;
}

/** "Pessoas à frente: 3. Cerca de 20 min." */
export function lugar(talao, s) {
  const { primeira, n, nTempo } = talao.querySelector('[data-lugar]').dataset;
  return s.a_frente === 0 ? primeira : preencher(s.minutos === null ? n : nTempo, { n: s.a_frente, minutos: s.minutos });
}

export async function imprimirTalao(talao) {
  await talao.querySelector('img').decode().catch(() => {});
  // Uma cópia directamente no <body>, porque o resto da página não é impresso.
  const copia = talao.cloneNode(true);
  copia.id = '';
  copia.classList.add('talao-impresso');
  document.body.append(copia);
  document.body.classList.add('a-imprimir-talao');
  window.print();
  document.body.classList.remove('a-imprimir-talao');
  copia.remove();
}
