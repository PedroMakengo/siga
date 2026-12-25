// Relógio da entrada do backoffice: a hora certa em Angola, com a régua do dia a andar por baixo do ponteiro.
const turno = document.querySelector('.turno');
const [saudacao, hora, segundos, regua, data] = ['saudacao', 'hora', 'segundos', 'regua', 'data'].map((n) => turno.querySelector(`[data-${n}]`));
const partes = new Intl.DateTimeFormat('en-GB', { timeZone: turno.dataset.fuso, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
const dia = new Intl.DateTimeFormat('pt-PT', { timeZone: turno.dataset.fuso, weekday: 'long', day: 'numeric', month: 'long' });
const HORAS_ANTES = 3; // a régua começa às 21:00 da véspera, para nunca se ver a ponta

const mudar = (el, texto) => { if (el.textContent !== texto) el.textContent = texto; };

function acertar() {
  const agora = new Date();
  const [h, m, s] = partes.format(agora).split(':');
  mudar(hora, `${h}:${m}`);
  mudar(segundos, s);
  mudar(saudacao, turno.dataset[h < 12 ? 'manha' : h < 18 ? 'tarde' : 'noite']);
  mudar(data, dia.format(agora));
  regua.style.setProperty('--agora', (HORAS_ANTES + Number(h) + m / 60 + s / 3600).toFixed(4));
  setTimeout(acertar, 1000 - (Date.now() % 1000));
}
acertar();
