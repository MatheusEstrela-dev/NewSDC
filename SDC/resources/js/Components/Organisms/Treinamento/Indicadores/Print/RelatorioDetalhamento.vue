<template>
  <RelatorioSecao
    rotulo="Detalhamento"
    :titulo="`Capacitações realizadas (${formatarNumero(linhas.length)})`"
    subtitulo="Uma linha por turma, com município, REDEC, participantes e situação; todas as turmas do recorte, da mais recente para a mais antiga"
    longa
  >
    <p v-if="linhas.length === 0" class="rc-vazio">Nenhuma capacitação no recorte: não há turmas com participante para os filtros escolhidos.</p>
    <table v-else class="rc-tab" style="font-size: 7pt;">
      <colgroup>
        <col>
        <col style="width: 50mm">
        <col style="width: 19mm">
        <col style="width: 9mm">
        <col style="width: 10mm">
        <col style="width: 10mm">
        <col style="width: 10mm">
        <col style="width: 9mm">
        <col style="width: 9mm">
        <col style="width: 11mm">
      </colgroup>
      <thead>
        <tr>
          <th>Capacitação</th>
          <th>Local (município · REDEC · mesorregião)</th>
          <th>Período</th>
          <th class="rc-num">Part.</th>
          <th class="rc-num">Concl.</th>
          <th class="rc-num">Em and.</th>
          <th class="rc-num">Desist.</th>
          <th class="rc-num">Masc.</th>
          <th class="rc-num">Fem.</th>
          <th class="rc-num">Outros / n. inf.</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(linha, indice) in linhas" :key="indice">
          <td>{{ linha.treinamento }}</td>
          <td>
            {{ linha.municipio ?? 'EAD / sem município' }}
            <span v-if="linha.redec || linha.mesorregiao" class="rc-detalhe">{{ [linha.redec, linha.mesorregiao].filter(Boolean).join(' · ') }}</span>
          </td>
          <td>{{ formatarPeriodo(linha.periodo_inicio, linha.periodo_fim) }}</td>
          <td class="rc-num"><strong>{{ formatarNumero(linha.participantes) }}</strong></td>
          <td class="rc-num">{{ formatarNumero(linha.concluidos) }}</td>
          <td class="rc-num">{{ formatarNumero(linha.em_andamento) }}</td>
          <td class="rc-num">{{ formatarNumero(linha.desistentes) }}</td>
          <td class="rc-num">{{ formatarNumero(linha.masculino) }}</td>
          <td class="rc-num">{{ formatarNumero(linha.feminino) }}</td>
          <td class="rc-num">{{ formatarNumero(naoInformado(linha)) }}</td>
        </tr>
      </tbody>
    </table>
  </RelatorioSecao>
</template>

<script setup>
/**
 * Tabela detalhada do painel com TODAS as turmas do recorte (relatorio.linhas,
 * sem paginar), as mesmas linhas da planilha CSV. Municipio, REDEC e
 * mesorregiao dividem a coluna Local (em duas linhas) para a tabela caber na
 * folha em pe. O cabecalho da tabela se repete em cada pagina impressa.
 */
import RelatorioSecao from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioSecao.vue';
import { naoInformado } from '@/Composables/treinamento/exportarIndicadoresCsv';
import { formatarNumero, formatarPeriodo } from '@/Composables/treinamento/useTemaGrafico';

defineProps({
  linhas: { type: Array, default: () => [] },
});
</script>
