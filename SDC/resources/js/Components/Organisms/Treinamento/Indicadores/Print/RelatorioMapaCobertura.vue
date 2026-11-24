<template>
  <RelatorioSecao rotulo="Território" :titulo="camada.titulo" :subtitulo="camada.subtitulo">
    <p v-if="mapa.length === 0" class="rc-vazio">Nenhum município no recorte: não há capacitados com município de realização para os filtros escolhidos.</p>
    <p v-else-if="malha.municipios.length === 0" class="rc-vazio">
      {{ status === 'erro' ? 'Não foi possível carregar os limites municipais; o mapa ficou de fora deste relatório.' : 'Carregando os limites municipais...' }}
    </p>
    <div v-else class="rc-mapa">
      <svg
        class="rc-grafico"
        :viewBox="`0 0 ${malha.largura} ${malha.altura}`"
        role="img"
        aria-label="Mapa de Minas Gerais com os municípios pintados pela cobertura das capacitações; a legenda ao lado explica as cores."
      >
        <!--
          Contorno de Minas: a malha inteira, com traco grosso, por baixo dos
          municipios. Eles cobrem a metade de dentro do traco e sobra so a
          borda do estado. Traco em px de tela (non-scaling-stroke): a mesma
          espessura na previa e no papel.
        -->
        <path
          :d="contorno"
          fill="#ffffff"
          :stroke="COR_CONTORNO"
          stroke-width="3.6"
          stroke-linejoin="round"
          vector-effect="non-scaling-stroke"
        />
        <path
          v-for="municipio in municipios"
          :key="municipio.ibge"
          :d="municipio.d"
          :fill="municipio.cor"
          fill-rule="evenodd"
          stroke="#ffffff"
          stroke-width="0.6"
          stroke-linejoin="round"
          vector-effect="non-scaling-stroke"
        />
      </svg>

      <div>
        <h3 class="rc-subtitulo">Participações concluídas</h3>
        <ul class="rc-mapa-legenda">
          <li v-for="item in legenda" :key="item.rotulo">
            <span class="rc-amostra" :style="{ backgroundColor: item.cor }"></span>
            <span>{{ item.rotulo }}</span>
          </li>
        </ul>

        <div class="rc-fora">
          <h3 class="rc-subtitulo">Fora do mapa</h3>
          <p>
            <strong>{{ formatarNumero(semMunicipio.participantes) }}</strong> participantes em
            <strong>{{ formatarNumero(semMunicipio.capacitacoes) }}</strong> {{ Number(semMunicipio.capacitacoes) === 1 ? 'capacitação' : 'capacitações' }}
          </p>
          <p class="rc-nota" style="margin-top: 0.8mm;">Participações sem município em MG: EAD sem município informado ou pessoa de outro estado.</p>
        </div>
      </div>
    </div>
  </RelatorioSecao>
</template>

<script setup>
/**
 * Camada de cobertura do mapa do painel como imagem estatica de Minas, para
 * o papel: SVG desenhado da malha municipal (projetarMalha), cada municipio
 * pintado pela mesma regra e pelas mesmas cores do mapa da tela no tema
 * claro (corDaCobertura), com a legenda das faixas, "So em andamento" e
 * "Sem participantes". Tile de mapa nao imprime bem, por isso sem Leaflet.
 * A malha chega de fora (o modal espera ela antes de abrir).
 */
import { computed } from 'vue';
import RelatorioSecao from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioSecao.vue';
import { CAMADAS } from '@/Composables/treinamento/camadasMapaIndicadores';
import {
  corDaCobertura, legendaDaCobertura, maximoDeConcluidos, projetarMalha,
} from '@/Composables/treinamento/mapaEstaticoMg';
import { formatarNumero } from '@/Composables/treinamento/useTemaGrafico';

const props = defineProps({
  /** Features da malha (useMalhaMunicipal), marcadas raw. */
  features: { type: Array, default: () => [] },
  /** Estado da malha: 'carregando' | 'pronta' | 'erro'. */
  status: { type: String, default: 'carregando' },
  mapa: { type: Array, default: () => [] },
  semMunicipio: { type: Object, default: () => ({ participantes: 0, capacitacoes: 0 }) },
});

// Borda do estado mais escura que a do mapa interativo: no papel branco nao ha
// tile em volta, e e ela que desenha Minas onde quase tudo e "sem participantes".
const COR_CONTORNO = '#334155';

const camada = CAMADAS.find((c) => c.valor === 'cobertura') ?? CAMADAS[0];

const malha = computed(() => projetarMalha(props.features));
const contorno = computed(() => malha.value.municipios.map((municipio) => municipio.d).join(''));

const maximo = computed(() => maximoDeConcluidos(props.mapa));
const linhaPorIbge = computed(() => new Map(props.mapa.map((linha) => [String(linha.ibge), linha])));

const municipios = computed(() => malha.value.municipios.map((municipio) => ({
  ...municipio,
  cor: corDaCobertura(linhaPorIbge.value.get(municipio.ibge), maximo.value),
})));

const legenda = computed(() => legendaDaCobertura(maximo.value));
</script>
