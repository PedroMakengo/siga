// Service worker do portal (SDD 07 §7.7). Não toca no backoffice, no painel da TV nem na API.
const ESTATICOS = 'siga-estaticos-35';
const PESSOAL = 'siga-pessoal';
const RAIZ = new URL(self.registration.scope).pathname;
const SEM_LIGACAO = `${RAIZ}sem-ligacao`;
const DE_FORA = ['admin', 'api', 'painel', 'fila', 'health'];
const MARCACAO = /^conta(\/marcacoes(\/\d+)?)?$/;

self.addEventListener('install', (evento) => {
  evento.waitUntil(caches.open(ESTATICOS).then((c) => c.addAll([SEM_LIGACAO, `${RAIZ}assets/css/app.css`, `${RAIZ}assets/js/core/tema.js`, `${RAIZ}assets/img/icone-64.png`])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (evento) => {
  evento.waitUntil(caches.keys()
    .then((nomes) => Promise.all(nomes.filter((n) => n.startsWith('siga-') && ![ESTATICOS, PESSOAL].includes(n)).map((n) => caches.delete(n))))
    .then(() => self.clients.claim()));
});

/** Muda quando alguém sai: o que foi pedido antes já não se guarda. */
let geracao = 0;

/** Só guarda páginas do próprio: se a sessão acabou, a resposta é a do login. */
async function guardarMarcacao(url, resposta, pedidaEm) {
  if (!resposta.ok || resposta.redirected) return;
  const cache = await caches.open(PESSOAL);
  if (pedidaEm === geracao) await cache.put(url, resposta);
  if (pedidaEm !== geracao) await caches.delete(PESSOAL);
}

self.addEventListener('message', (evento) => {
  const paginas = (evento.data?.guardar ?? []).map((p) => new URL(p, self.registration.scope)).filter((u) => u.origin === location.origin && MARCACAO.test(u.pathname.slice(RAIZ.length)));
  const agora = geracao;
  evento.waitUntil(Promise.all(paginas.map((u) => fetch(u, { credentials: 'same-origin' }).then((r) => guardarMarcacao(u.href, r, agora)).catch(() => {}))));
});

self.addEventListener('fetch', (evento) => {
  const { request: pedido } = evento;
  const url = new URL(pedido.url);
  if (url.origin !== location.origin || !url.pathname.startsWith(RAIZ)) return;
  const caminho = url.pathname.slice(RAIZ.length);

  // Quem sai, entra com outra conta ou elimina a sua não deixa marcações no aparelho.
  if (pedido.method === 'POST' && ['sair', 'api/v1/auth/login', 'api/v1/perfil/eliminar'].includes(caminho)) {
    geracao += 1;
    evento.waitUntil(caches.delete(PESSOAL));
    return;
  }
  if (pedido.method !== 'GET' || DE_FORA.includes(caminho.split('/')[0])) return;

  if (pedido.mode === 'navigate') {
    evento.respondWith(navegar(evento, pedido, url, caminho));
  } else if (caminho.startsWith('assets/')) {
    evento.respondWith(estatico(evento, pedido, url));
  }
});

async function navegar(evento, pedido, url, caminho) {
  const semParametros = url.origin + url.pathname;
  const agora = geracao;
  try {
    const resposta = await fetch(pedido);
    if (MARCACAO.test(caminho)) evento.waitUntil(guardarMarcacao(semParametros, resposta.clone(), agora));
    return resposta;
  } catch {
    const guardada = MARCACAO.test(caminho) ? await (await caches.open(PESSOAL)).match(semParametros) : undefined;
    return guardada ?? await (await caches.open(ESTATICOS)).match(SEM_LIGACAO) ?? Response.error();
  }
}

/** Primeiro a rede, que confirma se o ficheiro mudou; a cópia serve quando não há ligação. Com `?v=`, o endereço muda com o ficheiro. */
async function estatico(evento, pedido, url) {
  const cache = await caches.open(ESTATICOS);
  const versao = url.searchParams.has('v');
  if (versao) {
    const guardado = await cache.match(pedido);
    if (guardado) return guardado;
  }
  try {
    const resposta = await fetch(pedido);
    if (resposta.ok) {
      const copia = resposta.clone();
      evento.waitUntil((async () => {
        // As versões antigas do mesmo ficheiro já não servem.
        for (const antigo of versao ? await cache.keys(pedido, { ignoreSearch: true }) : []) await cache.delete(antigo);
        await cache.put(pedido, copia);
      })());
    }
    return resposta;
  } catch {
    return await cache.match(pedido, { ignoreSearch: true }) ?? Response.error();
  }
}
