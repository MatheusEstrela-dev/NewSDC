<template>
  <section id="biblioteca" class="min-w-0 scroll-mt-24 space-y-4" aria-labelledby="biblioteca-titulo">
    <header class="min-w-0">
      <p class="mb-1 text-xs font-semibold uppercase tracking-wider text-blue-600 dark:text-blue-400">Integração de Saberes</p>
      <h2 id="biblioteca-titulo" class="text-base font-semibold text-slate-900 dark:text-slate-100">Biblioteca</h2>
      <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Visualizações e downloads dos materiais, por município e por tipo</p>
      <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
        {{ textoPeriodo }} Os filtros de curso, situação e modalidade não se aplicam à Biblioteca.
      </p>
    </header>

    <StatCardsGrid>
      <StatCard title="Downloads" :value="biblioteca.totais.downloads" variant="success" :icon="DownloadIcon" />
      <StatCard title="Visualizações" :value="biblioteca.totais.visualizacoes" variant="info" :icon="EyeIcon" />
      <StatCard title="Materiais acessados" :value="biblioteca.totais.materiais" variant="warning" :icon="BookOpenIcon" />
      <StatCard title="Municípios alcançados" :value="biblioteca.totais.municipios" variant="info" :icon="MapIcon" />
    </StatCardsGrid>

    <TabelaContagemPainel
      class="min-w-0"
      rotulo="Ranking"
      titulo="Materiais mais baixados"
      subtitulo="Os 20 materiais com mais downloads; retirados continuam no histórico"
      :icone="BookOpenIcon"
      :colunas="COLUNAS_MATERIAL"
      :linhas="linhasRanking"
      vazio-titulo="Nenhum acesso no recorte"
      vazio-ajuda="Não há visualizações nem downloads para o período escolhido."
    />

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
      <TabelaContagemPainel
        class="min-w-0 xl:col-span-2"
        rotulo="Território"
        titulo="Por município"
        subtitulo="Município do cadastro de quem acessou"
        :icone="MapIcon"
        :colunas="COLUNAS_MUNICIPIO"
        :linhas="biblioteca.por_municipio"
        vazio-titulo="Nenhum município no recorte"
      />
      <TabelaContagemPainel
        class="min-w-0"
        rotulo="Acervo"
        titulo="Por tipo"
        subtitulo="Downloads por tipo de material"
        :icone="BookOpenIcon"
        :colunas="COLUNAS_TIPO"
        :linhas="biblioteca.por_tipo"
        vazio-titulo="Nenhum tipo no recorte"
      />
    </div>
  </section>
</template>

<script setup>
/**
 * Secao "Biblioteca" do painel de indicadores das Capacitacoes. Todo numero
 * vem pronto do servidor (IndicadoresBibliotecaService); aqui so se desenha.
 * O unico filtro que vale e o ano do painel (um ano = 01/01 a 31/12; todos os
 * anos = sem periodo). O id="biblioteca" e a ancora do botao da Biblioteca.
 */
import { computed } from 'vue';
import StatCardsGrid from '@/Components/Molecules/Statistics/StatCardsGrid.vue';
import StatCard from '@/Components/Molecules/Statistics/StatCard.vue';
import TabelaContagemPainel from '@/Components/Organisms/Treinamento/Indicadores/TabelaContagemPainel.vue';
import DownloadIcon from '@/Components/Icons/DownloadIcon.vue';
import EyeIcon from '@/Components/Icons/EyeIcon.vue';
import BookOpenIcon from '@/Components/Icons/BookOpenIcon.vue';
import MapIcon from '@/Components/Icons/MapIcon.vue';

const props = defineProps({
  /** { totais, ranking, por_municipio, por_tipo, url_csv } de IndicadoresController. */
  biblioteca: {
    type: Object,
    default: () => ({ totais: { downloads: 0, visualizacoes: 0, materiais: 0, municipios: 0 }, ranking: [], por_municipio: [], por_tipo: [] }),
  },
  /** Ano do filtro do painel; null = todos os anos. */
  ano: { type: Number, default: null },
});

const COLUNAS_MATERIAL = [
  { key: 'titulo', label: 'Material' },
  { key: 'downloads', label: 'Downloads' },
  { key: 'visualizacoes', label: 'Visualizações' },
];
const COLUNAS_MUNICIPIO = [
  { key: 'municipio', label: 'Município' },
  { key: 'downloads', label: 'Downloads' },
  { key: 'visualizacoes', label: 'Visualizações' },
];
const COLUNAS_TIPO = [
  { key: 'tipo_label', label: 'Tipo' },
  { key: 'downloads', label: 'Downloads' },
];

const textoPeriodo = computed(() => (props.ano ? `Período: ${props.ano}.` : 'Período: todos os anos.'));

// Tipo do material vira o texto secundario da linha do ranking.
const linhasRanking = computed(() => props.biblioteca.ranking.map((l) => ({ ...l, detalhe: l.tipo_label })));
</script>
