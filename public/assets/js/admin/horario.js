// Editor do horário semanal, com o total de horas e uma barra por dia. Cada intervalo novo recebe um número que ainda não foi usado.
const formulario = document.getElementById('form-horario');
const modelo = document.getElementById('modelo-intervalo');
let proximo = 100;

function adicionar(dia, inicio = '', fim = '') {
  const linha = modelo.content.firstElementChild.cloneNode(true);
  const [abre, fecha] = linha.querySelectorAll('input');
  proximo += 1;
  for (const entrada of [abre, fecha]) entrada.name = entrada.name.replace('DIA', dia.dataset.dia).replace('[N]', `[${proximo}]`);
  abre.value = inicio;
  fecha.value = fim;
  dia.querySelector('[data-intervalos]').append(linha);
  actualizar(dia);
  return abre;
}

const minutos = (texto) => (texto ? Number(texto.slice(0, 2)) * 60 + Number(texto.slice(3, 5)) : NaN);
const horas = (total) => formulario.dataset.horas.replace('{n}', (total / 60).toLocaleString('pt-PT', { maximumFractionDigits: 1 }));

/** Desenha os totais e as barras. A escala vai das 6h às 20h, e alarga se for preciso. */
function desenhar() {
  const dias = [...formulario.querySelectorAll('[data-dia]')].map((dia) => ({
    dia,
    intervalos: [...dia.querySelectorAll('[data-intervalos] li')]
      .map((li) => [...li.querySelectorAll('input')].map((i) => minutos(i.value)))
      .filter(([inicio, fim]) => fim > inicio),
  }));
  const todos = dias.flatMap((d) => d.intervalos);
  const comeco = Math.min(360, ...todos.map(([inicio]) => inicio));
  const final = Math.max(1200, ...todos.map(([, fim]) => fim));
  let semana = 0;
  for (const { dia, intervalos } of dias) {
    const total = intervalos.reduce((soma, [inicio, fim]) => soma + fim - inicio, 0);
    semana += total;
    dia.querySelector('[data-total]').textContent = total ? horas(total) : '';
    dia.querySelector('[data-barra]').replaceChildren(...intervalos.map(([inicio, fim]) => {
      const parte = document.createElement('span');
      parte.style.left = `${((inicio - comeco) / (final - comeco)) * 100}%`;
      parte.style.width = `${((fim - inicio) / (final - comeco)) * 100}%`;
      return parte;
    }));
  }
  formulario.querySelector('[data-semana]').textContent = semana ? horas(semana) : '';
}

formulario.addEventListener('input', desenhar);
desenhar();

function actualizar(dia) {
  dia.querySelector('[data-fechado]').hidden = dia.querySelector('[data-intervalos] li') !== null;
  desenhar();
}

formulario.addEventListener('click', (evento) => {
  const botao = evento.target.closest('button');
  if (botao && 'usar' in botao.dataset) {
    // O horário da clínica, como ponto de partida para o do médico
    for (const [numero, intervalos] of Object.entries(JSON.parse(formulario.dataset.aberto))) {
      const linha = formulario.querySelector(`[data-dia="${numero}"]`);
      linha.querySelector('[data-intervalos]').replaceChildren();
      for (const [inicio, fim] of intervalos) adicionar(linha, inicio, fim);
      actualizar(linha);
    }
    return;
  }
  const dia = botao && ('copiar' in botao.dataset ? formulario.querySelector('[data-dia="1"]') : botao.closest('[data-dia]'));
  if (!dia) return;

  if ('adicionar' in botao.dataset) {
    adicionar(dia).focus();
  } else if ('remover' in botao.dataset) {
    botao.closest('li').remove();
    actualizar(dia);
    dia.querySelector('[data-adicionar]').focus();
  } else if ('copiar' in botao.dataset) {
    const intervalos = [...dia.querySelectorAll('[data-intervalos] li')].map((li) => [...li.querySelectorAll('input')].map((i) => i.value));
    for (const outro of formulario.querySelectorAll('[data-dia]')) {
      if (outro === dia || Number(outro.dataset.dia) > 5) continue;
      outro.querySelector('[data-intervalos]').replaceChildren();
      for (const [inicio, fim] of intervalos) adicionar(outro, inicio, fim);
      actualizar(outro);
    }
  }
});
