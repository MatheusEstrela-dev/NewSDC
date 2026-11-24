<template>
  <table class="rc-tab">
    <colgroup>
      <col v-if="numerada" style="width: 6mm">
      <col :style="{ width: larguraRotulo }">
      <col>
      <col :style="{ width: larguraValor }">
    </colgroup>
    <thead v-if="cabecalho">
      <tr>
        <th v-if="numerada" class="rc-pos">#</th>
        <th>{{ cabecalho.rotulo }}</th>
        <th></th>
        <th class="rc-num">{{ cabecalho.valor }}</th>
      </tr>
    </thead>
    <tbody>
      <tr v-for="(linha, indice) in desenhadas" :key="linha.chave">
        <td v-if="numerada" class="rc-pos">{{ indice + 1 }}</td>
        <td>
          {{ linha.rotulo }}<span v-if="linha.selo" class="rc-selo">{{ linha.selo }}</span><span v-if="linha.detalhe" class="rc-detalhe rc-detalhe--linha">{{ linha.detalhe }}</span>
        </td>
        <td>
          <span class="rc-trilho">
            <span v-if="linha.largura > 0" class="rc-barra" :style="{ width: `${linha.largura}%`, backgroundColor: linha.cor ?? cor }"></span>
          </span>
        </td>
        <td class="rc-num">
          <strong>{{ linha.texto ?? formatarNumero(linha.valor) }}</strong><template v-if="modo === 'parte'"> ({{ formatarDecimal(linha.pct) }}%)</template>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
/**
 * Barras horizontais do relatorio impresso, uma por linha de tabela (a lista
 * longa quebra entre paginas sem cortar barra). Serve ao perfil, as notas da
 * satisfacao, as listas de pessoas e aos rankings: quem chama monta as
 * linhas, aqui so se desenha. Valor zero nao desenha barra.
 */
import { computed } from 'vue';
import { COR_INSTITUCIONAL, formatarDecimal, formatarNumero, percentual } from '@/Composables/treinamento/useTemaGrafico';

const props = defineProps({
  /** [{ chave, rotulo, valor, detalhe?, selo?, texto?, cor?, pct? }] na ordem de exibicao. */
  linhas: { type: Array, default: () => [] },
  /**
   * parte: a barra e a fatia do total, e o numero leva o percentual (o `pct`
   * do servidor, quando vier); ranking: a maior linha ocupa a largura toda;
   * escala: a barra e o valor sobre `maximo` (nota de 1 a 5, por exemplo).
   */
  modo: { type: String, default: 'ranking', validator: (valor) => ['parte', 'ranking', 'escala'].includes(valor) },
  maximo: { type: Number, default: null },
  cor: { type: String, default: COR_INSTITUCIONAL },
  numerada: { type: Boolean, default: false },
  /** { rotulo, valor }: titulos das colunas; sem ele a tabela vai sem cabecalho. */
  cabecalho: { type: Object, default: null },
  larguraRotulo: { type: String, default: '34%' },
  larguraValor: { type: String, default: '20%' },
});

const total = computed(() => props.linhas.reduce((soma, linha) => soma + Number(linha.valor ?? 0), 0));
const maior = computed(() => Math.max(0, ...props.linhas.map((linha) => Number(linha.valor ?? 0))));
const base = computed(() => (props.modo === 'escala' ? Number(props.maximo ?? 0) : maior.value));

const desenhadas = computed(() => props.linhas.map((linha) => {
  const valor = Number(linha.valor ?? 0);
  const pct = linha.pct ?? percentual(valor, total.value);
  const largura = props.modo === 'parte' ? pct : (base.value > 0 ? (valor / base.value) * 100 : 0);

  return { ...linha, valor, pct, largura: Math.min(100, Math.max(0, largura)) };
}));
</script>
