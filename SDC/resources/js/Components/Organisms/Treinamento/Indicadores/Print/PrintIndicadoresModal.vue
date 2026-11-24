<template>
  <BasePrintModal
    :show="aberto"
    title="Relatório do Painel de Capacitações"
    :document-title="tituloDocumento"
    @close="$emit('close')"
  >
    <article v-if="relatorio" class="rc-doc">
      <!-- A janela de impressao copia so este HTML: o estilo do relatorio vai dentro dele. -->
      <component :is="'style'">{{ ESTILO }}</component>

      <header class="rc-cab">
        <img class="rc-cab-logo" :src="LOGO" alt="Defesa Civil de Minas Gerais">
        <div class="rc-cab-texto">
          <p class="rc-cab-org">Governo do Estado de Minas Gerais · Coordenadoria Estadual de Defesa Civil</p>
          <p class="rc-cab-org">Diretoria de Educação em Proteção e Defesa Civil</p>
          <h1 class="rc-cab-titulo">Painel de Capacitações</h1>
        </div>
        <p class="rc-cab-gerado">Gerado em<strong>{{ geradoEm }}</strong></p>
      </header>
      <p class="rc-filtros"><strong>Filtros aplicados:</strong> {{ filtros || 'nenhum (todas as capacitações registradas)' }}</p>

      <!-- Na ordem do painel; cada bloco com o rotulo e o titulo que tem na tela. -->
      <RelatorioSecao rotulo="Visão geral" titulo="Totais do recorte" subtitulo="Participações por situação e alcance das capacitações">
        <div class="rc-kpis">
          <div class="rc-kpi rc-kpi--destaque">
            <p class="rc-kpi-rotulo">Participantes</p>
            <p class="rc-kpi-valor">{{ formatarNumero(kpis.total_participantes) }}</p>
            <p class="rc-kpi-detalhe">participações no recorte</p>
          </div>
          <div v-for="item in totaisSituacao" :key="item.chave" class="rc-kpi">
            <p class="rc-kpi-rotulo"><span class="rc-amostra" :style="{ backgroundColor: item.cor }"></span>{{ item.nome }}</p>
            <p class="rc-kpi-valor">{{ formatarNumero(item.total) }}</p>
            <p class="rc-kpi-detalhe">{{ item.detalhe }}</p>
          </div>
          <div v-for="item in totaisAlcance" :key="item.rotulo" class="rc-kpi">
            <p class="rc-kpi-rotulo">{{ item.rotulo }}</p>
            <p class="rc-kpi-valor">{{ formatarNumero(item.valor) }}</p>
            <p class="rc-kpi-detalhe">{{ item.detalhe }}</p>
          </div>
        </div>
      </RelatorioSecao>

      <RelatorioSecao rotulo="Perfil" titulo="Perfil do público" subtitulo="Sexo e faixa etária informados na inscrição">
        <p v-if="!Number(kpis.total_participantes)" class="rc-vazio">Sem participantes no recorte.</p>
        <div v-else class="rc-colunas">
          <div>
            <h3 class="rc-subtitulo">Sexo · {{ rotuloContagem(kpis.total_participantes, 'participante', 'participantes') }}</h3>
            <RelatorioBarras modo="parte" :linhas="linhasSexo" largura-rotulo="30%" largura-valor="27%" />
          </div>
          <div>
            <h3 class="rc-subtitulo">Faixa etária · idade na data da inscrição</h3>
            <RelatorioBarras modo="parte" :linhas="linhasFaixaEtaria" largura-rotulo="30%" largura-valor="27%" />
          </div>
        </div>
      </RelatorioSecao>

      <RelatorioCursos :por-curso="relatorio.porCurso ?? []" />
      <RelatorioGraficoMensal :por-mes="relatorio.porMes ?? []" />
      <RelatorioGraficoAnual :por-ano="relatorio.porAno ?? []" />
      <RelatorioSatisfacao :satisfacao="relatorio.satisfacao" :comentarios="relatorio.comentariosRecentes ?? []" />
      <RelatorioCobertura :kpis="kpis" :por-redec="relatorio.porRedec ?? []" />
      <RelatorioMapaCobertura
        :features="features"
        :status="statusMalha"
        :mapa="relatorio.mapa ?? []"
        :sem-municipio="relatorio.semMunicipio ?? { participantes: 0, capacitacoes: 0 }"
      />
      <RelatorioDetalhamento :linhas="relatorio.linhas ?? []" />

      <RelatorioSecao rotulo="Catálogo" titulo="Pessoas por curso" subtitulo="Pessoas distintas capacitadas em cada curso do catálogo" longa>
        <p v-if="linhasPessoasPorCurso.length === 0" class="rc-vazio">Nenhum curso no recorte: não há capacitados para os filtros escolhidos.</p>
        <RelatorioBarras
          v-else
          numerada
          :cabecalho="{ rotulo: 'Curso', valor: 'Pessoas' }"
          :linhas="linhasPessoasPorCurso"
          :cor="COR_PESSOAS_CURSO"
          largura-rotulo="48%"
          largura-valor="13%"
        />
      </RelatorioSecao>

      <RelatorioSecao rotulo="Território" titulo="Pessoas por município" subtitulo="Pessoas distintas por município onde elas atuam ou residem" longa>
        <p v-if="linhasPessoasPorMunicipio.length === 0" class="rc-vazio">Nenhum município no recorte: não há capacitados para os filtros escolhidos.</p>
        <RelatorioBarras
          v-else
          numerada
          :cabecalho="{ rotulo: 'Município', valor: 'Pessoas' }"
          :linhas="linhasPessoasPorMunicipio"
          :cor="COR_PESSOAS_MUNICIPIO"
          largura-rotulo="48%"
          largura-valor="13%"
        />
      </RelatorioSecao>

      <RelatorioSecao rotulo="Ranking" titulo="Municípios e REDECs com mais capacitados" subtitulo="Os 20 municípios com mais participantes e as REDECs por participantes e turmas">
        <div class="rc-colunas">
          <div>
            <h3 class="rc-subtitulo">Municípios com mais capacitados</h3>
            <p v-if="linhasRankingMunicipios.length === 0" class="rc-vazio">Nenhum participante com município de referência no recorte.</p>
            <RelatorioBarras
              v-else
              numerada
              :cabecalho="{ rotulo: 'Município', valor: 'Partic.' }"
              :linhas="linhasRankingMunicipios"
              :cor="COR_RANKING_MUNICIPIOS"
              largura-rotulo="56%"
              largura-valor="15%"
            />
          </div>
          <div>
            <h3 class="rc-subtitulo">REDECs com mais capacitados</h3>
            <p v-if="linhasRankingRedecs.length === 0" class="rc-vazio">Os participantes do recorte não estão ligados a uma REDEC.</p>
            <RelatorioBarras
              v-else
              numerada
              :cabecalho="{ rotulo: 'REDEC', valor: 'Partic.' }"
              :linhas="linhasRankingRedecs"
              :cor="COR_RANKING_REDECS"
              largura-rotulo="56%"
              largura-valor="15%"
            />
          </div>
        </div>
      </RelatorioSecao>
    </article>
  </BasePrintModal>
</template>

<script setup>
/**
 * Relatorio do painel de Capacitacoes, salvo em PDF pela impressao do
 * navegador: o painel inteiro, na ordem da tela e no recorte dos filtros.
 *
 * `relatorio` e a prop lazy do servidor (IndicadoresConsulta::relatorio, os
 * mesmos metodos da tela, tabela sem paginar) e `filtros` o texto do recorte.
 * Aqui so se desenha. Graficos em HTML e SVG feitos para o papel (sem
 * ApexCharts, que sai cortado ou em branco na impressao), nas cores do painel;
 * o mapa e um SVG estatico da malha municipal. Sempre claro.
 *
 * A janela de impressao do BasePrintModal copia so o HTML do conteudo, sem o
 * CSS da aplicacao: o estilo (relatorioIndicadores.css) vai num <style> dentro
 * do proprio documento. O modal so abre com a malha do mapa resolvida, porque
 * no celular ele imprime assim que abre.
 */
import { computed, nextTick, ref, watch } from 'vue';
import BasePrintModal from '@/Components/Organisms/Print/BasePrintModal.vue';
import RelatorioBarras from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioBarras.vue';
import RelatorioCobertura from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioCobertura.vue';
import RelatorioCursos from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioCursos.vue';
import RelatorioDetalhamento from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioDetalhamento.vue';
import RelatorioGraficoAnual from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioGraficoAnual.vue';
import RelatorioGraficoMensal from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioGraficoMensal.vue';
import RelatorioMapaCobertura from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioMapaCobertura.vue';
import RelatorioSatisfacao from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioSatisfacao.vue';
import RelatorioSecao from '@/Components/Organisms/Treinamento/Indicadores/Print/RelatorioSecao.vue';
import ESTILO from '@/Components/Organisms/Treinamento/Indicadores/Print/relatorioIndicadores.css?raw';
import { rankingDeRedecs } from '@/Composables/treinamento/derivadosIndicadores';
import { useMalhaMunicipal } from '@/Composables/treinamento/useMalhaMunicipal';
import {
  COR_INSTITUCIONAL, COR_NAO_INFORMADO, SEXOS, SITUACOES, formatarDecimal, formatarNumero, rotuloContagem,
} from '@/Composables/treinamento/useTemaGrafico';

const props = defineProps({
  show: { type: Boolean, default: false },
  relatorio: { type: Object, default: null },
  filtros: { type: String, default: '' },
});

defineEmits(['close']);

const LOGO = '/imgs/logo-defesa-civil.webp';

// Cores das barras das listas no painel (bg-blue-500 e bg-emerald-500).
const COR_PESSOAS_CURSO = '#3b82f6';
const COR_PESSOAS_MUNICIPIO = '#10b981';
const COR_RANKING_MUNICIPIOS = '#10b981';
const COR_RANKING_REDECS = '#3b82f6';

const { features, status: statusMalha } = useMalhaMunicipal();

// So abre com o documento inteiro desenhado: a malha do mapa chega por fetch
// e, no celular, o BasePrintModal copia o conteudo e imprime ao abrir. O
// nextTick deixa o DOM com o mapa antes de o modal receber o show.
const podeAbrir = computed(() => props.show && Boolean(props.relatorio) && statusMalha.value !== 'carregando');
const aberto = ref(false);

watch(podeAbrir, async (pode) => {
  if (pode) {
    await nextTick();
  }

  aberto.value = podeAbrir.value;
});

const gerado = computed(() => (props.relatorio?.gerado_em ? new Date(props.relatorio.gerado_em) : new Date()));
const geradoEm = computed(() => `${gerado.value.toLocaleDateString('pt-BR')} às ${gerado.value.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}`);
// Vira o nome sugerido do PDF: data local, sem acento.
const tituloDocumento = computed(() => {
  const d = gerado.value;
  const data = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

  return `Painel de Capacitacoes - ${data}`;
});

const kpis = computed(() => props.relatorio?.kpis ?? {});

const totaisSituacao = computed(() => SITUACOES.map((situacao) => ({
  ...situacao,
  total: kpis.value[situacao.chave] ?? 0,
  detalhe: situacao.chave === 'desistentes'
    ? `${formatarDecimal(kpis.value.taxa_desistencia_pct)}% de desistência`
    : `participações ${situacao.chave === 'concluidos' ? 'concluídas' : 'em curso'}`,
})));

const totaisAlcance = computed(() => [
  { rotulo: 'Turmas', valor: kpis.value.total_capacitacoes, detalhe: 'com participante no recorte' },
  {
    rotulo: 'Municípios',
    valor: kpis.value.municipios_atendidos,
    detalhe: `de ${formatarNumero(kpis.value.municipios_total)} de MG (${formatarDecimal(kpis.value.pct_municipios_mg)}%)`,
  },
  {
    rotulo: 'REDECs',
    valor: kpis.value.redecs_atendidas,
    detalhe: `de ${formatarNumero(kpis.value.redecs_total)} (${formatarDecimal(kpis.value.pct_redecs)}%)`,
  },
]);

const linhasSexo = computed(() => SEXOS.map((sexo) => ({
  chave: sexo.chave,
  rotulo: sexo.nome,
  valor: props.relatorio?.porSexo?.[sexo.chave] ?? 0,
  cor: sexo.cor,
})));

// "Nao informado" em cinza, como no painel: nao e uma faixa, e a falta do dado.
const linhasFaixaEtaria = computed(() => (props.relatorio?.porFaixaEtaria ?? []).map((faixa) => ({
  chave: faixa.faixa,
  rotulo: faixa.rotulo,
  valor: faixa.total,
  cor: faixa.faixa === 'nao_informado' ? COR_NAO_INFORMADO : COR_INSTITUCIONAL,
})));

const linhasPessoasPorCurso = computed(() => (props.relatorio?.pessoasPorCurso ?? []).map((linha) => ({
  chave: linha.curso_id ?? 'sem-curso',
  rotulo: linha.nome,
  valor: linha.pessoas,
  detalhe: `${rotuloContagem(linha.municipios, 'município', 'municípios')} · ${rotuloContagem(linha.turmas, 'turma', 'turmas')}`,
})));

const linhasPessoasPorMunicipio = computed(() => (props.relatorio?.pessoasPorMunicipio ?? []).map((linha) => ({
  chave: linha.municipio_id ?? 'sem-municipio',
  rotulo: linha.nome,
  valor: linha.pessoas,
  detalhe: [linha.redec, rotuloContagem(linha.cursos, 'curso', 'cursos')].filter(Boolean).join(' · '),
})));

const linhasRankingMunicipios = computed(() => (props.relatorio?.rankingMunicipios ?? []).map((linha) => ({
  chave: linha.municipio_id,
  rotulo: linha.nome,
  valor: linha.participantes,
  detalhe: [linha.redec, rotuloContagem(linha.capacitacoes, 'turma', 'turmas')].filter(Boolean).join(' · '),
})));

// Mesmo ranking da tela (rankingDeRedecs): so as REDECs com participante.
const linhasRankingRedecs = computed(() => rankingDeRedecs(props.relatorio?.porRedec).map((linha) => ({
  chave: linha.redec_id,
  rotulo: linha.nome,
  valor: linha.participantes,
  detalhe: rotuloContagem(linha.capacitacoes, 'turma', 'turmas'),
})));
</script>
