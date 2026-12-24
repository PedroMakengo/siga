// Filtros que se aplicam ao escolher, sem botão: <form data-filtros>.
for (const form of document.querySelectorAll('[data-filtros]')) {
  const datas = [...form.querySelectorAll('input[type="date"]')];
  const iniciais = datas.map((d) => d.value);
  // Ao escrever uma data, o browser avisa a cada algarismo: só conta no Enter ou ao sair das datas.
  let aEscrever = false;
  let enviado = false;
  const enviar = () => {
    if (enviado || datas.some((d) => !d.value || !d.checkValidity())) return;
    enviado = true;
    form.requestSubmit();
  };
  for (const data of datas) {
    data.addEventListener('keydown', () => { aEscrever = true; });
    data.addEventListener('pointerdown', () => { aEscrever = false; });
    data.addEventListener('blur', (evento) => {
      if (document.hasFocus() && !datas.includes(evento.relatedTarget) && datas.some((d, i) => d.value !== iniciais[i])) enviar();
    });
  }
  form.addEventListener('change', (evento) => {
    const qual = datas.indexOf(evento.target);
    // Num intervalo, a primeira data espera pela segunda.
    if (qual < 0 || (!aEscrever && qual === datas.length - 1)) enviar();
  });
  // Ao voltar atrás no browser, a página guardada volta a aceitar escolhas.
  addEventListener('pageshow', () => { enviado = false; });
}
