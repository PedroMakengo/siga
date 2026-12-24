// Gerar vagas: primeiro mostra o que vai mudar e só depois deixa gravar
import { http, ErroApi } from '../core/http.js';
import { comCarregamento, limparErros, mostrarErros } from '../core/ui.js';

const formulario = document.getElementById('form-vagas');
const textos = JSON.parse(document.getElementById('textos-vagas').textContent);
const resultado = formulario.querySelector('[data-resultado]');
const gerar = formulario.querySelector('[value="gerar"]');
const texto = (chave, variaveis) => textos[chave].replace(/\{(\w+)\}/g, (_, v) => variaveis[v].toLocaleString('pt-PT'));

formulario.addEventListener('input', () => {
  gerar.disabled = true;
  resultado.textContent = '';
});

formulario.addEventListener('submit', async (evento) => {
  evento.preventDefault();
  const simular = evento.submitter !== gerar;
  limparErros(formulario);
  const pedido = { posto_id: formulario.dataset.posto, de: formulario.elements.de.value, ate: formulario.elements.ate.value, simular };
  let muda = false;
  await comCarregamento(simular ? evento.submitter ?? formulario.querySelector('[value="simular"]') : gerar, async () => {
    try {
      const r = await http('POST', 'admin/vagas/gerar', pedido);
      if (!simular) {
        location.reload();
        return;
      }
      muda = r.criadas + r.alteradas + r.retiradas > 0;
      const partes = [];
      if (r.criadas > 0) partes.push(texto('criar', r));
      if (r.alteradas + r.retiradas > 0) partes.push(texto('acertar', { n: r.alteradas + r.retiradas }));
      if (r.conflitos > 0) partes.push(texto('conflitos', r));
      resultado.textContent = muda ? partes.join(' ') : [textos.nada, ...partes].join(' ');
    } catch (erro) {
      if (!(erro instanceof ErroApi)) throw erro;
      mostrarErros(formulario, erro.campos);
    }
  });
  if (simular) gerar.disabled = !muda;
});
