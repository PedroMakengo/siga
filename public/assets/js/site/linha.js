/** Linha de tempo que o scroll faz andar para a frente e para trás, em vez do relógio. */
const suave = 'cubic-bezier(.3,0,.2,1)';
export const mola = 'cubic-bezier(.3,1.5,.5,1)';

export function criarLinha(total) {
  const animacoes = [];
  let agora = null;
  return {
    /** Anima um elemento por instantes [quando, estilos, curva até ao seguinte]; antes e depois fica como está nas pontas. */
    animar(el, instantes) {
      const [de, ate] = [instantes[0][0], instantes.at(-1)[0]];
      const quadros = instantes.map(([t, estilos, easing = suave]) => ({ ...estilos, offset: t / total, easing }));
      if (quadros[0].offset > 0) quadros.unshift({ ...quadros[0], offset: 0 });
      if (quadros.at(-1).offset < 1) quadros.push({ ...quadros.at(-1), offset: 1 });
      const a = el.animate(quadros, { duration: total * 1000, fill: 'both' });
      a.pause();
      animacoes.push({ a, de, ate });
    },
    ir(t) {
      if (t === agora) return;
      // Quem ainda não começou, ou já acabou, não precisa de ser mexido.
      const parada = ({ de, ate }) => agora !== null && ((t <= de && agora <= de) || (t >= ate && agora >= ate));
      animacoes.forEach((x) => { if (!parada(x)) x.a.currentTime = t * 1000; });
      agora = t;
    },
  };
}
