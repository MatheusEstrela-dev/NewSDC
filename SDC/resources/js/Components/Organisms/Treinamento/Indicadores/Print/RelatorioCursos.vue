<template>
  <RelatorioSecao
    rotulo="Cursos"
    titulo="Participação por curso"
    subtitulo="Participantes, situação, desistência, satisfação e relevância de cada curso do catálogo, os de mais participantes primeiro"
    longa
  >
    <p v-if="cursos.length === 0" class="rc-vazio">Nenhum curso com participante: não há participações para os filtros escolhidos.</p>
    <template v-else>
      <ul class="rc-legenda" style="margin-bottom: 1.5mm;">
        <li v-for="situacao in SITUACOES" :key="situacao.chave">
          <span class="rc-amostra" :style="{ backgroundColor: situacao.cor }"></span>{{ situacao.nome }}
        </li>
        <li>Satisfação e relevância: média de 1 a 5 (traço = sem resposta)</li>
      </ul>

      <table class="rc-tab">
        <colgroup>
          <col style="width: 5mm">
          <col>
          <col style="width: 11mm">
          <col style="width: 11mm">
          <col style="width: 11mm">
          <col style="width: 11mm">
          <col style="width: 20mm">
          <col style="width: 12mm">
          <col style="width: 11mm">
          <col style="width: 10mm">
          <col style="width: 10mm">
          <col style="width: 12mm">
        </colgroup>
        <thead>
          <tr>
            <th class="rc-pos">#</th>
            <th>Curso</th>
            <th class="rc-num">Partic.</th>
            <th class="rc-num">Concl.</th>
            <th class="rc-num">Em and.</th>
            <th class="rc-num">Desist.</th>
            <th>Situação</th>
            <th class="rc-num">Desist. %</th>
            <th class="rc-num">Satisf.</th>
            <th class="rc-num">Relev.</th>
            <th class="rc-num">Aval.</th>
            <th class="rc-num">Coment.</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(curso, indice) in cursos" :key="curso.chave">
            <td class="rc-pos">{{ indice + 1 }}</td>
            <td>
              {{ curso.nome }}
              <span class="rc-detalhe">{{ rotuloContagem(curso.turmas, 'turma', 'turmas') }}</span>
            </td>
            <td class="rc-num"><strong>{{ formatarNumero(curso.participantes) }}</strong></td>
            <td v-for="situacao in SITUACOES" :key="situacao.chave" class="rc-num">{{ formatarNumero(curso[situacao.chave]) }}</td>
            <td>
              <span class="rc-segmentos">
                <span
                  v-for="segmento in curso.segmentos"
                  :key="segmento.chave"
                  class="rc-segmento"
                  :style="{ flex: `0 1 ${segmento.pct}%`, backgroundColor: segmento.cor }"
                ></span>
              </span>
            </td>
            <td class="rc-num">{{ formatarDecimal(curso.taxa_desistencia_pct) }}%</td>
            <td class="rc-num">{{ mediaOuTraco(curso.satisfacao?.n, curso.satisfacao?.media) }}</td>
            <td class="rc-num">{{ mediaOuTraco(curso.satisfacao?.n_relevancia, curso.satisfacao?.media_relevancia) }}</td>
            <td class="rc-num">{{ formatarNumero(curso.satisfacao?.n) }}</td>
            <td class="rc-num">{{ formatarNumero(curso.satisfacao?.comentarios) }}</td>
          </tr>
        </tbody>
      </table>
    </template>
  </RelatorioSecao>
</template>

<script setup>
/**
 * Cards de curso do painel (porCurso: top 15 do servidor, mais participantes
 * primeiro) em forma de tabela para o papel: participantes, as tres situacoes
 * em numero e na barra fina de partes (vao branco entre elas, a mesma conta
 * da barra do card), taxa de desistencia, medias de satisfacao e relevancia e
 * a quantidade de avaliacoes e comentarios.
 */
import { computed } from 'vue';
import RelatorioSecao from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioSecao.vue';
import {
  SITUACOES, formatarDecimal, formatarNumero, percentual, rotuloContagem,
} from '@/Composables/treinamento/useTemaGrafico';

const props = defineProps({
  porCurso: { type: Array, default: () => [] },
});

/** Media com 1 casa, ou traco quando ninguem respondeu (como no card do painel). */
const mediaOuTraco = (n, media) => (Number(n) > 0 && media !== null && media !== undefined ? formatarDecimal(media) : '—');

const cursos = computed(() => props.porCurso.map((curso) => {
  const total = SITUACOES.reduce((soma, situacao) => soma + Number(curso[situacao.chave] ?? 0), 0);

  return {
    ...curso,
    segmentos: SITUACOES
      .map((situacao) => ({ chave: situacao.chave, cor: situacao.cor, pct: percentual(Number(curso[situacao.chave] ?? 0), total) }))
      .filter((segmento) => segmento.pct > 0),
  };
}));
</script>
