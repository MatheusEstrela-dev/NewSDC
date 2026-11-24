/**
 * Regras de cor e estilo das tres camadas do mapa do painel de indicadores.
 *
 * Funcoes puras (sem Vue, sem Leaflet): o painel so decide qual camada esta
 * ativa e entrega o tema; daqui sai o estilo de cada municipio.
 */
import { COR_CONCLUIDO, COR_EM_ANDAMENTO } from '@/Composables/treinamento/useTemaGrafico';

/** Ordem da paginacao do mapa "3 em 1", com o titulo e o subtitulo de cada pagina. */
export const CAMADAS = [
  {
    valor: 'cobertura',
    rotulo: 'Cobertura municipal',
    titulo: 'Municípios com capacitação',
    subtitulo: 'Azul: municípios com capacitação concluída (mais escuro, mais concluídos). Laranja: só com capacitação em andamento',
  },
  {
    valor: 'volume',
    rotulo: 'Pessoas por município',
    titulo: 'Pessoas capacitadas por município',
    subtitulo: 'O tamanho e a cor da bolha seguem o número de pessoas que concluíram capacitação no município',
  },
  {
    valor: 'redecs',
    rotulo: 'REDECs',
    titulo: 'Municípios capacitados por REDEC',
    subtitulo: 'Cada REDEC demarcada na sua cor; municípios com capacitação aparecem fortes. Clique para destacar uma REDEC',
  },
];

// Mesmas cores de situacao dos graficos: uma fonte so (useTemaGrafico). O
// import la em cima e obrigatorio: `export { } from` nao cria binding local,
// e o laranja usado abaixo virava ReferenceError (inclusive no build).
export { COR_CONCLUIDO, COR_EM_ANDAMENTO };

const PAR = (claro, escuro) => ({ claro, escuro });

/*
 * Escalas por tema, do menor para o maior valor, conferidas com o validador
 * de paleta (luminosidade monotona, salto >= 0.06 entre degraus e a ponta
 * mais proxima do fundo com contraste >= 2:1).
 *
 * AZUIS: amostras da escala blue do Tailwind em 5 degraus de luminosidade
 * iguais (OKLab); mais escuro = mais concluidos nos dois temas. No claro vai
 * do blue-500 ao blue-950 (azul-marinho). No escuro a rampa sobe (L de 0.77 a
 * 0.52, entre o blue-300 e o blue-700): o degrau mais forte precisa de 2:1
 * sobre o municipio sem participantes, senao o municipio com mais concluidos
 * sumiria no fundo escuro.
 *
 * BOLHAS: uma cor por faixa, do verde ao roxo (laranja e vermelho ficam de
 * fora: sao cores de situacao), escurecendo conforme a faixa cresce; o
 * tamanho da bolha repete a faixa. No claro a rampa e mais funda porque o
 * fundo das bolhas e o neutro de Minas, nao mais um cinza quase branco.
 */
const AZUIS = PAR(
  ['#3b82f6', '#2460e8', '#1e46c1', '#1d3783', '#172554'],
  ['#7eb8fc', '#5da2fa', '#438af7', '#2e71f0', '#2159e1'],
);
const BOLHAS = PAR(
  ['#189246', '#127277', '#0a528c', '#33119f', '#3d0459'],
  ['#5efb8d', '#2bd8e0', '#5eadfb', '#7e7ffa', '#9e4dd0'],
);

// Sem participantes. No claro, entre o slate-300 e o slate-400: Minas le como
// forma solida sobre o mapa desbotado e ainda separa do azul mais claro (2:1)
// e do laranja.
const SEM_DADO = PAR('#b7c3d3', '#334155');
const BORDA = PAR('#ffffff', '#0f172a');
const BORDA_DESTAQUE = PAR('#0f172a', '#f8fafc');
const CONTORNO = '#475569';

/*
 * Opacidades por tema. No claro Minas e a figura: neutro opaco (a amostra da
 * legenda bate com o mapa) e REDEC atingida na cor cheia, com a nao atingida
 * a 0.4, menos lavada que antes sem perder o "forte x fraco". No escuro ficam
 * os valores que ja funcionavam.
 */
const OPACIDADE = PAR(
  { neutro: { cobertura: 1, volume: 1, redecs: 1 }, redecAtingida: 1, redecNaoAtingida: 0.4 },
  { neutro: { cobertura: 0.55, volume: 0.45, redecs: 0.4 }, redecAtingida: 0.85, redecNaoAtingida: 0.25 },
);

const FATOR_FORA_DO_DESTAQUE = 0.35;

const tom = (par, escuro) => (escuro ? par.escuro : par.claro);

/**
 * Cor da REDEC, deterministica pelo id: o angulo aureo espalha os matizes
 * (ids vizinhos nunca ficam parecidos) e tres niveis de luminosidade alternados
 * separam os que ainda caem perto. Mais claro no escuro, para manter contraste
 * com o fundo.
 */
export function corRedec(redecId, escuro) {
  const id = Number(redecId);
  const matiz = Math.round((id * 137.508) % 360);
  const luminosidade = (escuro ? [62, 74, 54] : [46, 60, 36])[id % 3];

  return `hsl(${matiz} 68% ${luminosidade}%)`;
}

/**
 * Faixas inteiras de 1 ao maior valor do recorte, uma por cor da escala: a
 * faixa i guarda os valores com raiz(valor / maximo) em (i/n, (i+1)/n], entao
 * o maximo cai sempre na ultima (a mais escura). A raiz deixa as faixas mais
 * finas na parte baixa, onde esta a maioria dos municipios, e casa com o raio
 * da bolha, que tambem cresce com a raiz. A conta e inteira para o limite nao
 * escorregar por arredondamento. Faixa vazia (maximo pequeno) sai; sem
 * maximo, nao ha faixa.
 */
export function faixasPorRaiz(maximo, cores) {
  const teto = Math.floor(Number(maximo) || 0);

  if (teto < 1) {
    return [];
  }

  const total = cores.length;
  // Maior valor com raiz(valor / teto) <= indice / total.
  const limite = (indice) => Math.floor((teto * indice * indice) / (total * total));

  return cores
    .map((cor, indice) => ({ cor, indice, de: limite(indice) + 1, ate: limite(indice + 1) }))
    .filter((faixa) => faixa.de <= faixa.ate);
}

/** Cor da faixa que contem o valor; null abaixo de 1 (nao ha o que pintar). */
export function corNaFaixa(valor, faixas) {
  const numero = Number(valor) || 0;

  if (numero < 1 || faixas.length === 0) {
    return null;
  }

  return (faixas.find((faixa) => numero <= faixa.ate) ?? faixas[faixas.length - 1]).cor;
}

/** Escala da camada de cobertura: participacoes concluidas por municipio. */
export const faixasConcluidos = (maximo, escuro) => faixasPorRaiz(maximo, tom(AZUIS, escuro));

export const corPorConcluidos = (concluidos, maximo, escuro) => corNaFaixa(concluidos, faixasConcluidos(maximo, escuro));

/** Escala das bolhas da camada de volume: pessoas que concluiram por municipio. */
export const faixasPessoas = (maximo, escuro) => faixasPorRaiz(maximo, tom(BOLHAS, escuro));

export function neutro(escuro) {
  return tom(SEM_DADO, escuro);
}

// Chao do tile do OpenStreetMap, por baixo do neutro translucido do escuro.
const CHAO_OSM = '#f2efe9';

const canais = (hex) => [1, 3, 5].map((inicio) => parseInt(hex.slice(inicio, inicio + 2), 16));

// Mistura em sRGB, como o navegador compoe a opacidade do SVG.
function misturar(frente, alfa, fundo) {
  const [cor, base] = [canais(frente), canais(fundo)];

  return `#${cor.map((valor, i) => Math.round(alfa * valor + (1 - alfa) * base[i]).toString(16).padStart(2, '0')).join('')}`;
}

/**
 * Cor que o municipio sem participantes mostra na cobertura, para a amostra
 * da legenda bater com o mapa: no claro e o proprio neutro (opaco); no escuro,
 * o neutro translucido sobre o chao do tile original.
 */
export function amostraSemDado(escuro) {
  const opacidade = tom(OPACIDADE, escuro).neutro.cobertura;

  return opacidade >= 1 ? neutro(escuro) : misturar(neutro(escuro), opacidade, CHAO_OSM);
}

/**
 * Contorno de Minas tirado da malha municipal ja carregada (sem outro
 * download): trecho de divisa usado por um municipio so e borda do estado, ja
 * que o vizinho de fora nao esta na malha; os usados por dois sao divisa
 * interna. Os trechos de borda sao encadeados em linhas para o traco sair
 * continuo. Devolve uma Feature MultiLineString, ou null sem malha.
 */
export function contornoDaMalha(features) {
  const chave = (ponto) => `${ponto[0]},${ponto[1]}`;
  const trechos = [];
  const usos = new Map();

  (features ?? []).forEach((feature) => {
    const { type, coordinates } = feature?.geometry ?? {};
    const aneis = type === 'Polygon' ? coordinates : (type === 'MultiPolygon' ? coordinates.flat() : []);

    aneis.forEach((anel) => {
      for (let i = 0; i < anel.length - 1; i++) {
        const [a, b] = [chave(anel[i]), chave(anel[i + 1])];
        const id = a < b ? `${a}|${b}` : `${b}|${a}`;

        usos.set(id, (usos.get(id) ?? 0) + 1);
        trechos.push({ id, a, b, pontoA: anel[i], pontoB: anel[i + 1] });
      }
    });
  });

  const borda = trechos.filter((trecho) => usos.get(trecho.id) === 1);
  const porVertice = new Map();

  borda.forEach((trecho) => {
    [trecho.a, trecho.b].forEach((vertice) => {
      if (!porVertice.has(vertice)) {
        porVertice.set(vertice, []);
      }

      porVertice.get(vertice).push(trecho);
    });
  });

  const usados = new Set();
  const linhas = [];

  borda.forEach((inicio) => {
    if (usados.has(inicio)) {
      return;
    }

    usados.add(inicio);
    const linha = [inicio.pontoA, inicio.pontoB];
    let ponta = inicio.b;
    let proximo = porVertice.get(ponta).find((trecho) => !usados.has(trecho));

    while (proximo) {
      usados.add(proximo);
      const vaiParaB = proximo.a === ponta;
      linha.push(vaiParaB ? proximo.pontoB : proximo.pontoA);
      ponta = vaiParaB ? proximo.b : proximo.a;
      proximo = porVertice.get(ponta).find((trecho) => !usados.has(trecho));
    }

    linhas.push(linha);
  });

  return linhas.length > 0
    ? { type: 'Feature', properties: {}, geometry: { type: 'MultiLineString', coordinates: linhas } }
    : null;
}

/**
 * Traco do contorno de Minas. So no claro, onde o entorno desbotado pede a
 * borda do estado; no escuro some (o mapa escuro ja funcionava sem ela).
 * Nao interativo: o clique passa para o municipio de baixo.
 */
export function estiloContorno(escuro) {
  return escuro
    ? { stroke: false, interactive: false }
    : { stroke: true, color: CONTORNO, weight: 1.5, opacity: 1, interactive: false };
}

function preenchimento(camada, linha, redecId, contexto) {
  const { escuro, maximoConcluidos } = contexto;
  const opacidade = tom(OPACIDADE, escuro);
  const semDado = { fillColor: neutro(escuro), fillOpacity: opacidade.neutro[camada] ?? opacidade.neutro.volume };

  if (camada === 'cobertura') {
    // Dado opaco: o municipio fica com a cor exata da legenda, sem o fundo
    // turvar os degraus (no escuro, 10% de tile ja aproximava dois deles).
    if (linha?.concluidos > 0) {
      return { fillColor: corPorConcluidos(linha.concluidos, maximoConcluidos, escuro), fillOpacity: 1 };
    }

    if (linha?.em_andamento > 0) {
      return { fillColor: COR_EM_ANDAMENTO, fillOpacity: 1 };
    }

    return semDado;
  }

  if (camada === 'redecs') {
    if (redecId === null || redecId === undefined) {
      return semDado;
    }

    // Atingido forte, nao atingido esmaecido: a cor diz a REDEC, a opacidade diz o dado.
    return {
      fillColor: corRedec(redecId, escuro),
      fillOpacity: linha?.participantes > 0 ? opacidade.redecAtingida : opacidade.redecNaoAtingida,
    };
  }

  // 'volume': o poligono e so contexto (a forma de Minas); o dado esta nas bolhas.
  return semDado;
}

/**
 * Estilo de um municipio. `destacada` (id de REDEC ou null) faz os municipios
 * dela ganharem borda forte e ir para a frente; os demais esmaecem.
 */
export function estiloMunicipio({ camada, linha, redecId, destacada, escuro, maximoConcluidos }) {
  const base = preenchimento(camada, linha, redecId, { escuro, maximoConcluidos });
  // Na camada de REDECs a borda tem a cor da propria REDEC: a divisa entre
  // municipios da mesma REDEC some e a regiao aparece demarcada como um bloco.
  const bordaRedec = camada === 'redecs' && redecId !== null && redecId !== undefined;
  const estilo = bordaRedec
    ? { ...base, color: corRedec(redecId, escuro), weight: 1, opacity: 0.9 }
    : { ...base, color: tom(BORDA, escuro), weight: 0.6, opacity: 1 };

  if (destacada === null || destacada === undefined) {
    return estilo;
  }

  if (redecId === destacada) {
    return { ...estilo, color: tom(BORDA_DESTAQUE, escuro), weight: 2, frente: true };
  }

  return { ...estilo, fillOpacity: estilo.fillOpacity * FATOR_FORA_DO_DESTAQUE };
}
