import { http, ErroApi } from '../core/http.js';
import { notificar } from '../core/ui.js';

const campos = document.getElementById('form-registo').elements;

// Força da senha
const forca = document.getElementById('forca-senha');
campos.senha.addEventListener('input', () => {
  const senha = campos.senha.value;
  const variedade = [/\p{Ll}/u, /\p{Lu}/u, /\d/, /[^\p{L}\d]/u].filter((r) => r.test(senha)).length;
  let nivel = senha === '' ? '' : 'fraca';
  if (senha.length >= 8 && /\p{L}/u.test(senha) && /\d/.test(senha)) {
    nivel = senha.length >= 14 || (senha.length >= 11 && variedade >= 3) ? 'forte' : 'media';
  }
  forca.querySelector('[data-barra]').dataset.nivel = nivel;
  forca.querySelector('[data-texto]').textContent = forca.dataset[nivel] ?? '';
});

// Reenviar o email, com um minuto de espera à vista
const reenviar = document.querySelector('[data-reenviar]');
const textoInicial = reenviar.textContent;
function esperar(segundos) {
  reenviar.disabled = segundos > 0;
  reenviar.textContent = segundos > 0 ? reenviar.dataset.espera.replace('{segundos}', segundos) : textoInicial;
  if (segundos > 0) setTimeout(esperar, 1000, segundos - 1);
}
reenviar.addEventListener('click', async () => {
  reenviar.disabled = true;
  try {
    await http('POST', 'auth/reenviar-verificacao', { email: campos.email.value });
    notificar(reenviar.dataset.feito);
    esperar(60);
  } catch (erro) {
    reenviar.disabled = false;
    if (!(erro instanceof ErroApi)) throw erro;
  }
});
