// Teste de carga do calendário (SDD 13): 500 pessoas, com 3 a 9 s de leitura entre pedidos. Meta: p95 abaixo de 300 ms.
//
//   node tests/carga/correr.mjs https://staging.exemplo.ao chaves.json [postos=1,2,3] [servicos=1,2,3]
//
// Corra-o a partir de outra máquina. Um ficheiro estático é pedido ao mesmo tempo: se também ele demorar, o limite é da máquina e não da aplicação.
import { readFileSync } from 'node:fs';
import { Agent as AgenteHttp, get as getHttp } from 'node:http';
import { Agent as AgenteHttps, get as getHttps } from 'node:https';

const [base, ficheiro, postos = '1', servicos = '1'] = process.argv.slice(2);
const DURACAO = 60000;
const ARRANQUE = 12000;
const seguro = base.startsWith('https');
const agente = new (seguro ? AgenteHttps : AgenteHttp)({ keepAlive: true });
const obter = seguro ? getHttps : getHttp;
const inicio = Date.now();
const tempos = { dias: [], horas: [], estatico: [] };
const estados = {};
const esperar = (ms) => new Promise((r) => { setTimeout(r, ms); });
const ler = () => esperar(3000 + Math.random() * 6000);
const algum = (lista) => lista[Math.floor(Math.random() * lista.length)];

function pedir(caminho, tipo, cookies = {}) {
  return new Promise((resolver) => {
    const antes = performance.now();
    const Cookie = Object.entries(cookies).map(([nome, valor]) => `${nome}=${valor}`).join('; ');
    obter(base + caminho, { agent: agente, headers: { Accept: 'application/json', Cookie } }, (resposta) => {
      let corpo = '';
      resposta.on('data', (parte) => { corpo += parte; });
      resposta.on('end', () => {
        if (Date.now() - inicio > ARRANQUE) tempos[tipo].push(performance.now() - antes);
        for (const cookie of resposta.headers['set-cookie'] ?? []) {
          const [, nome, valor] = /^([^=]+)=([^;]*)/.exec(cookie);
          cookies[nome] = valor;
        }
        let json = null;
        try { json = JSON.parse(corpo); } catch { /* o ficheiro estático não é JSON */ }
        // Uma página de erro com estado 200 não pode passar por sucesso.
        const estado = tipo === 'estatico' || json?.ok ? resposta.statusCode : `${resposta.statusCode} inválida`;
        estados[estado] = (estados[estado] ?? 0) + 1;
        resolver(json?.data);
      });
    }).on('error', (erro) => { estados[erro.code] = (estados[erro.code] ?? 0) + 1; resolver(null); });
  });
}

async function pessoa(chave) {
  const cookies = { siga_lembrar: chave };
  const mes = new Date(Date.now() + 8 * 864e5).toISOString().slice(0, 7);
  await esperar(Math.random() * 10000);
  while (Date.now() - inicio < DURACAO) {
    const onde = `posto_id=${algum(postos.split(','))}&servico_id=${algum(servicos.split(','))}`;
    const calendario = await pedir(`/api/v1/disponibilidade/dias?${onde}&mes=${mes}`, 'dias', cookies);
    await ler();
    const livres = (calendario?.dias ?? []).filter((d) => d.estado === 'disponivel');
    if (livres.length > 0 && Date.now() - inicio < DURACAO) {
      await pedir(`/api/v1/disponibilidade/horas?${onde}&data=${algum(livres).data}`, 'horas', cookies);
      await ler();
    }
  }
}

const controlo = setInterval(() => pedir('/assets/img/icone-64.png', 'estatico'), 250);
await Promise.all(JSON.parse(readFileSync(ficheiro, 'utf8')).map(pessoa));
clearInterval(controlo);
const p = (lista, q) => Math.round(lista.sort((a, b) => a - b)[Math.floor(lista.length * q)] ?? NaN);
for (const [nome, lista] of Object.entries(tempos)) console.log(`${nome.padEnd(9)} ${String(lista.length).padStart(5)} pedidos  p50 ${p(lista, 0.5)} ms  p95 ${p(lista, 0.95)} ms  p99 ${p(lista, 0.99)} ms`);
console.log('Respostas:', estados);
process.exit(Object.keys(estados).every((e) => e === '200') && p(tempos.dias, 0.95) < 300 && p(tempos.horas, 0.95) < 300 ? 0 : 1);
