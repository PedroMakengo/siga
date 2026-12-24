// Bloqueios: mostra só os serviços e os balcões do posto escolhido e, antes de gravar, as marcações afectadas
import { http, ErroApi } from '../core/http.js';
import { comCarregamento, limparErros, mostrarErros, notificar } from '../core/ui.js';

const dialogo = document.getElementById('impacto');
const formulario = document.querySelector('#form-bloqueio form');

function filtrar() {
  for (const nome of ['servico_id', 'balcao_id', 'profissional_id']) {
    const lista = formulario.elements[nome];
    if (!lista) continue; // só há médicos numa clínica
    for (const opcao of lista.options) {
      if (opcao.dataset.posto) opcao.hidden = opcao.disabled = opcao.dataset.posto !== formulario.elements.posto_id.value;
    }
    if (lista.selectedOptions[0]?.disabled) lista.value = '';
  }
}

if (formulario) {
  formulario.elements.posto_id.addEventListener('change', filtrar);
  formulario.addEventListener('reset', () => queueMicrotask(filtrar)); // o evento chega antes de os valores mudarem
  filtrar();

  const { inicio, fim } = formulario.elements;
  formulario.addEventListener('click', (evento) => {
    const atalho = evento.target.closest('[data-periodo]');
    if (!atalho) return;
    const de = new Date();
    const ate = new Date();
    if (atalho.dataset.periodo === 'hora') {
      ate.setHours(ate.getHours() + 1);
    } else {
      ate.setHours(23, 59);
      if (atalho.dataset.periodo === 'amanha') {
        de.setDate(de.getDate() + 1);
        de.setHours(0, 0);
        ate.setDate(ate.getDate() + 1);
      }
    }
    inicio.value = paraCampo(de);
    fim.value = paraCampo(ate);
    limparErros(formulario);
  });
  // Ao escolher o início, o fim passa para uma hora depois se estiver vazio ou for anterior.
  inicio.addEventListener('change', () => {
    if (!inicio.value || fim.value > inicio.value) return;
    const ate = new Date(inicio.value);
    ate.setHours(ate.getHours() + 1);
    fim.value = paraCampo(ate);
  });

  // Na fase de captura, para correr antes do formulario.js. Só o deixa enviar quando já não há nada para decidir.
  document.addEventListener('submit', (evento) => {
    if (evento.target !== formulario || formulario.dataset.decidido) {
      delete formulario.dataset.decidido;
      return;
    }
    evento.preventDefault();
    evento.stopImmediatePropagation();
    formulario.elements.accao_marcacoes.value = '';
    comCarregamento(formulario.querySelector('[type="submit"]'), verImpacto);
  }, true);

  dialogo.addEventListener('change', () => { dialogo.querySelector('[data-aplicar]').disabled = false; });
  dialogo.querySelector('[data-aplicar]').addEventListener('click', () => {
    formulario.elements.accao_marcacoes.value = dialogo.querySelector('[name="accao"]:checked').value;
    dialogo.close();
    enviar();
  });
}

// AAAA-MM-DDTHH:MM na hora local, como o campo pede.
function paraCampo(data) {
  const dois = (n) => String(n).padStart(2, '0');
  return `${data.getFullYear()}-${dois(data.getMonth() + 1)}-${dois(data.getDate())}T${dois(data.getHours())}:${dois(data.getMinutes())}`;
}

function enviar() {
  formulario.dataset.decidido = '1';
  // Fora do comCarregamento: enquanto o botão está ocupado, o formulário não seria enviado.
  setTimeout(() => formulario.requestSubmit());
}

async function verImpacto() {
  limparErros(formulario);
  let afectadas;
  try {
    afectadas = await http('GET', 'admin/bloqueios/impacto', Object.fromEntries(new FormData(formulario)));
  } catch (erro) {
    if (!(erro instanceof ErroApi)) throw erro;
    if (Object.keys(erro.campos).length) mostrarErros(formulario, erro.campos);
    else if ([409, 422].includes(erro.estado)) notificar(erro.message, { tipo: 'error' });
    return;
  }
  if (afectadas.length === 0) enviar();
  else mostrarImpacto(afectadas);
}

function mostrarImpacto(afectadas) {
  const textos = dialogo.dataset;
  const quando = ({ data, hora }) => `${data.split('-').reverse().join('/')} ${hora}`;
  const semLugar = afectadas.filter((m) => !m.destino).length;
  dialogo.querySelector('h2').textContent = textos.titulo.replace('{n}', afectadas.length);
  dialogo.querySelector('[data-ajuda="MOVER"]').textContent = textos.mover.replace('{movidas}', afectadas.length - semLugar).replace('{canceladas}', semLugar);
  dialogo.querySelector('[data-lista]').replaceChildren(...afectadas.map((m) => {
    const linha = document.createElement('li');
    const nome = document.createElement('strong');
    nome.textContent = m.nome;
    const [dados, destino] = [document.createElement('small'), document.createElement('small')];
    dados.textContent = `${quando(m)} · ${m.servico} · ${m.codigo}`;
    destino.textContent = m.destino ? textos.destino.replace('{quando}', quando(m.destino)) : textos.semDestino;
    if (!m.destino) destino.dataset.sem = '';
    linha.append(nome, dados, destino);
    return linha;
  }));
  const mover = dialogo.querySelector('[value="MOVER"]');
  mover.disabled = semLugar === afectadas.length;
  for (const opcao of dialogo.querySelectorAll('[name="accao"]')) opcao.checked = false;
  dialogo.querySelector('[data-aplicar]').disabled = true;
  dialogo.showModal();
}
