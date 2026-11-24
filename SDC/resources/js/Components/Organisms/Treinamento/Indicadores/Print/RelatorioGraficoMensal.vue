<template>
  <RelatorioSecao rotulo="Evolução" titulo="Capacitações por mês" :subtitulo="subtitulo">
    <p v-if="semDados" class="rc-vazio">Sem participantes no período: nenhuma participação com referência nos meses exibidos.</p>
    <template v-else>
      <ul class="rc-legenda">
        <li v-for="situacao in SITUACOES" :key="situacao.chave">
          <span class="rc-amostra" :style="{ backgroundColor: situacao.cor }"></span>{{ situacao.nome }}
        </li>
        <li><span class="rc-amostra rc-amostra--linha" :style="{ backgroundColor: COR_CAPACITACOES }"></span>Capacitações no mês</li>
        <li><span class="rc-amostra rc-amostra--traco"></span>Média ponderada de concluídos: {{ formatarDecimal(media) }}/mês</li>
      </ul>

      <svg
        class="rc-grafico"
        style="margin-top: 2mm;"
        :viewBox="`0 0 ${LARGURA} ${ALTURA}`"
        role="img"
        aria-label="Colunas das participações por situação e linha das capacitações em cada mês; os números estão na tabela logo abaixo."
      >
        <!-- Em cima: participacoes por situacao, com a media ponderada de concluidos. -->
        <text x="0" :y="A.topo + 4" font-size="9" font-weight="700" fill="#334155">Participações</text>
        <g v-for="marca in eixoA.marcas" :key="`a${marca}`">
          <line :x1="ESQ" :x2="LARGURA" :y1="yA(marca)" :y2="yA(marca)" :stroke="marca === 0 ? COR_BASE : COR_GRADE" stroke-width="1" />
          <text :x="ESQ - 6" :y="yA(marca) + 3" text-anchor="end" font-size="9" fill="#64748b">{{ formatarNumero(marca) }}</text>
        </g>
        <path v-for="coluna in colunas" :key="coluna.chave" :d="coluna.d" :fill="coluna.cor" />
        <template v-if="media > 0">
          <line :x1="ESQ" :x2="LARGURA" :y1="yA(media)" :y2="yA(media)" stroke="#334155" stroke-width="1" stroke-dasharray="4 3" />
          <text
            :x="ESQ + 4"
            :y="yA(media) - 4"
            font-size="9"
            fill="#334155"
            stroke="#ffffff"
            stroke-width="3"
            paint-order="stroke"
          >Média ponderada {{ formatarDecimal(media) }}</text>
        </template>

        <!-- Embaixo, no mesmo eixo dos meses: capacitacoes (turmas distintas) no mes. -->
        <text x="0" :y="B.topo + 4" font-size="9" font-weight="700" fill="#334155">Capacitações</text>
        <g v-for="marca in eixoB.marcas" :key="`b${marca}`">
          <line :x1="ESQ" :x2="LARGURA" :y1="yB(marca)" :y2="yB(marca)" :stroke="marca === 0 ? COR_BASE : COR_GRADE" stroke-width="1" />
          <text :x="ESQ - 6" :y="yB(marca) + 3" text-anchor="end" font-size="9" fill="#64748b">{{ formatarNumero(marca) }}</text>
        </g>
        <path :d="linhaCapacitacoes" fill="none" :stroke="COR_CAPACITACOES" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
        <circle
          v-for="ponto in pontosCapacitacoes"
          :key="ponto.chave"
          :cx="ponto.x"
          :cy="ponto.y"
          r="3.5"
          :fill="COR_CAPACITACOES"
          stroke="#ffffff"
          stroke-width="1.5"
        />
      </svg>

      <!-- Os numeros de cada mes, coluna a coluna embaixo do grafico (mesma largura de faixa). -->
      <table class="rc-tab rc-tab-meses" style="margin-top: 1mm;">
        <colgroup>
          <col :style="{ width: `${(ESQ / LARGURA) * 100}%` }">
          <col v-for="mes in porMes" :key="mes.mes" :style="{ width: `${(faixa / LARGURA) * 100}%` }">
        </colgroup>
        <thead>
          <tr>
            <th></th>
            <th v-for="mes in porMes" :key="mes.mes">{{ rotuloMes(mes.mes) }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="serie in seriesDaTabela" :key="serie.chave" :class="{ 'rc-total': serie.total }">
            <td>
              <span class="rc-serie">
                <span class="rc-serie-marca">
                  <span v-if="serie.cor" class="rc-amostra" :class="{ 'rc-amostra--linha': serie.linha }" :style="{ backgroundColor: serie.cor }"></span>
                </span>{{ serie.nome }}
              </span>
            </td>
            <td v-for="mes in porMes" :key="mes.mes">{{ formatarNumero(mes[serie.chave]) }}</td>
          </tr>
        </tbody>
      </table>
    </template>
  </RelatorioSecao>
</template>

<script setup>
/**
 * Serie mensal do painel (porMes: 12 meses, vazios com 0) desenhada para o
 * papel. Sem eixo duplo: em cima as colunas por situacao com a linha da media
 * ponderada de concluidos (mesma conta da tela, mediaPonderadaConcluidos) e,
 * embaixo, no mesmo eixo dos meses, a linha das capacitacoes no mes. A tabela
 * logo abaixo traz cada numero, com as colunas alinhadas as faixas do grafico.
 * Cores das series iguais as do painel (useTemaGrafico).
 */
import { computed } from 'vue';
import RelatorioSecao from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioSecao.vue';
import { mediaPonderadaConcluidos } from '@/Composables/treinamento/derivadosIndicadores';
import { arredondar, colunaArredondada, eixoLimpo } from '@/Composables/treinamento/graficosImpressos';
import {
  COR_CAPACITACOES, SITUACOES, formatarDecimal, formatarNumero, rotuloMes,
} from '@/Composables/treinamento/useTemaGrafico';

const props = defineProps({
  porMes: { type: Array, default: () => [] },
});

// Sistema do SVG em px de 96 dpi: 718 de largura = os 190 mm da folha, entao
// 1 unidade e 1 px no papel e o texto sai no tamanho escrito.
const LARGURA = 718;
const ESQ = 104;
const A = { topo: 12, base: 152 };
const B = { topo: 172, base: 222 };
const ALTURA = 228;

const COR_GRADE = '#e2e8f0';
const COR_BASE = '#cbd5e1';
const LARGURA_COLUNA = 11;
const VAO_COLUNAS = 2;

const semDados = computed(() => props.porMes.every((mes) => !Number(mes.participantes)));
const media = computed(() => mediaPonderadaConcluidos(props.porMes));

const subtitulo = computed(() => {
  const periodo = props.porMes.length
    ? `, de ${rotuloMes(props.porMes[0].mes)} a ${rotuloMes(props.porMes[props.porMes.length - 1].mes)}`
    : '';

  return `Participações por situação, capacitações no mês e a média mensal de concluídos, ponderada pelas capacitações${periodo}`;
});

const faixa = computed(() => (LARGURA - ESQ) / Math.max(1, props.porMes.length));
const centro = (indice) => ESQ + (indice + 0.5) * faixa.value;

const eixoA = computed(() => eixoLimpo(Math.max(
  media.value,
  ...props.porMes.flatMap((mes) => SITUACOES.map((situacao) => Number(mes[situacao.chave] ?? 0))),
), 4));
const eixoB = computed(() => eixoLimpo(Math.max(0, ...props.porMes.map((mes) => Number(mes.capacitacoes ?? 0))), 2));

const yA = (valor) => arredondar(A.base - (valor / eixoA.value.teto) * (A.base - A.topo));
const yB = (valor) => arredondar(B.base - (valor / eixoB.value.teto) * (B.base - B.topo));

const colunas = computed(() => {
  const grupo = SITUACOES.length * LARGURA_COLUNA + (SITUACOES.length - 1) * VAO_COLUNAS;

  return props.porMes.flatMap((mes, indice) => SITUACOES.map((situacao, ordem) => ({
    chave: `${mes.mes}-${situacao.chave}`,
    cor: situacao.cor,
    valor: Number(mes[situacao.chave] ?? 0),
    x: arredondar(centro(indice) - grupo / 2 + ordem * (LARGURA_COLUNA + VAO_COLUNAS)),
  })))
    .filter((c) => c.valor > 0)
    .map((c) => ({ ...c, d: colunaArredondada(c.x, yA(c.valor), LARGURA_COLUNA, A.base) }));
});

const pontosCapacitacoes = computed(() => props.porMes.map((mes, indice) => ({
  chave: mes.mes,
  x: arredondar(centro(indice)),
  y: yB(Number(mes.capacitacoes ?? 0)),
})));

const linhaCapacitacoes = computed(() => pontosCapacitacoes.value
  .map((ponto, indice) => `${indice === 0 ? 'M' : 'L'}${ponto.x} ${ponto.y}`)
  .join(''));

const seriesDaTabela = [
  ...SITUACOES.map((situacao) => ({ chave: situacao.chave, nome: situacao.nome, cor: situacao.cor })),
  { chave: 'participantes', nome: 'Participações', total: true },
  { chave: 'capacitacoes', nome: 'Capacitações', cor: COR_CAPACITACOES, linha: true },
];
</script>
