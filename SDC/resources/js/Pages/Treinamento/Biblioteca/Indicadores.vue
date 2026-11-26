<template>
  <Head title="Biblioteca — Indicadores" />
  <div class="w-full space-y-6 pb-8">
    <PageHeader
      title="Indicadores da Biblioteca"
      description="Visualizações e downloads dos materiais, por município e por tipo"
      :icon-image="moduleIcon('treinamento')"
      variant="gradient"
      :espaco-inferior="false"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2">
          <Link
            :href="route('treinamentos.biblioteca.index')"
            class="inline-flex min-h-[40px] items-center rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800"
          >
            Voltar à Biblioteca
          </Link>
          <a
            :href="url_csv"
            class="inline-flex min-h-[40px] items-center gap-2 rounded-lg bg-blue-600 px-3 text-sm font-semibold text-white transition-colors hover:bg-blue-500"
          >
            <DownloadIcon class="h-4 w-4" />
            Exportar CSV
          </a>
        </div>
      </template>
    </PageHeader>

    <section class="grid min-w-0 grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700/40 dark:bg-slate-900/40 sm:grid-cols-2 xl:grid-cols-5" aria-label="Filtros">
      <label class="flex min-w-0 flex-col gap-1">
        <span class="text-xs font-medium text-slate-500 dark:text-slate-400">De</span>
        <input v-model="form.de" type="date" :max="form.ate || undefined" class="h-9 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500/40 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200" @change="aplicar" />
      </label>
      <label class="flex min-w-0 flex-col gap-1">
        <span class="text-xs font-medium text-slate-500 dark:text-slate-400">Até</span>
        <input v-model="form.ate" type="date" :min="form.de || undefined" class="h-9 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500/40 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200" @change="aplicar" />
      </label>
      <SeletorCompacto v-model="form.tipo" rotulo="Tipo" :opcoes="opcoesTipo" @update:model-value="aplicar" />
      <SeletorCompacto v-model="form.material_id" class="sm:col-span-2 xl:col-span-1" rotulo="Material" :opcoes="opcoesMaterial" @update:model-value="aplicar" />
      <div class="flex items-end justify-end">
        <button v-if="temFiltro" type="button" class="min-h-[36px] text-xs font-semibold text-blue-600 hover:text-blue-500 dark:text-blue-400" @click="limpar">Limpar filtros</button>
      </div>
    </section>

    <div :class="{ 'opacity-70 transition-opacity': carregando }" :aria-busy="carregando" class="min-w-0 space-y-6">
      <StatCardsGrid>
        <StatCard title="Downloads" :value="indicadores.totais.downloads" variant="success" :icon="DownloadIcon" />
        <StatCard title="Visualizações" :value="indicadores.totais.visualizacoes" variant="info" :icon="EyeIcon" />
        <StatCard title="Materiais acessados" :value="indicadores.totais.materiais" variant="warning" :icon="BookOpenIcon" />
        <StatCard title="Municípios alcançados" :value="indicadores.totais.municipios" variant="info" :icon="MapIcon" />
      </StatCardsGrid>

      <TabelaContagemPainel
        rotulo="Ranking"
        titulo="Materiais mais baixados"
        subtitulo="Os 20 materiais com mais downloads; retirados continuam no histórico"
        :icone="BookOpenIcon"
        :colunas="COLUNAS_MATERIAL"
        :linhas="linhasRanking"
        vazio-titulo="Nenhum acesso no recorte"
        vazio-ajuda="Não há visualizações nem downloads para os filtros escolhidos."
      />

      <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        <TabelaContagemPainel
          class="min-w-0 xl:col-span-2"
          rotulo="Território"
          titulo="Por município"
          subtitulo="Município do cadastro de quem acessou"
          :icone="MapIcon"
          :colunas="COLUNAS_MUNICIPIO"
          :linhas="indicadores.por_municipio"
          vazio-titulo="Nenhum município no recorte"
        />
        <TabelaContagemPainel
          class="min-w-0"
          rotulo="Acervo"
          titulo="Por tipo"
          subtitulo="Downloads por tipo de material"
          :icone="BookOpenIcon"
          :colunas="COLUNAS_TIPO"
          :linhas="indicadores.por_tipo"
          vazio-titulo="Nenhum tipo no recorte"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
/**
 * Indicadores da Biblioteca (gestores). Todo numero vem pronto do servidor
 * (IndicadoresBibliotecaController); a pagina so monta os filtros, que vivem na
 * URL (F5 e link compartilhado mantem o recorte), e repassa os dados as tabelas.
 * O CSV usa a url_csv do servidor, que ja carrega os filtros atuais.
 */
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import StatCardsGrid from '@/Components/Molecules/Statistics/StatCardsGrid.vue';
import StatCard from '@/Components/Molecules/Statistics/StatCard.vue';
import SeletorCompacto from '@/Components/Organisms/Treinamento/Indicadores/SeletorCompacto.vue';
import TabelaContagemPainel from '@/Components/Organisms/Treinamento/Biblioteca/Indicadores/TabelaContagemPainel.vue';
import DownloadIcon from '@/Components/Icons/DownloadIcon.vue';
import EyeIcon from '@/Components/Icons/EyeIcon.vue';
import BookOpenIcon from '@/Components/Icons/BookOpenIcon.vue';
import MapIcon from '@/Components/Icons/MapIcon.vue';
import { moduleIcon } from '@/Support/moduleIcons';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  indicadores: { type: Object, required: true },
  filtros: { type: Object, default: () => ({ de: '', ate: '', tipo: '', material_id: null }) },
  tipos: { type: Array, default: () => [] },
  materiais: { type: Array, default: () => [] },
  url_csv: { type: String, required: true },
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

const form = reactive({
  de: props.filtros.de ?? '',
  ate: props.filtros.ate ?? '',
  tipo: props.filtros.tipo ?? '',
  material_id: props.filtros.material_id ? String(props.filtros.material_id) : '',
});
const carregando = ref(false);

const opcoesTipo = computed(() => [{ value: '', label: 'Todos os tipos' }, ...props.tipos.map((t) => ({ value: String(t.value), label: t.label }))]);
const opcoesMaterial = computed(() => [{ value: '', label: 'Todos os materiais' }, ...props.materiais.map((m) => ({ value: String(m.id), label: m.titulo }))]);
const temFiltro = computed(() => Boolean(form.de || form.ate || form.tipo || form.material_id));

// Tipo do material vira o texto secundario da linha do ranking.
const linhasRanking = computed(() => props.indicadores.ranking.map((l) => ({ ...l, detalhe: l.tipo_label })));

function aplicar() {
  const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== '' && v !== null));
  router.get(route('treinamentos.biblioteca.indicadores'), query, {
    preserveState: true,
    preserveScroll: true,
    replace: true,
    onStart: () => { carregando.value = true; },
    onFinish: () => { carregando.value = false; },
  });
}

function limpar() {
  Object.assign(form, { de: '', ate: '', tipo: '', material_id: '' });
  aplicar();
}
</script>
