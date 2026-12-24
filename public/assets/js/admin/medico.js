// Fotografia de um médico: é cortada em quadrado e reduzida aqui, para o envio ser pequeno. O servidor volta a desenhá-la.
import '../core/menu.js';
import { mostrarErroCampo } from '../core/ui.js';

const LADO = 480;
const formulario = document.getElementById('form-medico');
const seccao = formulario.querySelector('[data-campo="fotografia"]');
const ver = seccao.querySelector('[data-ver]');
const escolher = seccao.querySelector('[data-escolher]');
const retirar = seccao.querySelector('[data-retirar]');
const valor = formulario.elements.fotografia;
const vazio = seccao.querySelector('[data-vazio]').content;

function mostrar(endereco) {
  if (!endereco) {
    ver.replaceChildren(vazio.cloneNode(true));
  } else {
    const imagem = new Image(72, 72);
    imagem.alt = '';
    imagem.src = endereco;
    ver.replaceChildren(imagem);
  }
  retirar.hidden = !endereco;
}

escolher.addEventListener('change', async () => {
  const [ficheiro] = escolher.files;
  escolher.value = ''; // escolher outra vez a mesma também conta
  if (!ficheiro) return;
  mostrarErroCampo(formulario, 'fotografia', '');
  try {
    const imagem = await createImageBitmap(ficheiro);
    const lado = Math.min(imagem.width, imagem.height);
    const tela = Object.assign(document.createElement('canvas'), { width: LADO, height: LADO });
    const desenho = tela.getContext('2d');
    desenho.fillStyle = '#fff';
    desenho.fillRect(0, 0, LADO, LADO);
    // Num retrato ao alto, a cara está mais perto de cima.
    desenho.drawImage(imagem, (imagem.width - lado) / 2, (imagem.height - lado) / 4, lado, lado, 0, 0, LADO, LADO);
    valor.value = tela.toDataURL('image/jpeg', 0.88);
    mostrar(valor.value);
  } catch {
    mostrarErroCampo(formulario, 'fotografia', seccao.dataset.invalida);
  }
});

retirar.addEventListener('click', () => {
  valor.value = 'retirar';
  mostrar('');
  escolher.focus();
});

formulario.addEventListener('input', (evento) => {
  const campo = evento.target.closest('[data-campo][data-invalid]');
  if (campo) mostrarErroCampo(formulario, campo.dataset.campo, '');
});
