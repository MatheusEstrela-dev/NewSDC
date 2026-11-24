/**
 * Geometria dos graficos em SVG do relatorio impresso do painel de
 * indicadores. Funcoes puras, sem Vue: os componentes de impressao so
 * posicionam e pintam.
 */

/** Duas casas: caminho de SVG curto e sem ruido de ponto flutuante. */
export const arredondar = (valor) => Math.round(valor * 100) / 100;

/** Caminho de uma coluna com a ponta de cima arredondada e a base (o zero) reta. */
export function colunaArredondada(x, topo, largura, base) {
  const r = Math.min(2, base - topo, largura / 2);

  return `M${x} ${base}V${topo + r}Q${x} ${topo} ${x + r} ${topo}`
    + `H${x + largura - r}Q${x + largura} ${topo} ${x + largura} ${topo + r}V${base}Z`;
}

/**
 * Teto e marcas redondas de um eixo de contagem para ate `divisoes` faixas:
 * passo de 1, 2 ou 5 vezes uma potencia de 10, nunca fracionario (contagem
 * de pessoas e de turmas e inteira).
 */
export function eixoLimpo(maximo, divisoes) {
  const bruto = Math.max(0, Number(maximo) || 0) / divisoes;
  const potencia = 10 ** Math.floor(Math.log10(Math.max(bruto, 1)));
  const passo = bruto <= 1 ? 1 : [1, 2, 5, 10].map((m) => m * potencia).find((p) => p >= bruto);
  const teto = Math.max(passo, Math.ceil(bruto * divisoes / passo) * passo);

  return { teto, marcas: Array.from({ length: teto / passo + 1 }, (_, i) => i * passo) };
}
