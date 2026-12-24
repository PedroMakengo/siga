// Início do gestor: pergunta à API se os números mudaram e, se sim, troca essa parte pela que o servidor desenha.
import '../core/graficos.js';
import { sondar } from '../core/sondagem.js';

const hoje = document.getElementById('hoje');
const sinal = document.getElementById('hoje-sinal');
const numeros = (onde) => new Map([...onde.querySelectorAll('[data-numero]')].map((n) => [n.dataset.numero, n.textContent]));
const focaveis = () => [...hoje.querySelectorAll('a, summary, [tabindex]')];

document.querySelector('form[data-posto]')?.addEventListener('change', (evento) => evento.currentTarget.requestSubmit());

async function actualizar() {
  const resposta = await fetch(location.href, { credentials: 'same-origin', cache: 'no-store' });
  const novo = new DOMParser().parseFromString(await resposta.text(), 'text/html').getElementById('hoje');
  if (!resposta.ok || !novo) return;
  // A tabela aberta, a posição nas listas e o foco do teclado ficam como estavam.
  const antes = numeros(hoje);
  const abertas = [...hoje.querySelectorAll('details')].map((d) => d.open);
  const posicoes = [...hoje.querySelectorAll('.inicio-lista')].map((l) => l.scrollTop);
  const foco = focaveis().indexOf(document.activeElement);
  hoje.replaceChildren(...novo.childNodes);
  hoje.querySelectorAll('details').forEach((d, i) => { d.open = abertas[i] ?? false; });
  hoje.querySelectorAll('.inicio-lista').forEach((l, i) => { l.scrollTop = posicoes[i] ?? 0; });
  if (foco >= 0) focaveis()[foco]?.focus({ preventScroll: true });
  for (const n of hoje.querySelectorAll('[data-numero]')) n.toggleAttribute('data-mudou', antes.get(n.dataset.numero) !== n.textContent);
}

const posto = hoje.dataset.posto;
sondar(`admin/metricas/tempo-real${posto ? `?posto_id=${posto}` : ''}`, () => { actualizar().catch(() => {}); }, {
  intervalo: 30000,
  ligacao: (ligado) => {
    const texto = ligado ? sinal.dataset.ligado : sinal.dataset.desligado;
    sinal.dataset.sinal = ligado ? 'ligado' : '';
    if (sinal.textContent !== texto) sinal.textContent = texto;
  },
});
