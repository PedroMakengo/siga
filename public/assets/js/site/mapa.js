import { calmo } from './calmo.js';

// Mapa dos postos: os pontos chegam a partir de Luanda, uma linha voa de posto em posto e cada chegada faz uma onda.
const PARAGEM = 3600; // igual à duração de "encher" em site.css
const VOO = 950;
const onde = document.querySelector('[data-onde]');

if (onde) {
  const mapa = onde.querySelector('.mapa');
  const marcados = [...onde.querySelectorAll('[data-provincia]')];
  const apontar = (provincia, corre = false) => marcados.forEach((el) => {
    el.toggleAttribute('data-aponta', el.dataset.provincia === provincia);
    el.toggleAttribute('data-corre', corre && el.dataset.provincia === provincia);
  });
  const provinciaDe = (e) => e.target.closest?.('[data-provincia]')?.dataset.provincia;

  if (calmo.matches) {
    const so = (e) => apontar(provinciaDe(e));
    onde.addEventListener('pointerover', so);
    onde.addEventListener('focusin', so);
  } else {
    animarMapa();
  }

  function animarMapa() {
    const tela = document.createElement('canvas');
    tela.className = 'mapa-tela';
    mapa.before(tela);
    const c = tela.getContext('2d');
    const caminho = mapa.querySelector('.mapa-pontos');
    const caixa = mapa.viewBox.baseVal;
    const sitios = Object.fromEntries([...mapa.querySelectorAll('g[data-provincia]')].map((g) => {
      const { e: x, f: y } = g.transform.baseVal[0].matrix;
      return [g.dataset.provincia, { x, y }];
    }));
    const volta = [...new Set([...onde.querySelectorAll('li[data-provincia]')].map((li) => li.dataset.provincia))].filter((p) => sitios[p]);
    const centro = { x: 36.6, y: 94.7 };
    const pontos = [...caminho.getAttribute('d').matchAll(/M([\d.]+) ([\d.]+)/g)].map(([, x, y]) => {
      const p = { x: Number(x), y: Number(y) };
      return { ...p, atraso: Math.hypot(p.x - centro.x, p.y - centro.y) * 5.5 };
    });
    onde.classList.add('com-tela');

    let cores = {};
    const lerCores = () => { cores = { ponto: getComputedStyle(caminho).stroke, posto: getComputedStyle(mapa.querySelector('.mapa-posto')).fill }; };
    lerCores();
    new MutationObserver(lerCores).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

    let escala = 1;
    new ResizeObserver(() => {
      const nitidez = Math.min(devicePixelRatio, 2);
      tela.width = mapa.clientWidth * nitidez;
      tela.height = mapa.clientHeight * nitidez;
      escala = tela.width / caixa.width;
    }).observe(mapa);

    let inicio = 0;
    let ondas = [];
    let voo = null;
    let actual = null;
    let seguinteEm = 0;
    const percorre = 'percorre' in onde.dataset; // o scroll escolhe o posto, em vez de dar a volta sozinho
    let aMeio = null;
    let comRato = false;
    let escolhido = null; // o que a pessoa está a apontar pára a volta
    let parado = false;
    let correr = false;
    let pedido = 0;
    const rato = { x: 0, y: 0, forca: 0, alvo: 0 };

    const voar = (provincia, agora) => {
      if (provincia === actual) return;
      const de = sitios[actual] ?? centro;
      actual = provincia;
      voo = { de, para: sitios[provincia], t0: agora, provincia, chegou: false };
      apontar(null);
    };
    const curva = ({ de, para }, k) => {
      const mx = (de.x + para.x) / 2 + (para.y - de.y) * 0.28;
      const my = (de.y + para.y) / 2 - Math.hypot(para.x - de.x, para.y - de.y) * 0.34 - 10;
      const i = 1 - k;
      return [i * i * de.x + 2 * i * k * mx + k * k * para.x, i * i * de.y + 2 * i * k * my + k * k * para.y];
    };
    const suavizar = (k) => (k < 0.5 ? 4 * k ** 3 : 1 - (-2 * k + 2) ** 3 / 2);

    const desenhar = (agora) => {
      pedido = 0;
      if (!correr) return;
      if (percorre && !comRato && aMeio && aMeio !== escolhido && agora > inicio + 1300) escolherProvincia(aMeio);
      if (!percorre && !parado && !escolhido && agora > seguinteEm && volta.length > 0) {
        voar(volta[(volta.indexOf(actual) + 1) % volta.length], agora);
        seguinteEm = agora + VOO + PARAGEM;
        if (volta.length === 1) seguinteEm = Infinity;
      }
      rato.forca += (rato.alvo - rato.forca) * 0.12;
      ondas = ondas.filter((o) => agora - o.t0 < 1900);

      c.setTransform(escala, 0, 0, escala, -caixa.x * escala, -caixa.y * escala);
      c.clearRect(caixa.x, caixa.y, caixa.width, caixa.height);
      const normais = new Path2D();
      const vivos = new Path2D();
      for (const p of pontos) {
        const k = Math.min(1, Math.max(0, (agora - inicio - p.atraso) / 620));
        if (k === 0) continue;
        const e = 1 + 2.2 * (k - 1) ** 3 + 1.2 * (k - 1) ** 2;
        let { x, y } = p;
        let raio = 2.1 * e;
        let calor = 0;
        y += (1 - e) * 26;
        for (const o of ondas) {
          const d = Math.hypot(p.x - o.x, p.y - o.y);
          const frente = (agora - o.t0) * 0.15;
          const a = Math.max(0, 1 - Math.abs(d - frente) / 17) * Math.max(0, 1 - frente / 280);
          if (a > 0 && d > 0) {
            x += ((p.x - o.x) / d) * a * 5;
            y += ((p.y - o.y) / d) * a * 5;
            raio += a * 1.5;
            calor = Math.max(calor, a);
          }
        }
        if (rato.forca > 0.01) {
          const d = Math.hypot(x - rato.x, y - rato.y) || 1;
          const a = Math.max(0, 1 - d / 42) ** 2 * rato.forca;
          x += ((x - rato.x) / d) * a * 11;
          y += ((y - rato.y) / d) * a * 11;
          raio += a * 1.1;
        }
        const destino = calor > 0.4 ? vivos : normais;
        destino.moveTo(x + raio, y);
        destino.arc(x, y, Math.max(0, raio), 0, Math.PI * 2);
      }
      c.fillStyle = cores.ponto;
      c.fill(normais);
      c.fillStyle = cores.posto;
      c.fill(vivos);

      if (voo) {
        const k = Math.min(1, (agora - voo.t0) / VOO);
        const cabeca = suavizar(k);
        const cauda = Math.max(0, (agora - voo.t0 - VOO * 0.75) / 900);
        if (k === 1 && !voo.chegou) {
          voo.chegou = true;
          ondas.push({ ...voo.para, t0: agora });
          apontar(voo.provincia, !escolhido && !parado && volta.length > 1);
        }
        if (cauda < 1) {
          c.beginPath();
          for (let i = 0; i <= 28; i++) c.lineTo(...curva(voo, cauda + Math.max(0, cabeca - cauda) * (i / 28)));
          c.strokeStyle = cores.posto;
          c.lineWidth = 2;
          c.lineCap = 'round';
          c.stroke();
          if (k < 1) {
            c.beginPath();
            c.arc(...curva(voo, cabeca), 3.6, 0, Math.PI * 2);
            c.fillStyle = cores.posto;
            c.fill();
          }
        } else {
          voo = null;
        }
      }
      pedido = requestAnimationFrame(desenhar);
    };
    const pedir = () => { if (correr) pedido ||= requestAnimationFrame(desenhar); };

    new IntersectionObserver(([e]) => {
      correr = e.isIntersecting;
      if (correr && inicio === 0 && e.intersectionRatio > 0.2) {
        inicio = performance.now();
        seguinteEm = inicio + 1500;
        onde.dataset.visto = '';
      }
      correr &&= inicio > 0;
      pedir();
    }, { threshold: [0, 0.25] }).observe(mapa);

    // Rato no mapa: os pontos afastam-se. Rato ou teclado num posto: a linha vai até lá e espera.
    const area = tela.parentElement;
    area.addEventListener('pointermove', (e) => {
      const r = mapa.getBoundingClientRect();
      rato.x = ((e.clientX - r.left) / r.width) * caixa.width + caixa.x;
      rato.y = ((e.clientY - r.top) / r.height) * caixa.height + caixa.y;
      rato.alvo = e.pointerType === 'mouse' ? 1 : 0;
    });
    area.addEventListener('pointerleave', () => { rato.alvo = 0; });
    const escolherProvincia = (p) => {
      if (!p || p === escolhido || !sitios[p] || inicio === 0) return;
      escolhido = p;
      if (p === actual) apontar(p);
      else voar(p, performance.now());
    };
    const escolher = (e) => {
      comRato = Boolean(provinciaDe(e));
      escolherProvincia(provinciaDe(e));
    };
    const largar = () => {
      comRato = false;
      if (percorre) return;
      if (escolhido) seguinteEm = performance.now() + 1200;
      escolhido = null;
    };
    onde.addEventListener('pointerover', (e) => (provinciaDe(e) ? escolher(e) : largar()));
    onde.addEventListener('pointerleave', largar);
    onde.addEventListener('focusin', escolher);
    onde.addEventListener('focusout', largar);

    if (percorre) {
      addEventListener('wheel', () => { comRato = false; }, { passive: true });
      const vigia = new IntersectionObserver((entradas) => {
        const dentro = entradas.find((e) => e.isIntersecting);
        if (dentro) aMeio = dentro.target.dataset.provincia;
      }, { rootMargin: matchMedia('(min-width: 64rem)').matches ? '-45% 0px -50% 0px' : '-68% 0px -27% 0px' });
      onde.querySelectorAll('li[data-provincia]').forEach((li) => vigia.observe(li));
      return;
    }

    const botao = onde.querySelector('[data-parar]');
    botao.hidden = volta.length < 2;
    botao.addEventListener('click', () => {
      parado = !parado;
      botao.setAttribute('aria-pressed', String(parado));
      if (parado) apontar(actual);
      else seguinteEm = performance.now() + 300;
    });
  }
}
