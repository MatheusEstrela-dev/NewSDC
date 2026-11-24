<template>
  <RelatorioSecao
    rotulo="Território"
    titulo="Cobertura territorial"
    subtitulo="Municípios e REDECs com pelo menos uma participação no recorte"
    longa
  >
    <div class="rc-bloco rc-colunas">
      <div v-for="item in numeros" :key="item.rotulo">
        <h3 class="rc-subtitulo">{{ item.rotulo }}</h3>
        <p class="rc-media">
          <span class="rc-media-valor">{{ formatarNumero(item.atendidos) }}</span>
          <span>de {{ formatarNumero(item.total) }} · <strong>{{ formatarDecimal(item.pct) }}%</strong> {{ item.sufixo }}</span>
        </p>
      </div>
    </div>

    <div class="rc-bloco-tabela">
      <h3 class="rc-subtitulo">Municípios atendidos por REDEC</h3>
      <p class="rc-nota" style="margin-bottom: 1mm;">Trilho claro: tamanho da REDEC em municípios. Parte escura: municípios atendidos.</p>
      <p v-if="porRedec.length === 0" class="rc-vazio">Nenhuma REDEC cadastrada.</p>
      <div v-else class="rc-colunas" style="gap: 6mm;">
        <table v-for="(metade, indice) in metades" :key="indice" class="rc-tab">
          <colgroup>
            <col>
            <col style="width: 30%">
            <col style="width: 17%">
            <col style="width: 12%">
          </colgroup>
          <thead>
            <tr>
              <th>REDEC</th>
              <th></th>
              <th class="rc-num">Municípios</th>
              <th class="rc-num">%</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="redec in metade" :key="redec.redec_id">
              <td>{{ redec.nome }}</td>
              <td>
                <span class="rc-trilho" style="background: transparent;">
                  <span class="rc-barra" :style="{ width: `${redec.larguraTotal}%`, backgroundColor: COR_TRILHO }">
                    <span
                      v-if="redec.larguraAtendidos > 0"
                      class="rc-barra"
                      :style="{ width: `${redec.larguraAtendidos}%`, backgroundColor: COR_ATENDIDOS }"
                    ></span>
                  </span>
                </span>
              </td>
              <td class="rc-num"><strong>{{ formatarNumero(redec.municipios_atendidos) }}</strong> de {{ formatarNumero(redec.municipios_total) }}</td>
              <td class="rc-num">{{ formatarDecimal(redec.larguraAtendidos) }}%</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </RelatorioSecao>
</template>

<script setup>
/**
 * Cobertura territorial do painel para o papel: municipios e REDECs
 * atendidos sobre o total do estado (kpis) e, por REDEC, os municipios
 * atendidos sobre os dela (porRedec, todas as REDECs, na ordem do id). Como
 * na tela, o trilho mostra o tamanho da REDEC na mesma escala para todas e o
 * preenchimento, a parte atendida. As REDECs vao em duas colunas.
 */
import { computed } from 'vue';
import RelatorioSecao from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioSecao.vue';
import { formatarDecimal, formatarNumero, percentual } from '@/Composables/treinamento/useTemaGrafico';

const props = defineProps({
  kpis: { type: Object, default: () => ({}) },
  porRedec: { type: Array, default: () => [] },
});

// Azuis do bloco na tela (bg-blue-100 no trilho, bg-blue-600 nos atendidos).
const COR_TRILHO = '#dbeafe';
const COR_ATENDIDOS = '#2563eb';

const numeros = computed(() => [
  {
    rotulo: 'Municípios atendidos',
    atendidos: props.kpis.municipios_atendidos,
    total: props.kpis.municipios_total,
    pct: props.kpis.pct_municipios_mg,
    sufixo: 'dos municípios de MG',
  },
  {
    rotulo: 'REDECs atendidas',
    atendidos: props.kpis.redecs_atendidas,
    total: props.kpis.redecs_total,
    pct: props.kpis.pct_redecs,
    sufixo: 'das REDECs',
  },
]);

// Mesma escala para todas: a REDEC com mais municipios ocupa a largura toda.
const maiorRedec = computed(() => Math.max(1, ...props.porRedec.map((r) => Number(r.municipios_total ?? 0))));

const linhas = computed(() => props.porRedec.map((r) => ({
  ...r,
  larguraTotal: Math.max(2, percentual(Number(r.municipios_total ?? 0), maiorRedec.value)),
  larguraAtendidos: percentual(Number(r.municipios_atendidos ?? 0), Number(r.municipios_total ?? 0)),
})));

const metades = computed(() => {
  const corte = Math.ceil(linhas.value.length / 2);

  return [linhas.value.slice(0, corte), linhas.value.slice(corte)].filter((metade) => metade.length > 0);
});
</script>
