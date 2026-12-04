/**
 * Motor do material em PPTX: conta os slides no envio (Conteudo) e desenha um slide por vez na
 * sala, no mesmo formato do usePdf (documento com numPages/destroy, tarefa com promise/cancel),
 * para o VisualizadorPdf trocar so o motor e manter pagina, tempo minimo e zoom.
 *
 * A biblioteca (pptx-renderer) so carrega quando um PPTX e aberto ou escolhido: nao entra no
 * pacote das demais telas. Tudo roda no navegador; o servidor so entrega o arquivo.
 *
 * Escala: a biblioteca ajusta o slide a LARGURA do alvo (fitMode 'contain'). Quem decide essa
 * largura e o VisualizadorPdf, que ja inclui nela o zoom e o limite da altura da tela; o zoom da
 * biblioteca fica em 100%. Assim o slide cabe na largura e na altura, e o zoom acima de 100%
 * aumenta o proprio alvo (centralizado, com rolagem nos dois sentidos) em vez de vazar so para
 * a direita. A biblioteca redesenha sozinha quando a largura do alvo muda (ResizeObserver).
 */
const carregar = () => import('@aiden0z/pptx-renderer');

// Substitutas livres (SIL OFL 1.1, em public/fonts/pptx) com as mesmas metricas das fontes do
// Office: sem elas o navegador poe outra fonte no lugar de Calibri/Cambria e o texto quebra em
// linhas diferentes das do slide. local() vem antes: quem tem a fonte original nao baixa nada.
const PASTA_DAS_FONTES = '/fonts/pptx';
const ESTILOS = [
  { arquivo: 'Regular', sufixo: '', weight: '400', style: 'normal' },
  { arquivo: 'Bold', sufixo: ' Bold', weight: '700', style: 'normal' },
  { arquivo: 'Italic', sufixo: ' Italic', weight: '400', style: 'italic' },
  { arquivo: 'BoldItalic', sufixo: ' Bold Italic', weight: '700', style: 'italic' },
];
const SUBSTITUTAS = [
  { familia: 'Calibri', livre: 'Carlito', estilos: ESTILOS },
  // Nao ha Light livre: a Carlito normal e a mais proxima do titulo padrao do Office.
  { familia: 'Calibri Light', livre: 'Carlito', estilos: ESTILOS.filter((estilo) => estilo.weight === '400') },
  { familia: 'Cambria', livre: 'Caladea', estilos: ESTILOS },
];

// A biblioteca reaproveita as faces enquanto recebe a mesma lista: uma lista por combinacao.
const listasDeFontes = new Map();

// So as familias que o tema usa: a biblioteca baixa todas as faces que receber.
function fontesDoTema(apresentacao) {
  const usadas = new Set();
  for (const tema of apresentacao.themes?.values() ?? []) {
    usadas.add(tema.majorFont?.latin);
    usadas.add(tema.minorFont?.latin);
  }

  const escolhidas = SUBSTITUTAS.filter((substituta) => usadas.has(substituta.familia));
  const chave = escolhidas.map((substituta) => substituta.familia).join('|');
  if (!listasDeFontes.has(chave)) {
    listasDeFontes.set(chave, escolhidas.flatMap(({ familia, livre, estilos }) => estilos.map((estilo) => ({
      family: familia,
      source: `local("${familia}${estilo.sufixo}"), url("${PASTA_DAS_FONTES}/${livre}-${estilo.arquivo}.ttf") format("truetype")`,
      descriptors: { weight: estilo.weight, style: estilo.style },
    }))));
  }

  return listasDeFontes.get(chave);
}

export function useApresentacao() {
  // O arquivo vem de quem monta o curso: limites contra ZIP malicioso.
  async function contarSlides(arquivo) {
    const { parseZip, buildPresentation, RECOMMENDED_ZIP_LIMITS } = await carregar();
    const partes = await parseZip(await arquivo.arrayBuffer(), RECOMMENDED_ZIP_LIMITS);

    return buildPresentation(partes).slides.length;
  }

  // Le a apresentacao e prepara o visualizador em `alvo`, sem desenhar: o primeiro desenho
  // (renderizarPagina) ja abre no slide pedido, sem passar pelo slide 1. `proporcao` serve ao
  // VisualizadorPdf para dimensionar o alvo antes disso.
  // Sem o pdf.js opcional da biblioteca: so serviria a previas de SmartArt/EMF embutidas.
  async function abrirDocumento(url, alvo) {
    const { PptxViewer, parseZipLazyMedia, buildPresentation, RECOMMENDED_ZIP_LIMITS } = await carregar();
    const resposta = await fetch(url, { credentials: 'same-origin' });
    if (!resposta.ok) throw new Error(`Apresentacao indisponivel (${resposta.status}).`);

    // O mesmo que PptxViewer.open faz com lazyMedia e lazySlides, menos o desenho do slide 1.
    const apresentacao = buildPresentation(
      await parseZipLazyMedia(await resposta.arrayBuffer(), RECOMMENDED_ZIP_LIMITS),
      { lazySlides: true },
    );
    const viewer = new PptxViewer(alvo, {
      fitMode: 'contain',
      zipLimits: RECOMMENDED_ZIP_LIMITS,
      lazyMedia: true,
      lazySlides: true,
      pdfjs: false,
      fontFaces: fontesDoTema(apresentacao),
    });

    return {
      numPages: apresentacao.slides.length,
      proporcao: apresentacao.width / apresentacao.height,
      destroy: () => viewer.destroy(),
      viewer,
      apresentacao,
      carregado: false,
    };
  }

  // So desenha o que mudou: na primeira vez carrega ja no slide pedido; depois, so troca de slide
  // quando o slide muda. O tamanho (zoom incluso) e da largura do alvo, que a biblioteca acompanha.
  function renderizarPagina(documento, pagina) {
    const { viewer } = documento;
    const indice = pagina - 1;
    let promise = Promise.resolve();

    if (!documento.carregado) {
      documento.carregado = true;
      viewer.load(documento.apresentacao);
      promise = viewer.renderSlide(indice);
    } else if (viewer.currentSlideIndex !== indice) {
      promise = viewer.goToSlide(indice);
    }

    return { promise, cancel() {} };
  }

  return { contarSlides, abrirDocumento, renderizarPagina };
}
