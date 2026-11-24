<template>
  <RelatorioSecao rotulo="Evolução" titulo="Capacitações por ano" subtitulo="Turmas pelo ano de início e participantes pelo ano de referência">
    <p v-if="porAno.length === 0" class="rc-vazio">Sem capacitações realizadas: nenhuma turma com participante no recorte.</p>
    <div v-else class="rc-colunas">
      <figure v-for="serie in series" :key="serie.chave">
        <p class="rc-subtitulo">
          <span class="rc-serie"><span class="rc-amostra" :style="{ backgroundColor: serie.cor }"></span>{{ serie.nome }}</span>
        </p>
        <svg class="rc-grafico" :viewBox="`0 0 ${LARGURA} ${ALTURA}`" role="img" :aria-label="serie.descricao">
          <line x1="0" :x2="LARGURA" :y1="BASE" :y2="BASE" stroke="#cbd5e1" stroke-width="1" />
          <g v-for="coluna in serie.colunas" :key="coluna.ano">
            <path v-if="coluna.d" :d="coluna.d" :fill="serie.cor" />
            <text :x="coluna.centro" :y="coluna.topo - 4" text-anchor="middle" font-size="10" font-weight="700" fill="#0f172a">{{ formatarNumero(coluna.valor) }}</text>
            <text :x="coluna.centro" :y="BASE + 13" text-anchor="middle" font-size="9.5" fill="#64748b">{{ coluna.ano }}</text>
          </g>
        </svg>
      </figure>
    </div>
  </RelatorioSecao>
</template>

<script setup>
/**
 * Serie anual do painel (porAno, crescente) para o papel: as duas grandezas
 * tem ordens diferentes, entao em vez do eixo duplo da tela vao dois graficos
 * lado a lado, cada um com a sua escala e o valor escrito no topo de cada
 * coluna (poucos anos: o numero dispensa eixo). Cores iguais as do painel.
 */
import { computed } from 'vue';
import RelatorioSecao from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioSecao.vue';
import { arredondar, colunaArredondada } from '@/Composables/treinamento/graficosImpressos';
import { COR_CAPACITACOES, COR_INSTITUCIONAL, formatarNumero } from '@/Composables/treinamento/useTemaGrafico';

const props = defineProps({
  porAno: { type: Array, default: () => [] },
});

// Metade da folha (190 mm = 718 px) menos o vao entre as colunas.
const LARGURA = 340;
const ALTURA = 122;
const TOPO = 16;
const BASE = 104;
const LARGURA_MAXIMA_COLUNA = 28;

const SERIES = [
  { chave: 'capacitacoes', nome: 'Turmas por ano de início', cor: COR_CAPACITACOES },
  { chave: 'participantes', nome: 'Participantes por ano de referência', cor: COR_INSTITUCIONAL },
];

const series = computed(() => {
  const faixa = LARGURA / Math.max(1, props.porAno.length);
  const largura = Math.min(LARGURA_MAXIMA_COLUNA, faixa * 0.5);

  return SERIES.map((serie) => {
    const maior = Math.max(1, ...props.porAno.map((ano) => Number(ano[serie.chave] ?? 0)));

    const colunas = props.porAno.map((ano, indice) => {
      const valor = Number(ano[serie.chave] ?? 0);
      const centro = arredondar((indice + 0.5) * faixa);
      const topo = arredondar(BASE - (valor / maior) * (BASE - TOPO));

      return {
        ano: ano.ano,
        valor,
        centro,
        topo,
        d: valor > 0 ? colunaArredondada(arredondar(centro - largura / 2), topo, arredondar(largura), BASE) : '',
      };
    });

    return {
      ...serie,
      colunas,
      descricao: `${serie.nome}: ${colunas.map((c) => `${c.ano}, ${formatarNumero(c.valor)}`).join('; ')}`,
    };
  });
});
</script>
