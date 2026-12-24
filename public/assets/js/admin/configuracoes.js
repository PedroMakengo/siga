// Configurações: conta as alterações, repõe os valores de origem e mostra o efeito numa marcação às 10:00.
import '../core/menu.js';
import { limparErros } from '../core/ui.js';

const formulario = document.getElementById('form-configuracoes');
const barra = formulario.querySelector('[data-guardar]');
const campos = [...formulario.querySelectorAll('input')];
const valor = (chave) => formulario.elements[chave].valueAsNumber;
const mudados = () => campos.filter((campo) => campo.value !== campo.defaultValue);

const tempo = document.querySelector('.config-tempo');
const HORA = 10 * 60;
const DIA = 24 * 60;

function quando(minutos, soDia) {
  const dias = -Math.floor((HORA + minutos) / DIA);
  const dia = dias <= 0 ? '' : dias === 1 ? tempo.dataset.vespera : tempo.dataset.dias.replace('{n}', dias);
  if (soDia) return dia;
  const resto = (((HORA + minutos) % DIA) + DIA) % DIA;
  const hora = `${String(Math.floor(resto / 60)).padStart(2, '0')}:${String(resto % 60).padStart(2, '0')}`;
  return dia ? `${dia}, ${hora}` : hora;
}

function mostrarPratica() {
  const linhas = [...tempo.children].map((linha, ordem) => {
    const { chave, minutos } = linha.dataset;
    const campo = formulario.elements[chave]; // a própria hora marcada não tem campo
    // Um valor que não se pode guardar não conta: fica o que está em vigor.
    const em = campo ? Number(campo.checkValidity() ? campo.value : campo.defaultValue) * minutos : 0;
    linha.querySelector('time').textContent = quando(em, chave === 'antecedencia_max_dias');
    return { linha, em, ordem };
  });
  tempo.append(...linhas.sort((a, b) => a.em - b.em || a.ordem - b.ordem).map(({ linha }) => linha));

  const frase = document.querySelector('.config-faltas');
  const chaves = ['faltas_limite', 'faltas_janela_dias', 'suspensao_dias'];
  if (chaves.every((chave) => formulario.elements[chave].checkValidity())) {
    frase.textContent = chaves.reduce((texto, chave) => texto.replace(`{${chave}}`, valor(chave)), frase.dataset.frase);
  }
}

function mostrar() {
  const n = mudados().length;
  barra.hidden = n === 0;
  if (n) barra.querySelector('[data-alteracoes]').textContent = n === 1 ? formulario.dataset.uma : formulario.dataset.varias.replace('{n}', n);
  for (const campo of campos) {
    const linha = campo.closest('.config-linha');
    linha.toggleAttribute('data-mudada', campo.value !== campo.defaultValue);
    const repor = linha.querySelector('[data-repor]');
    repor.hidden = campo.value === repor.dataset.repor;
  }
  // Guardar os dados durante menos tempo apaga o que já passou do novo prazo.
  const { retencao_meses: retencao } = formulario.elements;
  if (retencao.checkValidity() && retencao.valueAsNumber < Number(retencao.defaultValue)) formulario.dataset.confirmar = 'confirmar-retencao';
  else delete formulario.dataset.confirmar;
  mostrarPratica();
}
// A barra desaparece com o botão que estava em foco.
const voltarAoTopo = () => document.getElementById('config-topo').focus({ preventScroll: true });

formulario.addEventListener('input', mostrar);
formulario.addEventListener('click', ({ target }) => {
  const botao = target.closest('[data-repor]');
  if (!botao) return;
  const campo = botao.closest('.config-linha').querySelector('input');
  campo.value = botao.dataset.repor;
  campo.focus();
  mostrar();
});
formulario.addEventListener('reset', () => setTimeout(() => { // o evento chega antes de os valores mudarem
  limparErros(formulario);
  mostrar();
  voltarAoTopo();
}));
formulario.addEventListener('siga:guardado', () => {
  for (const campo of campos) campo.defaultValue = campo.value;
  mostrar();
  voltarAoTopo();
});
window.addEventListener('beforeunload', (evento) => { if (mudados().length) evento.preventDefault(); });
mostrar();
