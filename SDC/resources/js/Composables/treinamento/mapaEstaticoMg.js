/**
 * Mapa estatico de Minas para o relatorio impresso: a malha municipal (o mesmo
 * GeoJSON do mapa interativo, em lng/lat) vira caminhos de SVG, e cada
 * municipio recebe a cor da camada de cobertura do painel no tema claro. Sem
 * Leaflet: tile de mapa nao sai bem no papel, e o papel e sempre claro.
 */
import {
  COR_EM_ANDAMENTO, corPorConcluidos, faixasConcluidos, neutro,
} from '@/Composables/treinamento/camadasMapaIndicadores';
import { formatarNumero } from '@/Composables/treinamento/useTemaGrafico';

/** Largura do sistema de coordenadas do SVG; a altura sai da proporcao do estado. */
const LARGURA = 1000;

/** O relatorio e sempre claro: as funcoes de cor do mapa recebem escuro = false. */
const ESCURO = false;

function aneisDe(feature) {
  const { type, coordinates } = feature?.geometry ?? {};

  if (type === 'Polygon') {
    return coordinates;
  }

  return type === 'MultiPolygon' ? coordinates.flat() : [];
}

/**
 * Projeta a malha num retangulo de LARGURA x altura. Equiretangular com a
 * longitude encolhida pelo cosseno da latitude media: nos ~9 graus de
 * latitude de Minas a forma sai certa sem biblioteca de projecao. O y cresce
 * para o sul, como no SVG. Cada ponto vai com uma casa; o ponto que repete o
 * anterior depois do arredondamento sai, e o caminho fica curto sem perder a
 * forma.
 *
 * @returns {{ largura: number, altura: number, municipios: Array<{ ibge: string, d: string }> }}
 */
export function projetarMalha(features) {
  const validas = (features ?? []).filter((f) => f?.properties?.codarea && aneisDe(f).length > 0);

  if (validas.length === 0) {
    return { largura: LARGURA, altura: 0, municipios: [] };
  }

  // Uma passada so: Math.min(...pontos) estoura a pilha numa malha mais detalhada.
  const { oeste, leste, sul, norte } = validas.flatMap((f) => aneisDe(f).flat()).reduce((caixa, [lng, lat]) => ({
    oeste: Math.min(caixa.oeste, lng),
    leste: Math.max(caixa.leste, lng),
    sul: Math.min(caixa.sul, lat),
    norte: Math.max(caixa.norte, lat),
  }), { oeste: Infinity, leste: -Infinity, sul: Infinity, norte: -Infinity });

  const fator = Math.cos((((sul + norte) / 2) * Math.PI) / 180);
  const escala = LARGURA / ((leste - oeste) * fator);

  const caminho = (anel) => {
    const projetados = [];

    anel.forEach(([lng, lat]) => {
      const ponto = `${((lng - oeste) * fator * escala).toFixed(1)} ${((norte - lat) * escala).toFixed(1)}`;

      if (ponto !== projetados[projetados.length - 1]) {
        projetados.push(ponto);
      }
    });

    // O GeoJSON repete o primeiro ponto no fim; o Z ja fecha o anel.
    if (projetados.length > 1 && projetados[0] === projetados[projetados.length - 1]) {
      projetados.pop();
    }

    return `M${projetados.join(' ')}Z`;
  };

  return {
    largura: LARGURA,
    altura: Math.ceil((norte - sul) * escala),
    municipios: validas.map((f) => ({ ibge: String(f.properties.codarea), d: aneisDe(f).map(caminho).join('') })),
  };
}

/** Maior numero de participacoes concluidas entre os municipios do recorte (topo da escala de azuis). */
export const maximoDeConcluidos = (mapa) => Math.max(0, ...(mapa ?? []).map((linha) => Number(linha.concluidos) || 0));

/**
 * Cor do municipio na camada de cobertura, a mesma regra do mapa do painel:
 * azul pela faixa de participacoes concluidas, laranja quando so ha
 * participacao em andamento e o neutro sem participantes.
 */
export function corDaCobertura(linha, maximoConcluidos) {
  if (Number(linha?.concluidos) > 0) {
    return corPorConcluidos(linha.concluidos, maximoConcluidos, ESCURO);
  }

  return Number(linha?.em_andamento) > 0 ? COR_EM_ANDAMENTO : neutro(ESCURO);
}

/** "1 a 5", ou so "7" quando a faixa tem um valor. */
const rotuloFaixa = (faixa) => (faixa.de === faixa.ate
  ? formatarNumero(faixa.de)
  : `${formatarNumero(faixa.de)} a ${formatarNumero(faixa.ate)}`);

/** Legenda da camada de cobertura, na ordem do painel: as faixas, so em andamento e sem participantes. */
export const legendaDaCobertura = (maximoConcluidos) => [
  ...faixasConcluidos(maximoConcluidos, ESCURO).map((faixa) => ({ cor: faixa.cor, rotulo: rotuloFaixa(faixa) })),
  { cor: COR_EM_ANDAMENTO, rotulo: 'Só em andamento' },
  { cor: neutro(ESCURO), rotulo: 'Sem participantes' },
];
