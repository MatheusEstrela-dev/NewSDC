import * as pdfjs from 'pdfjs-dist';

pdfjs.GlobalWorkerOptions.workerSrc = new URL('pdfjs-dist/build/pdf.worker.min.mjs', import.meta.url).toString();

/**
 * Gera, no navegador, a capa de um PDF (1a pagina em JPEG) e conta as paginas.
 * Serve ao cadastro da Biblioteca: o gestor nao precisa montar a capa a mao.
 * Quem chama trata a falha (o envio segue sem capa).
 *
 * @param {File} arquivo PDF escolhido pelo gestor
 * @param {number} largura largura da capa em pixels
 * @returns {Promise<{ capa: File, paginas: number }>}
 */
export async function gerarCapaDoPdf(arquivo, largura = 600) {
  const dados = new Uint8Array(await arquivo.arrayBuffer());
  const documento = await pdfjs.getDocument({ data: dados }).promise;

  try {
    const pagina = await documento.getPage(1);
    const base = pagina.getViewport({ scale: 1 });
    const viewport = pagina.getViewport({ scale: largura / base.width });

    const canvas = document.createElement('canvas');
    canvas.width = Math.floor(viewport.width);
    canvas.height = Math.floor(viewport.height);

    await pagina.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;

    const blob = await new Promise((resolve, reject) => {
      canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Falha ao gerar a capa.'))), 'image/jpeg', 0.85);
    });

    const nome = arquivo.name.replace(/\.pdf$/i, '') || 'capa';

    return {
      capa: new File([blob], `${nome}-capa.jpg`, { type: 'image/jpeg' }),
      paginas: documento.numPages,
    };
  } finally {
    await documento.destroy();
  }
}
