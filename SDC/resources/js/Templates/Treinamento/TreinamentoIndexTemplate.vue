<script setup>
import ActionButton from '@/Components/Atoms/Button/ActionButton.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import PlusIcon from '@/Components/Icons/PlusIcon.vue';
import Pagination from '@/Components/Molecules/Navigation/Pagination.vue';
import ExportCsvModal from '@/Components/Organisms/ExportCsvModal.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import { moduleIcon } from '@/Support/moduleIcons';
import TreinamentoStatusBadge from '@/Components/Molecules/Treinamento/TreinamentoStatusBadge.vue';
import TreinamentoFiltersSection from '@/Components/Organisms/Treinamento/TreinamentoFiltersSection.vue';
import GradeDaGestao from '@/Components/Organisms/Treinamento/GradeDaGestao.vue';
import Modal from '@/Components/Modal.vue';
import ModalHeader from '@/Components/Molecules/Modal/ModalHeader.vue';
import PastasDeCategoria from '@/Components/Organisms/Treinamento/PastasDeCategoria.vue';
import ChipsDePasta from '@/Components/Molecules/Treinamento/ChipsDePasta.vue';
import IdentificacaoDoCurso from '@/Components/Molecules/Treinamento/IdentificacaoDoCurso.vue';
import TreinamentoStatsCards from '@/Components/Organisms/Treinamento/TreinamentoStatsCards.vue';
import { useMobile } from '@/Composables/useMobile';
import { ArrowDownTrayIcon, BookOpenIcon, PhotoIcon, QrCodeIcon } from '@heroicons/vue/24/outline';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { acoesDeVersao } from '@/Support/atalhoDeVersao';
import ViewModeToggle from '@/Components/Molecules/ViewModeToggle.vue';

// Formatador de data seguro (evita Invalid Date em strings já formatadas dd/mm/yyyy)
const formatDate = (dateValue) => {
  if (!dateValue) return '—';
  const str = String(dateValue).trim();
  // Se a string já tiver barras, assume-se que está formatada ou parcialmente preenchida
  if (str.includes('/')) return str;
  const d = new Date(dateValue);
  if (isNaN(d.getTime())) return str;
  return d.toLocaleDateString('pt-BR', { timeZone: 'UTC' });
};

// Detecção mobile
const { isMobile } = useMobile();

const props = defineProps({
  treinamentos: {
    type: Array,
    default: () => [],
  },
  statistics: {
    type: Object,
    required: true,
  },
  pagination: {
    type: Object,
    default: null,
  },
  filters: {
    type: Object,
    default: () => ({}),
  },
  filterOptions: {
    type: Object,
    default: () => ({ tipos: [], modalidades: [], status: [] }),
  },
  canCreate: {
    type: Boolean,
    default: false,
  },
  canEdit: {
    type: Boolean,
    default: false,
  },
  canDelete: {
    type: Boolean,
    default: false,
  },
  canExport: {
    type: Boolean,
    default: false,
  },
  canValidar: {
    type: Boolean,
    default: false,
  },
  // Cartoes da grade por id de capacitacao (so as da pagina) e os chips de pasta.
  cartoes: {
    type: Object,
    default: () => ({}),
  },
  pastas: {
    type: Array,
    default: () => [],
  },
  podeGestao: {
    type: Boolean,
    default: false,
  },
  podeEditarCapa: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['create', 'view', 'edit', 'delete', 'nova-versao', 'filter', 'filter-change', 'filter-reset', 'pasta']);

const viewMode = ref('table');
const localFilters = ref({ ...props.filters });

// Card de estatistica como filtro rapido: recebe o status ('' = Total, limpa o status)
// e preserva os demais filtros ativos (search, modalidade).
const handleStatFilter = (status) => {
  const merged = { ...localFilters.value, status: status || undefined };
  localFilters.value = merged;
  emit('filter', merged);
};

const handleFilterChange = (newFilters) => {
  localFilters.value = { ...newFilters };
  emit('filter-change', newFilters);
};

// Limpar os filtros de pesquisa mantem a pasta escolhida (ela tem os proprios chips).
const handleFilterReset = () => {
  localFilters.value = props.filters.pasta ? { pasta: props.filters.pasta } : {};
  emit('filter-reset', localFilters.value);
};

// Pasta com url (Biblioteca) navega; as demais filtram a lista e as estatisticas.
const handlePasta = (pasta) => {
  if (pasta?.url) return emit('pasta', pasta);
  const merged = { ...localFilters.value, pasta: pasta?.valor || undefined, page: undefined };
  localFilters.value = merged;
  emit('filter', merged);
};

// Troca de capa das pastas (mosaico em modo de edicao), so para quem edita cursos.
const mostrarCapas = ref(false);

// No mosaico, clicar na pasta fecha o modal e aplica o mesmo filtro dos chips.
const abrirPastaDoMosaico = (valor) => {
  mostrarCapas.value = false;
  handlePasta(props.pastas.find((p) => p.valor === valor));
};

// Cartoes na ordem da lista; sem cartao (nao deve ocorrer) o curso fica fora da grade.
const cartoesDaGrade = computed(() => props.treinamentos.map((t) => props.cartoes[t.id]).filter(Boolean));

// Livro aberto na linha: o mesmo "Conteudo" da grade. O backend libera (url_conteudo) so a quem
// abre a area do professor deste curso; nas demais linhas o lugar fica vazio, para a coluna ficar
// pareada. Vai sem slug e com allowed explicito porque a regra ("edita cursos ou leciona este
// curso") nao cabe numa permissao so.
const acaoDeConteudo = (id) => {
  const url = props.cartoes[id]?.url_conteudo;

  return {
    action: 'view',
    module: 'global',
    resource: null,
    allowed: true,
    oculto: !url,
    label: 'Conteúdo',
    icon: BookOpenIcon,
    variant: 'success',
    handler: () => url && router.visit(url),
  };
};

// =========================
// Modal de Exportação CSV (Usando Composable)
// =========================
import { useExport } from '@/Composables/useExport';

const {
  showExportModal,
  handleExport: triggerExport
} = useExport('treinamentos.export');

function handleExportCsv(params) {
  triggerExport(params, localFilters.value);
}
</script>

<template>
  <div class="treinamentos-container">
    <!-- Header Padronizado -->
    <PageHeader
      title="Capacitações"
      description="Gestão de capacitações e cursos"
      :icon-image="moduleIcon('treinamento')"
      variant="gradient"
    >
      <template #actions>
        <div class="flex flex-wrap items-center gap-2 sm:gap-3">
          <!-- Toggle Grade/Tabela - Oculto em mobile -->
          <ViewModeToggle v-model="viewMode" />

          <!-- Ler QR: uso principal e no celular em evento, entao o rotulo nunca recolhe -->
          <Button
            v-if="canValidar && route().has('treinamentos.validar-participante')"
            variant="outline"
            size="md"
            :icon="QrCodeIcon"
            icon-position="left"
            :href="route('treinamentos.validar-participante')"
          >
            <span>Ler QR</span>
          </Button>

          <!-- Botão Exportar -->
          <Button v-if="canExport" variant="success" size="md" :icon="ArrowDownTrayIcon" icon-position="left" @click="showExportModal = true">
            <span class="hidden sm:inline">Exportar</span>
          </Button>

          <!-- Botao Criar - Responsivo -->
          <Button
            v-if="canCreate"
            variant="primary"
            size="md"
            :icon="PlusIcon"
            icon-position="left"
            @click="emit('create')"
          >
            <span>Nova capacitação</span>
          </Button>
        </div>
      </template>
    </PageHeader>

    <!-- Modal de Exportação CSV -->
    <ExportCsvModal
      :show="showExportModal"
      module-name="Capacitações"
      @close="showExportModal = false"
      @export="handleExportCsv"
    />

    <!-- Statistics Cards -->
    <TreinamentoStatsCards :statistics="statistics" class="mb-6" @filter="handleStatFilter" />

    <!-- Pastas (categorias de oferta) -->
    <div class="mb-4 flex flex-wrap items-center gap-2">
      <ChipsDePasta :pastas="pastas" @escolher="handlePasta" />
      <button
        v-if="podeEditarCapa && pastas.length"
        type="button"
        class="inline-flex min-h-[44px] items-center gap-1.5 whitespace-nowrap rounded-full border border-dashed border-slate-300 px-3 py-1 text-xs font-medium text-slate-600 transition-colors hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700 sm:min-h-0"
        @click="mostrarCapas = true"
      >
        <PhotoIcon class="h-4 w-4" aria-hidden="true" />
        Capas das pastas
      </button>
    </div>

    <Modal :show="mostrarCapas" max-width="5xl" @close="mostrarCapas = false">
      <div class="p-4 sm:p-6">
        <ModalHeader title="Capas das pastas" @close="mostrarCapas = false" />
        <div class="mt-4">
          <PastasDeCategoria
            :categorias="pastas"
            :pode-editar-capa="true"
            :cabecalho="false"
            compacto
            @abrir="abrirPastaDoMosaico"
          />
        </div>
      </div>
    </Modal>

    <!-- Filters -->
    <TreinamentoFiltersSection
      :filters="localFilters"
      :filter-options="filterOptions"
      @filter-change="handleFilterChange"
      @filter-reset="handleFilterReset"
    />

    <!-- Mobile: Sempre Grade | Desktop: Grade ou Tabela -->
    <GradeDaGestao
      v-if="viewMode === 'grid' || isMobile"
      :cartoes="cartoesDaGrade"
      :pode-gestao="podeGestao"
    />

    <!-- Desktop: Tabela (somente quando selecionada e não mobile) -->
    <div v-else-if="viewMode === 'table' && !isMobile" class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden">
      <div class="relative overflow-x-auto">
      <table class="w-full min-w-[720px]">
        <thead class="bg-slate-50 dark:bg-slate-900/50">
          <tr>
            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider">Título</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider">Tipo</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider">Modalidade</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider">Status</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider">Instrutor</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider">Período</th>
            <th class="table-actions-head px-4 py-3 text-right text-xs font-semibold text-slate-600 dark:text-slate-300 uppercase tracking-wider w-32 min-w-32 whitespace-nowrap">Ações</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
          <tr v-for="treinamento in treinamentos" :key="treinamento.id" class="table-row-solid transition-colors">
            <td class="px-4 py-3">
              <div class="text-sm font-medium text-slate-900 dark:text-white">{{ treinamento.titulo }}</div>
              <IdentificacaoDoCurso :numero="cartoes[treinamento.id]?.numero || `#${treinamento.id}`" :criado-em="cartoes[treinamento.id]?.criado_em" />
              <div class="text-xs text-slate-500 dark:text-slate-400 truncate max-w-xs">{{ treinamento.descricao }}</div>
            </td>
            <td class="px-4 py-3 text-sm text-slate-700 dark:text-slate-300">{{ treinamento.tipo_label || '—' }}</td>
            <td class="px-4 py-3">
              <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400">
                {{ treinamento.modalidade_label || treinamento.modalidade }}
              </span>
            </td>
            <td class="px-4 py-3">
              <TreinamentoStatusBadge :status="treinamento.status" :label="treinamento.status_label" />
            </td>
            <td class="px-4 py-3 text-sm text-slate-700 dark:text-slate-300">{{ treinamento.instrutor || '—' }}</td>
            <td class="px-4 py-3 text-sm text-slate-700 dark:text-slate-300">
              {{ formatDate(treinamento.data_inicio) }}
            </td>
            <td class="table-actions-cell px-4 py-3 w-32 min-w-32">
              <div class="flex items-center justify-end">
                <ActionButton
                  module="treinamento"
                  resource="cursos"
                  size="sm"
                  alinhar
                  :actions="[
                    acaoDeConteudo(treinamento.id),
                    { action: 'view',   handler: () => emit('view', treinamento.id) },
                    { action: 'edit',   handler: () => emit('edit', treinamento.id),   allowed: canEdit },
                    { action: 'delete', handler: () => emit('delete', treinamento.id), allowed: canDelete },
                    ...acoesDeVersao(treinamento, (t) => emit('nova-versao', t)),
                  ]"
                />
              </div>
            </td>
          </tr>
          <tr v-if="!treinamentos || treinamentos.length === 0">
            <td colspan="7" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">
              Nenhum treinamento encontrado
            </td>
          </tr>
        </tbody>
      </table>
      </div>

      <!-- Pagination - dentro do mesmo card da tabela, nao flutuando separada -->
      <div v-if="pagination" class="border-t border-slate-200 dark:border-slate-700 px-4 py-3">
        <Pagination
          :pagination="pagination"
          @page-change="(page) => emit('filter', { ...localFilters, page })"
        />
      </div>
    </div>

    <!-- Pagination (modo grade) -->
    <div v-if="pagination && (viewMode === 'grid' || isMobile)" class="mt-6">
      <Pagination
        :pagination="pagination"
        @page-change="(page) => emit('filter', { ...localFilters, page })"
      />
    </div>
  </div>
</template>

<style scoped>
.treinamentos-container {
  @apply w-full pb-8 bg-slate-50 dark:bg-slate-950;
}
</style>
