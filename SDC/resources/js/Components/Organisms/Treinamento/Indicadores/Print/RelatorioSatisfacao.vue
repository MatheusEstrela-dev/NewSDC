<template>
  <RelatorioSecao
    rotulo="Satisfação"
    titulo="Satisfação com os cursos"
    subtitulo="Pesquisa dos concluintes: satisfação geral, relevância do conteúdo e sugestões"
    longa
  >
    <p v-if="!satisfacao?.n" class="rc-vazio">Sem avaliações no recorte: nenhum concluinte avaliou os cursos para os filtros escolhidos.</p>
    <template v-else>
      <div class="rc-bloco rc-colunas">
        <div v-for="eixo in eixos" :key="eixo.chave">
          <h3 class="rc-subtitulo">{{ eixo.titulo }}</h3>
          <p class="rc-media">
            <span class="rc-media-valor">{{ mediaOuTraco(eixo.n, eixo.media) }}</span>
            <span>de 5 · {{ rotuloContagem(eixo.n, eixo.singular, eixo.plural) }}</span>
          </p>
          <RelatorioBarras v-if="eixo.n" modo="parte" :linhas="eixo.linhas" largura-rotulo="38%" largura-valor="24%" />
          <p v-else class="rc-vazio">Ainda sem respostas neste recorte.</p>
        </div>
      </div>

      <div class="rc-bloco-tabela">
        <h3 class="rc-subtitulo">{{ porTurma ? 'Média por turma' : 'Média por curso' }}</h3>
        <p v-if="ranking.length === 0" class="rc-vazio">Sem avaliações para comparar.</p>
        <table v-else class="rc-tab">
          <colgroup>
            <col style="width: 6mm">
            <col>
            <col style="width: 17mm">
            <col style="width: 36mm">
            <col style="width: 12mm">
            <col style="width: 17mm">
            <col style="width: 16mm">
          </colgroup>
          <thead>
            <tr>
              <th class="rc-pos">#</th>
              <th>{{ porTurma ? 'Turma' : 'Curso' }}</th>
              <th class="rc-num">Avaliações</th>
              <th>Satisfação (1 a 5)</th>
              <th class="rc-num">Média</th>
              <th class="rc-num">Relevância</th>
              <th class="rc-num">Sugestões</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(linha, indice) in ranking" :key="linha.chave">
              <td class="rc-pos">{{ indice + 1 }}</td>
              <td>{{ linha.nome }}<span v-if="linha.versao" class="rc-selo">{{ linha.versao }}</span></td>
              <td class="rc-num">{{ formatarNumero(linha.n) }}</td>
              <td>
                <span class="rc-trilho">
                  <span
                    v-if="Number(linha.media) > 0"
                    class="rc-barra"
                    :style="{ width: `${(Number(linha.media) / NOTA_MAXIMA) * 100}%`, backgroundColor: COR_MEDIA }"
                  ></span>
                </span>
              </td>
              <td class="rc-num"><strong>{{ mediaOuTraco(linha.n, linha.media) }}</strong></td>
              <td class="rc-num">{{ formatarMedia(linha.media_relevancia) }}</td>
              <td class="rc-num">{{ formatarNumero(linha.comentarios) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="rc-bloco-tabela">
        <h3 class="rc-subtitulo">Sugestões e comentários</h3>
        <p class="rc-nota" style="margin-bottom: 1mm;">{{ notaComentarios }}</p>
        <ol v-if="comentarios.length" class="rc-comentarios">
          <li v-for="comentario in comentarios" :key="comentario.id">
            <p class="rc-comentario-texto">{{ comentario.comentario }}</p>
            <p class="rc-comentario-meta">
              {{ comentario.curso ?? comentario.titulo }}<template v-if="comentario.curso && comentario.titulo !== comentario.curso"> · {{ comentario.titulo }}</template>
              <span v-if="comentario.versao" class="rc-selo">{{ comentario.versao }}</span>
              <template v-if="comentario.data"> · {{ formatarData(comentario.data) }}</template>
            </p>
          </li>
        </ol>
      </div>
    </template>
  </RelatorioSecao>
</template>

<script setup>
/**
 * Satisfacao do painel para o papel: as duas perguntas de nota (media, total
 * e distribuicao por nota, nas cores da escala da tela), a media por curso
 * (por turma quando o recorte e de um curso ou turma) e os comentarios mais
 * recentes, sem autor. A lista completa de comentarios e paginada no painel;
 * o relatorio avisa isso em vez de imprimir todos.
 */
import { computed } from 'vue';
import RelatorioBarras from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioBarras.vue';
import RelatorioSecao from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioSecao.vue';
import { eixosDeSatisfacao, rankingDeSatisfacao } from '@/Composables/treinamento/derivadosIndicadores';
import {
  corDaNota, formatarData, formatarDecimal, formatarNumero, rotuloContagem,
} from '@/Composables/treinamento/useTemaGrafico';

const props = defineProps({
  satisfacao: { type: Object, default: null },
  /** Os mais recentes do recorte (relatorio.comentariosRecentes), sem autor. */
  comentarios: { type: Array, default: () => [] },
});

const NOTA_MAXIMA = 5;

// Ambar das barras de media por curso no painel (bg-amber-500).
const COR_MEDIA = '#f59e0b';

const formatarMedia = (valor) => (valor === null || valor === undefined ? '—' : formatarDecimal(valor));
const mediaOuTraco = (n, valor) => (Number(n) > 0 ? formatarMedia(valor) : '—');

const eixos = computed(() => eixosDeSatisfacao(props.satisfacao).map((eixo) => ({
  ...eixo,
  linhas: eixo.distribuicao.map((nota) => ({
    chave: nota.nota,
    rotulo: nota.rotulo,
    valor: nota.total,
    pct: nota.pct,
    cor: corDaNota(nota.nota),
  })),
})));

// O servidor so manda por_turma quando o recorte tem curso ou turma (a mesma regra da tela).
const porTurma = computed(() => (props.satisfacao?.por_turma ?? []).length > 0);
const ranking = computed(() => rankingDeSatisfacao(props.satisfacao, porTurma.value));

const notaComentarios = computed(() => {
  const total = Number(props.satisfacao?.comentarios_total ?? 0);
  const quantos = props.comentarios.length;

  if (total === 0 || quantos === 0) {
    return 'Nenhuma sugestão escrita neste recorte.';
  }

  return quantos < total
    ? `Os ${formatarNumero(quantos)} comentários mais recentes de ${formatarNumero(total)} no recorte, sem identificação do autor. A lista completa está no painel, em Satisfação, no botão "Ver todos os comentários".`
    : `${total === 1 ? 'O único comentário' : `Todos os ${formatarNumero(total)} comentários`} do recorte, sem identificação do autor.`;
});
</script>
