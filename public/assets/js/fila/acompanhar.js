// Acompanhar a senha no telemóvel
import { lerJson, preencher, sondar } from '../core/sondagem.js';

const pagina = document.getElementById('acompanhar');
const textos = lerJson('textos-senha');
const el = (nome) => pagina.querySelector(`[data-${nome}]`);
let anterior;

function desenhar(s) {
  for (const nome of ['numero', 'servico', 'posto']) if (el(nome)) el(nome).textContent = s[nome];
  let situacao = textos[s.estado];
  let detalhe = '';
  if (s.estado === 'EM_ESPERA') {
    situacao = s.a_frente === 0 ? textos.proxima : s.a_frente === 1 ? textos.falta_uma : preencher(situacao, { n: s.a_frente });
    detalhe = s.minutos ? preencher(textos.minutos, { n: s.minutos }) : textos.espere;
  } else if (s.estado === 'CHAMADA') {
    detalhe = preencher(textos.balcao, { n: s.balcao });
    if (anterior && anterior !== 'CHAMADA') navigator.vibrate?.([300, 150, 300]);
  }
  el('situacao').textContent = situacao;
  el('detalhe').textContent = detalhe;
  document.title = `${s.numero}: ${situacao}`;
  anterior = s.estado;
}

desenhar(lerJson('estado-senha'));
sondar(`fila/${pagina.dataset.token}`, desenhar, { intervalo: 10000, ligacao: (ligado) => { el('sem-ligacao').hidden = ligado; } });
