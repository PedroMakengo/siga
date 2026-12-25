// A senha só é pedida quando o documento muda, e não quando se junta pela primeira vez
const formulario = document.getElementById('form-perfil');
const { tipo_documento_id: tipo, numero_documento: numero } = formulario.elements;
formulario.addEventListener('input', () => {
  document.getElementById('confirmar-documento').hidden = formulario.dataset.documento === undefined || `${tipo.value}|${numero.value}` === formulario.dataset.documento;
});

// O cartão ao lado mostra o que se vai escrevendo
const cartao = document.querySelector('[data-cartao]');
formulario.addEventListener('input', ({ target }) => {
  const linha = cartao.querySelector(`[data-mostra="${target.name}"]`);
  if (linha) linha.textContent = target.matches('select') ? target.selectedOptions[0].text : target.value;
});
