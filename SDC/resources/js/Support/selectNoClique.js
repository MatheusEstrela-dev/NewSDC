/**
 * Faz a lista de todo <select> abrir no clique, e nao ao apertar o botao do mouse.
 *
 * Lista longa, sem espaco acima nem abaixo, o Chrome abre por cima do proprio campo. Aberta
 * ao apertar, soltar o botao ja escolhia o item que ficou sob o mouse: so dava para usar
 * segurando o clique, e o valor trocava sozinho. Teclado e toque seguem como sao no navegador.
 */
export function abrirSelectNoClique() {
  if (!('showPicker' in HTMLSelectElement.prototype) || !window.matchMedia('(pointer: fine)').matches) return;

  let apertado = null;

  document.addEventListener('mousedown', (evento) => {
    apertado = null;
    const campo = evento.target;
    const listaSuspensa = campo instanceof HTMLSelectElement && !campo.multiple && campo.size <= 1;
    if (!listaSuspensa || evento.button !== 0 || evento.sourceCapabilities?.firesTouchEvents) return;

    // Sem rolar, como o foco nativo: a tela mexendo, o clique cairia fora do campo.
    evento.preventDefault();
    campo.focus({ preventScroll: true });
    apertado = campo;
  });

  // Clique no rotulo tambem chega ao select, mas sem ter apertado nele: so foca.
  document.addEventListener('click', (evento) => {
    if (apertado && evento.target === apertado) apertado.showPicker();
    apertado = null;
  });
}
