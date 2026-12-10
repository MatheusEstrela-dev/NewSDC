import { computed, markRaw, onBeforeUnmount, onMounted, ref, toValue } from 'vue';
import { useMalhaMunicipal } from '@/Composables/treinamento/useMalhaMunicipal';
import { contornoDaMalha } from '@/Composables/treinamento/camadasMapaIndicadores';
import {
  agregarPorMunicipio,
  estiloDaPilula,
  faixaCindec,
  indexarMalha,
  leituraValida,
  municipioDaEstacao,
  situacaoDoMunicipio,
  textoDoRotulo,
} from '@/Composables/meteorologia/chuvaPorMunicipio';

/** Prefixo dos ids de municipio no MapaLeaflet: nao colide com id de feicao de risco. */
export const PREFIXO_MUNICIPIO = 'mun-';

/*
 * Tracos, do mais fino ao mais grosso: divisa municipal, contorno da REDEC e
 * contorno do estado -- a hierarquia do painel CINDEC (municipio fino, regional
 * grosso e escuro). Literal, e nao var(--...): vai para atributo SVG do
 * Leaflet, onde variavel CSS nao resolve.
 */
const TRACO = {
  claro: { divisa: '#94a3b8', redec: '#111827', estado: '#0f172a' },
  escuro: { divisa: '#4b5563', redec: '#e5e7eb', estado: '#f8fafc' },
};

/*
 * Preenchimento. A chuva usa a escala azul do CINDEC, a mesma da pilula, com
 * opacidade para o fundo seguir legivel. "Sem chuva" (zero MEDIDO) e um veu
 * claro, distinto do "sem estacao" (so contorno); "sem leitura" e cinza.
 */
const PREENCHIMENTO = {
  claro: { semChuva: '#ffffff', semChuvaOpacidade: 0.55 },
  escuro: { semChuva: '#cbd5e1', semChuvaOpacidade: 0.12 },
};
const OPACIDADE_CHUVA = 0.6;
const OPACIDADE_SEM_LEITURA = 0.45;

/**
 * Mapa de chuva por municipio (issue #89).
 *
 * Recebe as estacoes JA filtradas pela pagina (rede e busca), para a camada de
 * municipios responder ao mesmo filtro da tabela.
 *
 * @param {object} opcoes
 * @param {import('vue').MaybeRefOrGetter<Array>} opcoes.estacoes
 * @param {import('vue').Ref<boolean>} opcoes.escuro
 * @param {import('vue').MaybeRefOrGetter<Record<string, {nome: string, redec: ?number}>>} opcoes.territorio
 * @param {(classe: string) => string} opcoes.corDaClasse
 * @param {(classe: string) => string} opcoes.rotuloDaClasse
 * @param {(valor: unknown) => string} opcoes.formatarMm
 * @param {(valor: unknown) => string} opcoes.formatarDataHora
 */
export function useChuvaPorMunicipio({
  estacoes, escuro, territorio, corDaClasse, rotuloDaClasse, formatarMm, formatarDataHora,
}) {
  const { features, status: statusMalha } = useMalhaMunicipal();

  // Relogio da tolerancia: sem ele, uma leitura que envelhece com a tela aberta
  // seguiria pintando o municipio ate o proximo reload de props.
  const agora = ref(Date.now());
  let relogio = null;

  onMounted(() => {
    relogio = setInterval(() => {
      agora.value = Date.now();
    }, 60_000);
  });

  onBeforeUnmount(() => clearInterval(relogio));

  const indice = computed(() => indexarMalha(features.value));

  // Por coordenada: a estacao nao se move, e o ray casting roda uma vez so.
  // Recriado junto com o indice, porque o resultado depende da malha.
  const cacheDePosicao = computed(() => {
    void indice.value;

    return new Map();
  });

  const agregado = computed(() => agregarPorMunicipio(toValue(estacoes), indice.value, {
    agora: agora.value,
    cache: cacheDePosicao.value,
  }));

  const tracos = computed(() => (escuro.value ? TRACO.escuro : TRACO.claro));

  function municipioDe(estacao) {
    return municipioDaEstacao(estacao, indice.value, cacheDePosicao.value);
  }

  function nomeDoMunicipio(ibge) {
    return toValue(territorio)?.[ibge]?.nome ?? agregado.value.get(ibge)?.nome ?? `IBGE ${ibge}`;
  }

  function rotuloDaSituacao(situacao) {
    return {
      sem_estacao: 'Sem estação',
      sem_leitura: 'Sem leitura recente',
      sem_chuva: 'Sem chuva (0 mm medido)',
    }[situacao] ?? 'Com chuva';
  }

  function estiloDoMunicipio(situacao, municipio) {
    const base = { color: tracos.value.divisa, weight: 0.6, opacity: 0.9, fill: true };
    const veu = escuro.value ? PREENCHIMENTO.escuro : PREENCHIMENTO.claro;

    // Fill ligado com opacidade zero, e nao `fill: false`: sem preenchimento o
    // clique so pegaria no traco, e o municipio sem estacao nao abriria popup.
    if (situacao === 'sem_estacao') {
      return { ...base, fillColor: tracos.value.divisa, fillOpacity: 0 };
    }

    if (situacao === 'sem_leitura') {
      return { ...base, fillColor: corDaClasse('desconhecido'), fillOpacity: OPACIDADE_SEM_LEITURA };
    }

    if (situacao === 'sem_chuva') {
      return { ...base, fillColor: veu.semChuva, fillOpacity: veu.semChuvaOpacidade };
    }

    return { ...base, fillColor: faixaCindec(municipio.maior.precipitacao).fundo, fillOpacity: OPACIDADE_CHUVA };
  }

  function popupDoMunicipio(ibge, municipio, situacao) {
    const redec = toValue(territorio)?.[ibge]?.redec;
    const linhas = [];

    if (redec) {
      linhas.push({ rotulo: 'REDEC', valor: redec });
    }

    linhas.push({ rotulo: 'Situação', valor: rotuloDaSituacao(situacao) });

    if (municipio?.maior) {
      linhas.push(
        { rotulo: 'Chuva 24h (maior)', valor: formatarMm(municipio.maior.precipitacao) },
        { rotulo: 'Nível', valor: rotuloDaClasse(situacao) },
        { rotulo: 'Estação', valor: `${municipio.maior.nome_estacao} (${municipio.maior.rede})` },
        { rotulo: 'Medido em', valor: formatarDataHora(municipio.maior.medido_em) },
      );
    }

    if (municipio) {
      linhas.push({ rotulo: 'Estações', valor: `${municipio.total} (${municipio.comLeitura} com leitura recente)` });
    }

    return { titulo: nomeDoMunicipio(ibge), linhas };
  }

  // Um poligono por municipio, com id estavel e a MESMA feature da malha: entre
  // atualizacoes o MapaLeaflet so restiliza, sem recriar 853 camadas.
  const poligonosMunicipios = computed(() => {
    const municipios = [];

    indice.value.forEach(({ ibge, feature }) => {
      const municipio = agregado.value.get(ibge);
      const situacao = situacaoDoMunicipio(municipio);

      municipios.push({
        id: `${PREFIXO_MUNICIPIO}${ibge}`,
        geojson: feature,
        estilo: estiloDoMunicipio(situacao, municipio),
        popup: popupDoMunicipio(ibge, municipio, situacao),
      });
    });

    return municipios;
  });

  /*
   * Contorno de cada REDEC, juntando os municipios dela no cliente (o mesmo
   * algoritmo do contorno do estado: divisa usada por um municipio so do grupo
   * e borda do grupo). Geometria calculada uma vez por malha e territorio, e
   * marcada raw: so o estilo muda com o tema.
   */
  const geometriasRedec = computed(() => {
    const mapa = toValue(territorio) ?? {};
    const grupos = new Map();

    features.value.forEach((feature) => {
      const redec = mapa[String(feature?.properties?.codarea)]?.redec;

      if (!redec) {
        return;
      }

      if (!grupos.has(redec)) {
        grupos.set(redec, []);
      }

      grupos.get(redec).push(feature);
    });

    return [...grupos.entries()]
      .map(([redec, grupo]) => ({ redec, contorno: contornoDaMalha(grupo) }))
      .filter((item) => item.contorno)
      .map((item) => ({ redec: item.redec, contorno: markRaw(item.contorno) }));
  });

  const geometriaEstado = computed(() => {
    const contorno = contornoDaMalha(features.value);

    return contorno ? markRaw(contorno) : null;
  });

  // Nao interativos: o clique passa para o municipio de baixo.
  const contornos = computed(() => {
    const linhas = geometriasRedec.value.map(({ redec, contorno }) => ({
      id: `redec-${redec}`,
      geojson: contorno,
      estilo: { color: tracos.value.redec, weight: 1.4, opacity: 0.9, fill: false, interactive: false },
    }));

    if (geometriaEstado.value) {
      linhas.push({
        id: 'contorno-mg',
        geojson: geometriaEstado.value,
        estilo: { color: tracos.value.estado, weight: 2, opacity: 1, fill: false, interactive: false },
      });
    }

    return linhas;
  });

  // Rotulo so onde choveu: escrever "0.0" em 800 municipios esconderia os que importam.
  const rotulosMunicipios = computed(() => {
    const rotulos = [];

    agregado.value.forEach((municipio, ibge) => {
      const valor = Number(municipio.maior?.precipitacao);
      const posicao = indice.value.get(ibge)?.rotulo;

      if (!municipio.maior || !(valor > 0) || !posicao) {
        return;
      }

      const { fundo, texto } = estiloDaPilula(valor);

      rotulos.push({
        id: ibge,
        latitude: posicao.lat,
        longitude: posicao.lon,
        texto: textoDoRotulo(valor),
        prioridade: valor,
        fundo,
        cor: texto,
      });
    });

    return rotulos;
  });

  /**
   * Total de estacoes e quantas tem leitura recente, por rede. Rede com
   * estacoes e nenhuma leitura recente esta parada: o aviso sobre o mapa nasce
   * daqui, e nao do card de estatisticas.
   */
  function frescorPorRede(lista) {
    const porRede = {};

    lista.forEach((estacao) => {
      porRede[estacao.rede] ??= { total: 0, recentes: 0 };
      porRede[estacao.rede].total += 1;

      if (leituraValida(estacao, agora.value)) {
        porRede[estacao.rede].recentes += 1;
      }
    });

    return porRede;
  }

  return {
    statusMalha,
    poligonosMunicipios,
    contornos,
    rotulosMunicipios,
    municipioDe,
    nomeDoMunicipio,
    frescorPorRede,
    agora,
  };
}
