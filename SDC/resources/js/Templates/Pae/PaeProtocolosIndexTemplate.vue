<template>
  <div class="pae-protocolos-container">
    <!-- Header Padronizado com Toggle -->
    <PageHeader
      title="Protocolos PAE"
      description="Gerencie os protocolos de análise de PAE"
      :icon="ClipboardDocumentListIcon"
      :icon-image="moduleIcon('pae')"
      variant="gradient"
    >
      <template #actions>
        <!-- flex-wrap aqui tambem: o PageHeader ja envolve o slot num container
             com wrap, mas se os botoes vierem num unico flex item sem wrap o
             container externo nao tem onde quebrar e o card (overflow-hidden)
             corta o ultimo botao entre md e ~1300px. -->
        <div class="flex flex-wrap items-center gap-2 sm:gap-3">
          <!-- Toggle Grade/Tabela - Componente Reutilizavel -->
          <ViewModeToggle v-model="viewMode" />

          <!-- Botao CCPAE - filtro rapido -->
          <Button variant="violet" size="md" @click="handleCcpaeFilter">
            CCPAE
          </Button>

          <!-- Botao Arquivados - filtro rapido -->
          <Button variant="warning" size="md" :icon="ArchiveBoxIcon" icon-position="left" @click="handleArquivadosFilter">
            <span class="hidden sm:inline">Arquivados</span>
          </Button>

          <!-- Botao Exportar -->
          <Button v-if="canExport" variant="success" size="md" :icon="ArrowDownTrayIcon" icon-position="left" @click="showExportModal = true">
            <span class="hidden sm:inline">Exportar</span>
          </Button>

          <!-- Botao Novo Protocolo - Responsivo -->
          <Button v-if="canCreate" variant="primary" size="md" :icon="PlusIcon" icon-position="left" :disabled="novoForm.processing" @click="openNovoProtocolo">
            <span>Novo Protocolo</span>
          </Button>
        </div>
      </template>
    </PageHeader>

    <!-- Modal de Exportação CSV -->
    <ExportCsvModal
      :show="showExportModal"
      module-name="PAE"
      @close="showExportModal = false"
      @export="handleExportCsv"
    />

    <!-- Modal Atribuir Analista -->
    <AssignAnalistaModal
      :show="showAssignModal"
      :protocolo="selectedProtocoloAssign"
      :analistas="analistas"
      @close="closeAssignModal"
    />

    <PaeProtocolosStatsCards
      :stats="statsToUse"
      @total="handleTotalProtocolos"
      @historico="handleHistoricoProtocolos"
      @vencidos="handleVencidosProtocolos"
      @ciclos="handleCiclosEsgotados"
      @ccpae="handleCcpaeFilter"
    />

    <PaeProtocolosFilters
      :filters="filters"
      :situacoes="situacoes"
      :analistas="analistas"
      :empreendedores="empreendedores"
      @filter-change="handleFilterChange"
      @filter-reset="handleFilterReset"
    />

    <!-- Mobile: Sempre Grade | Desktop: Grade ou Tabela -->
    <PaeProtocolosGrid
      v-if="viewMode === 'grid' || isMobile"
      :protocolos="paginatedProtocolos"
      :loading="loading"
      :ajuda-vazia="ajudaVazia"
      :can-edit="canEdit"
      :can-delete="canDelete"
      :can-atribuir="canAtribuirComputed"
      :can-check="canCheck"
      :can-pdf="canPdf"
      :can-create="canCreate"
      @view="handleView"
      @print="handlePrint"
      @edit="handleEdit"
      @history="handleHistory"
      @check="handleCheck"
      @pdf="handlePdf"
      @archive="handleArchive"
      @delete="handleDelete"
      @assign="handleAssign"
      @relate="handleRelate"
    />

    <!-- Desktop: Tabela (somente quando selecionada e nao mobile) -->
    <PaeProtocolosTable
      v-else-if="viewMode === 'table' && !isMobile"
      :protocolos="paginatedProtocolos"
      :ajuda-vazia="ajudaVazia"
      :can-edit="canEdit"
      :can-delete="canDelete"
      :can-atribuir="canAtribuirComputed"
      :can-check="canCheck"
      :can-pdf="canPdf"
      :can-create="canCreate"
      @view="handleView"
      @print="handlePrint"
      @edit="handleEdit"
      @history="handleHistory"
      @check="handleCheck"
      @pdf="handlePdf"
      @archive="handleArchive"
      @delete="handleDelete"
      @assign="handleAssign"
      @relate="handleRelate"
    />

    <!-- Pagination -->
    <div v-if="paginationToUse" class="mt-6">
      <Pagination
        :pagination="paginationToUse"
        @page-change="handlePageChange"
      />
    </div>

    <PaeHistoricoModal
      :open="historicoModalOpen"
      :protocolo="selectedProtocolo"
      :historico="historicoPayload"
      :external-view="isExternalView"
      :can-edit="canEdit"
      :analistas="canAtribuir ? analistas : []"
      :initial-tab="historicoInitialTab"
      @close="closeHistorico"
      @atualizado="recarregarHistorico"
      @atribuir="trocarHistoricoPor('atribuir')"
      @ccpae="trocarHistoricoPor('ccpae')"
    />

    <PrintPaeProtocoloModal
      :show="printModalOpen"
      :protocolo="selectedProtocoloPrint"
      @close="closePrint"
    />

    <!-- Modal de Confirmacao de Exclusao -->
    <ConfirmDialog
      :is-open="showDeleteConfirm"
      title="Excluir Protocolo"
      message="Tem certeza que deseja excluir este protocolo?"
      description="O protocolo sai da lista e os dados ficam preservados para auditoria."
      variant="danger"
      confirm-text="Excluir"
      cancel-text="Cancelar"
      :loading="deleteLoading"
      @confirm="confirmDelete"
      @cancel="cancelDelete"
    />

    <!-- Modal de Confirmacao de nova versao relacionada -->
    <ConfirmDialog
      :is-open="relateId !== null"
      title="Relacionar Protocolo"
      :message="`Criar uma nova versão relacionada${relateNumero ? ` do protocolo ${relateNumero}` : ' deste protocolo'}?`"
      description="Um novo protocolo do mesmo processo será aberto com o próximo sufixo de versão (-002, -003...). O protocolo atual não é alterado."
      variant="info"
      confirm-text="Criar versão"
      cancel-text="Cancelar"
      :loading="relateLoading"
      @confirm="confirmRelate"
      @cancel="relateId = null"
    />

    <!-- Modal de Confirmacao de Arquivamento -->
    <ConfirmDialog
      :is-open="showArchiveConfirm"
      :title="protocoloJaArquivado ? 'Desarquivar Protocolo' : 'Arquivar Protocolo'"
      :message="protocoloJaArquivado ? 'Deseja desarquivar este protocolo?' : 'Deseja arquivar este protocolo?'"
      :description="protocoloJaArquivado
        ? 'O protocolo volta a aparecer na lista ativa e pode ser alterado de novo.'
        : 'O protocolo sai da lista ativa e fica só para consulta, até ser desarquivado.'"
      variant="warning"
      :confirm-text="protocoloJaArquivado ? 'Desarquivar' : 'Arquivar'"
      cancel-text="Cancelar"
      :loading="archiveLoading"
      @confirm="confirmArchive"
      @cancel="cancelArchive"
    />

    <EmitirCcpaeModal
      :show="showCcpaeModal"
      :protocolo="protocoloCcpae"
      @close="fecharCcpae"
    />
  </div>
</template>

<script setup>
import { ArchiveBoxIcon, ArrowDownTrayIcon } from '@heroicons/vue/24/outline';
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { useToast } from '@/Composables/useToast';

import Button from '@/Components/Atoms/Button/Button.vue';
import ClipboardDocumentListIcon from '@/Components/Icons/ClipboardDocumentListIcon.vue';
import PlusIcon from '@/Components/Icons/PlusIcon.vue';
import Pagination from '@/Components/Molecules/Navigation/Pagination.vue';
import ViewModeToggle from '@/Components/Molecules/ViewModeToggle.vue';
import ExportCsvModal from '@/Components/Organisms/ExportCsvModal.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import { moduleIcon } from '@/Support/moduleIcons';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';

import PrintPaeProtocoloModal from '@/Components/Organisms/Pae/Print/PrintPaeProtocoloModal.vue';
import PaeHistoricoModal from '@/Components/Organisms/Pae/Protocolos/PaeHistoricoModal.vue';
import PaeProtocolosFilters from '@/Components/Organisms/Pae/Protocolos/PaeProtocolosFilters.vue';
import PaeProtocolosGrid from '@/Components/Organisms/Pae/Protocolos/PaeProtocolosGrid.vue';
import PaeProtocolosStatsCards from '@/Components/Organisms/Pae/Protocolos/PaeProtocolosStatsCards.vue';
import PaeProtocolosTable from '@/Components/Organisms/Pae/Protocolos/PaeProtocolosTable.vue';
import AssignAnalistaModal from '@/Components/Organisms/Pae/Protocolos/AssignAnalistaModal.vue';
import EmitirCcpaeModal from '@/Components/Organisms/Pae/Protocolos/EmitirCcpaeModal.vue';

import { GetPaeProtocoloHistorico } from '@/domain/pae/usecases/GetPaeProtocoloHistorico';
import { ApiPaeProtocoloRepository } from '@/infrastructure/pae/ApiPaeProtocoloRepository';

import { useMobile } from '@/Composables/useMobile';

const props = defineProps({
  loading: {
    type: Boolean,
    default: false,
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
  // Props reais vindas do Inertia
  protocolos: { type: Object, default: null },
  statistics: { type: Object, default: null },
  filters: { type: Object, default: null },
  statusOptions: { type: Object, default: null },
  analistas: { type: Array, default: null },
  empreendedores: { type: Array, default: null },
  canAtribuir: { type: Boolean, default: false },
  canCheck: { type: Boolean, default: false },
  canPdf: { type: Boolean, default: false },
  podeVerTodos: { type: Boolean, default: false },
});

// Detecção mobile
const { isMobile } = useMobile();

// Estado da visualização (mobile sempre será grade)
const viewMode = ref('table');

// Repositorio e dados da listagem enviados pelo servidor
const historicoUsecase = new GetPaeProtocoloHistorico(new ApiPaeProtocoloRepository());
const { toast } = useToast();

const canAtribuirComputed = computed(() => props.canAtribuir);
const isExternalView = computed(() => (
  !props.canCreate &&
  !props.canEdit &&
  !props.canDelete &&
  !props.canExport &&
  !props.canAtribuir
));

function normalizeDateBR(dateStr) {
  if (!dateStr) return null;
  const d = new Date(dateStr);
  return d.toLocaleDateString('pt-BR', { timeZone: 'UTC' });
}

function mapProtocolo(p) {
  const arquivado = !!p.arquivado;
  return {
    id: p.id,
    protocoloNumero: p.num_protocolo ?? '',
    empreendedor: p.empreendedor_nome ?? p.empreendimento?.empdor?.nome ?? 'Não informado',
    estrutura: p.barragem_nome ?? p.empreendimento?.nome ?? '',
    municipio: p.municipio?.nome ?? '',
    coordenador: p.coord_pae_nome ?? '',
    email: p.coord_pae_email ?? '',
    analista: p.analista_atual?.name ?? 'Não atribuído',
    analista_atual_id: p.analista_atual_id ?? null,
    situacao: arquivado ? 'arquivado' : (p.status ?? ''),
    situacaoRotulo: `${props.statusOptions?.[p.status] ?? ''}${arquivado ? ' (arquivado)' : ''}`,
    dataEntrada: normalizeDateBR(p.dt_entrada),
    criadoEm: p.created_at ?? null,
    limiteAnalise: normalizeDateBR(p.limite_analise),
    prazo: p.prazo_situacao ?? 'ok',
    prazoEstimado: !!p.dt_notificacao_feam_estimada,
    ccpae: !!p.ccpae,
    comunicacoesPendentes: Number(p.comunicacoes_pendentes_count || 0),
    correcaoPrazoVencido: !!p.correcao_prazo_vencido,
    checklist: p.checklist ?? { total: 0, respondidos: 0, pendencias: 0 },
    podeAlterar: !!p.pode_alterar,
    podeAtribuir: !!p.pode_atribuir,
    aguardaAdmissao: !!p.aguarda_admissao,
    podeEmitirCcpae: !!p.pode_emitir_ccpae,
    arquivado,
  };
}

const situacoes = computed(() => [
  { value: '', label: 'Todas as situações' },
  ...Object.entries(props.statusOptions ?? {}).map(([value, label]) => ({ value, label })),
]);
const analistas = computed(() => props.analistas ?? []);
const empreendedores = computed(() => props.empreendedores ?? []);
const filters = computed(() => props.filters ?? {});
const ajudaVazia = computed(() => {
  if (props.podeVerTodos) return 'Tente ajustar os filtros de busca.';
  return `Aqui aparecem os protocolos que você criou ou que foram atribuídos a você${props.canAtribuir ? ', e os que ainda esperam um analista' : ''}.`;
});
const filteredProtocolos = computed(() => (props.protocolos?.data ?? []).map(mapProtocolo));
const paginatedProtocolos = filteredProtocolos;

const statsToUse = computed(() => {
  const s = props.statistics ?? {};
  return {
    total: s.total ?? 0,
    historico: (s.aprovado ?? 0) + (s.ccpae ?? 0) + (s.ativo_3_anos ?? 0)
      + (s.reprovado ?? 0) + (s.reprovado_sumariamente ?? 0),
    vencidos: s.vencidos ?? 0,
    ciclos_esgotados: s.ciclos_esgotados ?? 0,
    ccpae: s.ccpae ?? 0,
  };
});

const paginationToUse = computed(() => (props.protocolos
  ? {
      current_page: props.protocolos.current_page,
      last_page: props.protocolos.last_page,
      per_page: props.protocolos.per_page,
      total: props.protocolos.total,
    }
  : null));

function visitar(params, preserveState = false) {
  const preenchidos = Object.fromEntries(Object.entries(params).filter(([, valor]) => valor !== '' && valor != null));
  router.get(route('pae.protocolos.index'), preenchidos, { preserveState, replace: true });
}

function handleFilterChange(next) {
  visitar({ ...filters.value, ...(next || {}) }, true);
}

function handleFilterReset() {
  visitar({});
}

function handleCcpaeFilter() {
  visitar({ status: 'ccpae' });
}

function handleArquivadosFilter() {
  visitar({ arquivado: 1 });
}

function handleTotalProtocolos() {
  visitar({});
}

function handleHistoricoProtocolos() {
  visitar({ status_grupo: 'historico' });
}

function handleVencidosProtocolos() {
  visitar({ status_grupo: 'vencidos' });
}

function handleCiclosEsgotados() {
  visitar({ status_grupo: 'ciclos_esgotados' });
}

function handlePageChange(page) {
  visitar({ ...filters.value, page }, true);
}
function handleView(id) {
  router.visit(route('pae.index', { protocolo_id: id, readonly: 1 }));
}

function handleEdit(id) {
  router.visit(route('pae.index', { protocolo_id: id }));
}

// Relacionar: confirma no dialogo padrao do sistema antes de criar a versao.
const relateId = ref(null);
const relateLoading = ref(false);
const relateNumero = computed(() =>
  paginatedProtocolos.value?.find((p) => p.id === relateId.value)?.protocoloNumero ?? ''
);

function handleRelate(id) {
  relateId.value = id;
}

function confirmRelate() {
  relateLoading.value = true;
  router.post(route('pae.protocolo.relacionar', relateId.value), {}, {
    onFinish: () => {
      relateLoading.value = false;
      relateId.value = null;
    },
  });
}

// Modal de Confirmacao de Exclusao / Arquivamento
const showDeleteConfirm = ref(false);
const deleteLoading = ref(false);
const protocoloIdToDelete = ref(null);
const showArchiveConfirm = ref(false);
const archiveLoading = ref(false);
const protocoloIdToArchive = ref(null);
const protocoloJaArquivado = ref(false);
const showCcpaeModal = ref(false);
const protocoloCcpae = ref(null);

function handleArchive(id) {
  const protocolo = (filteredProtocolos.value || []).find((p) => p.id === id);
  if (!protocolo) return;

  protocoloIdToArchive.value = id;
  protocoloJaArquivado.value = Boolean(protocolo.arquivado);
  showArchiveConfirm.value = true;
}

function confirmArchive() {
  if (!protocoloIdToArchive.value) return;

  const acao = protocoloJaArquivado.value ? 'desarquivar' : 'arquivar';
  archiveLoading.value = true;

  router.patch(route(`pae.protocolos.${acao}`, protocoloIdToArchive.value), {}, {
    preserveScroll: true,
    onSuccess: () => {
      showArchiveConfirm.value = false;
      protocoloIdToArchive.value = null;
      protocoloJaArquivado.value = false;
    },
    onError: ({ protocolo }) => {
      toast(protocolo ?? `Não foi possível ${acao} o protocolo. Tente novamente.`, 'error');
    },
    onFinish: () => {
      archiveLoading.value = false;
    },
  });
}

function cancelArchive() {
  showArchiveConfirm.value = false;
  protocoloIdToArchive.value = null;
  protocoloJaArquivado.value = false;
}

function handleDelete(id) {
  const protocolo = (filteredProtocolos.value || []).find((p) => p.id === id);
  if (!protocolo) return;
  
  protocoloIdToDelete.value = id;
  showDeleteConfirm.value = true;
}

function confirmDelete() {
  if (protocoloIdToDelete.value) {
    deleteLoading.value = true;
    router.delete(route('pae.protocolos.destroy', protocoloIdToDelete.value), {
      preserveScroll: true,
      onSuccess: () => {
        showDeleteConfirm.value = false;
        protocoloIdToDelete.value = null;
      },
      onError: () => {
        toast('Não foi possível excluir o protocolo. Tente novamente.', 'error');
      },
      onFinish: () => {
        deleteLoading.value = false;
      },
    });
  }
}

function cancelDelete() {
  showDeleteConfirm.value = false;
  protocoloIdToDelete.value = null;
}

function handleCheck(id) {
  abrirCcpae((filteredProtocolos.value || []).find((p) => p.id === id) || null);
}

function abrirCcpae(protocolo) {
  protocoloCcpae.value = protocolo;
  showCcpaeModal.value = !!protocolo;
}

function fecharCcpae() {
  showCcpaeModal.value = false;
  protocoloCcpae.value = null;
}

function handlePdf(id) {
  handlePrint(id);
}

// Modal de atribuicao
const showAssignModal = ref(false);
const selectedProtocoloAssign = ref(null);

// Na entrada quem entrega ao analista e a admissao: o botao leva direto a ela.
function handleAssign(id) {
  const protocolo = (filteredProtocolos.value || []).find((p) => p.id === id);
  if (protocolo?.aguardaAdmissao) void handleHistory(id, 'admissibilidade');
  else abrirAtribuicao(protocolo);
}

function abrirAtribuicao(protocolo) {
  if (!protocolo) return;
  selectedProtocoloAssign.value = protocolo;
  showAssignModal.value = true;
}

function closeAssignModal() {
  showAssignModal.value = false;
  setTimeout(() => {
    selectedProtocoloAssign.value = null;
  }, 300);
}

// Modal de historico
const historicoModalOpen = ref(false);
const selectedProtocolo = ref(null);
const historicoPayload = ref(null);
const historicoInitialTab = ref(null);

async function handleHistory(id, initialTab = null) {
  try {
    historicoPayload.value = await historicoUsecase.execute(id);
    selectedProtocolo.value = (filteredProtocolos.value || []).find((p) => p.id === id)
      || { id, protocoloNumero: historicoPayload.value?.protocolo ?? '' };
    historicoInitialTab.value = initialTab;
    historicoModalOpen.value = true;
  } catch {
    toast('Não foi possível abrir o histórico do protocolo.', 'error');
  }
}

// ?acompanhar=ID&aba=...: a pasta do protocolo manda para ca o que se faz no acompanhamento.
onMounted(() => {
  const consulta = new URLSearchParams(window.location.search);
  const id = Number(consulta.get('acompanhar'));
  if (Number.isSafeInteger(id) && id > 0) void handleHistory(id, consulta.get('aba'));
});

// O acompanhamento da lugar ao modal da acao escolhida, para o mesmo protocolo.
function trocarHistoricoPor(acao) {
  const protocolo = selectedProtocolo.value;
  closeHistorico();
  if (acao === 'atribuir') abrirAtribuicao(protocolo);
  else abrirCcpae(protocolo);
}

async function recarregarHistorico() {
  const id = selectedProtocolo.value?.id;
  if (!id) return;
  try {
    const recente = await historicoUsecase.execute(id);
    if (selectedProtocolo.value?.id === id) historicoPayload.value = recente;
  } catch {
    toast('Não foi possível atualizar o acompanhamento. Feche e abra de novo.', 'error');
  }
}

function closeHistorico() {
  historicoModalOpen.value = false;
  historicoInitialTab.value = null;
  selectedProtocolo.value = null;
  historicoPayload.value = null;
}

// Modal de Impressão
const printModalOpen = ref(false);
const selectedProtocoloPrint = ref(null);

function handlePrint(id) {
  const protocolo = (filteredProtocolos.value || []).find((p) => p.id === id) || null;
  if (protocolo) {
    selectedProtocoloPrint.value = protocolo;
    printModalOpen.value = true;
  }
}

function closePrint() {
  printModalOpen.value = false;
  selectedProtocoloPrint.value = null;
}

// ── Novo Protocolo ─────────────────────────────────────
const novoForm = useForm({
    pae_empnto_id: '',
    sei_numero: '',
});

function openNovoProtocolo() {
    // Dois cliques seguidos abririam dois protocolos e gastariam dois numeros oficiais.
    if (novoForm.processing) return;
    novoForm.post(route('pae.protocolos.store'), {
        onError: (errors) => {
            console.error('Validation errors:', errors);
            toast('Erro ao criar protocolo. Verifique os dados.', 'error');
        },
    });
}

// =========================
// Modal de Exportação CSV (Usando Composable)
// =========================
import { useExport } from '@/Composables/useExport';

const { 
  showExportModal, 
  handleExport: triggerExport 
} = useExport('pae.export');

function handleExportCsv(params) {
  // Passamos os filtros atuais da tela para serem combinados com os filtros do modal
  triggerExport(params, filters.value);
}
</script>

<style scoped>
.pae-protocolos-container {
  @apply w-full pb-8 bg-slate-50 dark:bg-slate-950;
}
</style>


