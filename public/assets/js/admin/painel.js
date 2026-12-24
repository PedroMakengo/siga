// Endereço do painel da TV ou do aparelho de senhas: só é mostrado quando é gerado
import { http, ErroApi } from '../core/http.js';
import { comCarregamento, confirmar, notificar } from '../core/ui.js';

const pagina = document.getElementById('painel-posto');
const gerar = pagina.querySelector('[data-gerar]');
const campo = pagina.querySelector('[name="endereco"]');
const impressora = pagina.querySelector('[name="imprimir"]');
let url = '';

function escrever() {
  campo.value = url + (url && impressora?.checked ? '&imprimir=1' : '');
  pagina.querySelector('[data-abrir-painel]').href = campo.value;
}
impressora?.addEventListener('change', escrever);

gerar.addEventListener('click', async () => {
  if ('existe' in gerar.dataset && !(await confirmar('confirmar-gerar'))) return;
  await comCarregamento(gerar, async () => {
    try {
      ({ url } = await http('POST', pagina.dataset.api));
      escrever();
      pagina.querySelector('[data-novo]').hidden = false;
      pagina.querySelector('[data-estado-endereco]').hidden = true;
      gerar.dataset.existe = '';
      campo.select();
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
    }
  });
});

pagina.querySelector('[data-copiar]').addEventListener('click', async ({ currentTarget }) => {
  campo.select();
  try {
    await navigator.clipboard.writeText(campo.value);
  } catch {
    if (!document.execCommand('copy')) return; // sem HTTPS, o clipboard não existe
  }
  notificar(currentTarget.dataset.copiado);
});
