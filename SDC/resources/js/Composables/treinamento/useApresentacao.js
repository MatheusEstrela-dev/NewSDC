/**
 * Motor do material em PPTX: conta os slides no envio (Conteudo) e desenha um slide por vez na
 * sala, no mesmo formato do usePdf (documento com numPages/destroy, tarefa com promise/cancel),
 * para o VisualizadorPdf trocar so o motor e manter pagina, tempo minimo e zoom.
 *
 * A biblioteca (pptx-renderer) so carrega quando um PPTX e aberto ou escolhido: nao entra no
 * pacote das demais telas. Tudo roda no navegador; o servidor so entrega o arquivo.
 */
const carregar = () => import('@aiden0z/pptx-renderer');

export function useApresentacao() {
  // O arquivo vem de quem monta o curso: limites contra ZIP malicioso.
  async function contarSlides(arquivo) {
    const { parseZip, buildPresentation, RECOMMENDED_ZIP_LIMITS } = await carregar();
    const partes = await parseZip(await arquivo.arrayBuffer(), RECOMMENDED_ZIP_LIMITS);

    return buildPresentation(partes).slides.length;
  }

  // Abre a apresentacao dentro de `alvo` (precisa estar visivel: a largura dele define a escala).
  // Sem o pdf.js opcional da biblioteca: so serviria a previas de SmartArt/EMF embutidas.
  async function abrirDocumento(url, alvo) {
    const { PptxViewer, RECOMMENDED_ZIP_LIMITS } = await carregar();
    const resposta = await fetch(url, { credentials: 'same-origin' });
    if (!resposta.ok) throw new Error(`Apresentacao indisponivel (${resposta.status}).`);

    const viewer = await PptxViewer.open(await resposta.arrayBuffer(), alvo, {
      renderMode: 'slide',
      fitMode: 'contain',
      zipLimits: RECOMMENDED_ZIP_LIMITS,
      lazyMedia: true,
      lazySlides: true,
      pdfjs: false,
    });

    return { numPages: viewer.slideCount, destroy: () => viewer.destroy(), viewer };
  }

  // `percentual` e o zoom da sala (100 = cabe na largura); a biblioteca so redesenha se mudar.
  function renderizarPagina(documento, pagina, _alvo, _zoom, percentual = 100) {
    const { viewer } = documento;
    const promise = viewer.setZoom(percentual).then(() => viewer.goToSlide(pagina - 1));

    return { promise, cancel() {} };
  }

  return { contarSlides, abrirDocumento, renderizarPagina };
}
