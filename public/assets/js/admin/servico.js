// Ficha do serviço: a lista de documentos (adicionar, remover, mudar a ordem) e a amostra ao lado.
import '../core/menu.js';

const formulario = document.getElementById('form-servico');
const lista = document.getElementById('documentos');
const amostra = document.getElementById('amostra');

function adicionar(depois = null, texto = '') {
  const linha = document.getElementById('modelo-documento').content.firstElementChild.cloneNode(true);
  linha.querySelector('input').value = texto;
  if (depois) depois.after(linha);
  else lista.append(linha);
  linha.querySelector('input').focus();
  mostrar();
  return linha;
}

function mostrar() {
  const campos = formulario.elements;
  const ver = (nome, texto) => {
    const elemento = amostra.querySelector(`[data-ver="${nome}"]`);
    elemento.textContent = texto;
    elemento.hidden = texto === '';
  };
  const custo = campos.custo_indicativo.value.replace(/\s/g, '').replace(',', '.');
  const documentos = [...lista.querySelectorAll('input')].filter((i) => i.value.trim() !== '').length;
  ver('senha', `${campos.letra_senha.value.trim().toUpperCase() || 'A'}001`);
  ver('nome', campos.nome.value.trim() || amostra.dataset.semNome);
  ver('duracao', campos.duracao_min.value ? amostra.dataset.minutos.replace('{n}', campos.duracao_min.value) : '');
  // 1.500,50, como na página do serviço no portal.
  if (custo === '' || Number.isNaN(Number(custo))) ver('custo', '');
  else ver('custo', Number(custo) === 0 ? amostra.dataset.gratis : amostra.dataset.custo.replace('{n}', Number(custo).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })));
  ver('documentos', documentos ? amostra.dataset.documentos.replace('{n}', documentos) : '');
}

document.getElementById('novo-documento').addEventListener('click', () => adicionar());

// O médico só se escolhe nos serviços de saúde.
const comMedico = formulario.querySelector('[data-com-medico]');
formulario.elements.categoria_id.addEventListener('change', ({ target }) => {
  comMedico.hidden = !comMedico.dataset.comMedico.split(' ').includes(target.value);
});

lista.addEventListener('click', (evento) => {
  const botao = evento.target.closest('button');
  const linha = botao?.closest('li');
  if (!linha) return;
  if ('remover' in botao.dataset) {
    linha.remove();
    document.getElementById('novo-documento').focus();
    mostrar();
  } else {
    linha.previousElementSibling?.before(linha);
    botao.focus();
  }
});

// Enter passa ao documento seguinte, em vez de enviar o formulário.
lista.addEventListener('keydown', (evento) => {
  if (evento.key !== 'Enter' || !evento.target.matches('input')) return;
  evento.preventDefault();
  if (evento.target.value.trim() !== '') adicionar(evento.target.closest('li'));
});

// Colar uma lista cria um documento por linha.
lista.addEventListener('paste', (evento) => {
  const linhas = (evento.clipboardData?.getData('text') ?? '').split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
  if (linhas.length < 2 || !evento.target.matches('input')) return;
  evento.preventDefault();
  let actual = evento.target.closest('li');
  if (evento.target.value.trim() === '') evento.target.value = linhas.shift();
  for (const texto of linhas) actual = adicionar(actual, texto);
});

formulario.addEventListener('input', mostrar);
amostra.hidden = false;
mostrar();
