<template>
  <Modal :show="open" max-width="4xl" :alteracoes-pendentes="temPendencia" @close="$emit('close')">
    <div class="flex max-h-full min-h-0 flex-col modal-serie-corpo">
      <div class="shrink-0 px-4 py-4 md:px-6 md:py-5 modal-serie-header">
        <div class="flex items-start justify-between gap-4">
          <div class="flex items-center gap-3 min-w-0">
            <div class="w-10 h-10 rounded-full bg-slate-900/40 border border-slate-700/40 flex items-center justify-center">
              <ClockIcon class="w-5 h-5 text-slate-200" />
            </div>
            <div class="min-w-0">
              <h3 class="text-lg font-semibold text-white truncate">Acompanhamento do Protocolo</h3>
              <p class="text-sm text-slate-200/80 truncate">
                Protocolo
                <span class="font-mono">{{ protocolo?.protocoloNumero || '—' }}</span>
                <template v-if="dados.acompanhamento"> · {{ dados.acompanhamento.status_label }}</template>
              </p>
            </div>
          </div>

          <div class="flex items-center gap-2">
            <Link
              v-if="protocolo?.id && !externalView"
              :href="route('pae.index', { protocolo_id: protocolo.id })"
              class="hidden sm:inline-flex items-center px-3 py-1.5 rounded-lg text-xs text-slate-200/90 border border-white/20 hover:bg-white/10 hover:text-white transition-all"
            >
              Abrir pasta
            </Link>
            <button
              type="button"
              class="p-2 rounded-lg text-slate-200/80 hover:text-white hover:bg-white/10 transition-all"
              title="Fechar"
              @click="$emit('close')"
            >
              <XMarkIcon class="w-5 h-5" />
            </button>
          </div>
        </div>

        <div ref="tiraDeAbas" class="tira-rolavel mt-4 items-center gap-4 border-b border-slate-700/40 sm:gap-6">
          <button
            v-for="aba in abas"
            :key="aba.id"
            type="button"
            class="modal-serie-aba pb-3 text-sm font-semibold flex items-center gap-2"
            :class="{ 'is-ativa': activeTab === aba.id }"
            :aria-current="activeTab === aba.id ? 'true' : undefined"
            @click="activeTab = aba.id"
          >
            {{ aba.rotulo }}
            <Badge v-if="aba.selo" :variant="aba.variante" size="sm">{{ aba.selo }}</Badge>
          </button>
        </div>
      </div>

      <div class="flex-1 min-h-0 overflow-y-auto p-4 pb-8 md:p-6">
        <PaeAviso v-if="dados.acompanhamento?.bloqueio" tom="info" class="mb-4">{{ dados.acompanhamento.bloqueio }}</PaeAviso>

        <!-- v-show e nao v-if: trocar de aba nao pode apagar o que ainda nao foi salvo. -->
        <div v-show="activeTab === 'timeline'" class="space-y-6">
          <PaeAcompanhamentoPainel
            :acompanhamento="historico?.acompanhamento"
            :notificacoes="historico?.notificacoes || []"
            :prazos="historico?.prazos"
          />

          <PaeProximaEtapa
            v-if="protocolo?.id"
            :acompanhamento="historico?.acompanhamento"
            :protocolo-id="protocolo.id"
            @abrir="abrirEtapa"
            @atualizado="$emit('atualizado')"
            @pendente="pendentes.etapa = $event"
          />

          <h4 v-if="timelineCount" class="text-sm font-semibold modal-serie-titulo -mb-2">
            Fluxo do protocolo
            <span class="font-normal modal-serie-apoio">({{ timelineCount }} evento(s))</span>
          </h4>
          <ol v-if="timelineCount" class="modal-serie-trilho relative ml-5 space-y-6">
            <li v-for="event in historico.timeline" :key="event.id" class="ml-8 relative">
              <span
                class="absolute flex items-center justify-center w-9 h-9 rounded-full -left-12 modal-serie-marcador"
                :class="eventColor(event.tipo)"
              >
                <component :is="eventIcon(event.tipo)" class="w-4 h-4" />
              </span>

              <div class="modal-serie-cartao rounded-xl p-4">
                <div class="flex items-start justify-between gap-3 mb-2">
                  <div class="min-w-0">
                    <h4 class="text-base font-semibold modal-serie-titulo truncate">{{ event.titulo }}</h4>
                    <div class="mt-1 flex flex-wrap items-center gap-2 text-xs modal-serie-apoio">
                      <Badge :variant="eventBadgeVariant(event.tipo)" size="sm">{{ eventLabel(event.tipo) }}</Badge>
                      <span class="font-mono modal-serie-apoio">{{ event.data }}</span>
                    </div>
                  </div>
                </div>

                <p class="text-sm modal-serie-texto leading-relaxed">{{ event.descricao }}</p>

                <div class="mt-3 inline-flex items-center gap-2 modal-serie-pilula px-3 py-1 rounded-full text-xs">
                  <UsersIcon class="w-4 h-4 modal-serie-apoio" />
                  <span class="modal-serie-apoio">Responsável:</span>
                  <span class="modal-serie-valor">{{ event.responsavel || '—' }}</span>
                </div>
              </div>
            </li>
          </ol>

          <div v-else class="text-center py-10 modal-serie-apoio">
            Nenhum evento registrado.
          </div>
        </div>

        <div v-show="activeTab === 'prazos'">
          <PaePrazosPainel
            :prazos="historico?.prazos"
            :protocolo-id="protocolo?.id"
            :can-edit="podeEditar"
            @atualizado="$emit('atualizado')"
          />
        </div>

        <div v-show="activeTab === 'admissibilidade'">
          <PaeAdmissibilidadePainel
            :protocolo-id="protocolo?.id"
            :admissibilidade="historico?.admissibilidade"
            :analistas="analistas"
            @atualizado="$emit('atualizado')"
            @pendente="pendentes.admissibilidade = $event"
          />
        </div>

        <div v-show="activeTab === 'comunicacoes'">
          <PaeComunicacoesPainel
            :comunicacoes="historico?.comunicacoes"
            :can-edit="podeEditar"
            @atualizado="$emit('atualizado')"
            @pendente="pendentes.comunicacoes = $event"
          />
        </div>

        <!-- Análises -->
        <div v-show="activeTab === 'analises'">
          <div v-if="analisesCount" class="space-y-3">
            <div
              v-for="a in historico.analises"
              :key="a.id"
              class="modal-serie-cartao rounded-xl p-4"
            >
              <h4 class="text-base font-semibold modal-serie-titulo">{{ a.titulo }}</h4>
              <p class="mt-1 text-sm modal-serie-apoio">
                {{ a.data }} • <span class="modal-serie-valor">{{ a.responsavel }}</span>
              </p>
              <p v-if="a.descricao" class="mt-2 whitespace-pre-line break-words text-sm modal-serie-texto">{{ a.descricao }}</p>
            </div>
          </div>
          <div v-else class="text-center py-10 modal-serie-apoio">
            Nenhuma análise registrada.
          </div>
        </div>

        <!-- Notificações -->
        <div v-show="activeTab === 'notificacoes'">
          <PaeNotificacoesPainel
            :notificacoes="historico?.notificacoes || []"
            :protocolo-id="protocolo?.id"
            :can-edit="podeEditar"
            :ciclos-esgotados-em="historico?.prazos?.ciclos_esgotados_em || null"
            :emissao="emissaoDeNotificacao"
            :coordenador-email="historico?.admissibilidade?.identificacao?.coord_pae_email || null"
            @atualizado="$emit('atualizado')"
            @pendente="pendentes.notificacoes = $event"
          />
        </div>
      </div>
    </div>
  </Modal>

  <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelar" />
</template>

<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Modal from '@/Components/Modal.vue';
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import ClockIcon from '@/Components/Icons/ClockIcon.vue';
import UsersIcon from '@/Components/Icons/UsersIcon.vue';
import XMarkIcon from '@/Components/Icons/XMarkIcon.vue';
import DocumentTextIcon from '@/Components/Icons/DocumentTextIcon.vue';
import ExclamationTriangleIcon from '@/Components/Icons/ExclamationTriangleIcon.vue';
import CheckCircleIcon from '@/Components/Icons/CheckCircleIcon.vue';
import BellIcon from '@/Components/Icons/BellIcon.vue';
import PencilIcon from '@/Components/Icons/PencilIcon.vue';
import PaeAcompanhamentoPainel from '@/Components/Organisms/Pae/Protocolos/PaeAcompanhamentoPainel.vue';
import PaePrazosPainel from '@/Components/Organisms/Pae/Protocolos/PaePrazosPainel.vue';
import PaeAdmissibilidadePainel from '@/Components/Organisms/Pae/Protocolos/PaeAdmissibilidadePainel.vue';
import PaeComunicacoesPainel from '@/Components/Organisms/Pae/Protocolos/PaeComunicacoesPainel.vue';
import PaeProximaEtapa from '@/Components/Organisms/Pae/Protocolos/PaeProximaEtapa.vue';
import PaeNotificacoesPainel from '@/Components/Organisms/Pae/Protocolos/PaeNotificacoesPainel.vue';
import { useAlteracoesNaoSalvas } from '@/Composables/core/useAlteracoesNaoSalvas';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  protocolo: {
    type: Object,
    default: null,
  },
  historico: {
    type: Object,
    default: null,
  },
  externalView: {
    type: Boolean,
    default: false,
  },
  canEdit: {
    type: Boolean,
    default: false,
  },
  initialTab: {
    type: String,
    default: null,
  },
  // Quem pode receber o protocolo; vazio para quem nao atribui.
  analistas: {
    type: Array,
    default: () => [],
  },
});

// `atribuir` e `ccpae` abrem modais da listagem, que substituem este.
const emit = defineEmits(['close', 'atualizado', 'atribuir', 'ccpae']);

const dados = computed(() => props.historico ?? {});
const timelineCount = computed(() => dados.value.timeline?.length || 0);
const analisesCount = computed(() => dados.value.analises?.length || 0);

const abas = computed(() => [
  ...(props.externalView ? [] : [{ id: 'timeline', rotulo: 'Acompanhamento', selo: timelineCount.value, variante: 'info' }]),
  { id: 'prazos', rotulo: 'Prazos', selo: dados.value.prazos?.situacao === 'vencido' ? '!' : '', variante: 'danger' },
  { id: 'admissibilidade', rotulo: 'Admissibilidade' },
  { id: 'analises', rotulo: 'Análises', selo: analisesCount.value, variante: 'info' },
  { id: 'comunicacoes', rotulo: 'Comunicações', selo: dados.value.comunicacoes?.pendentes, variante: 'warning' },
  { id: 'notificacoes', rotulo: 'Notificações', selo: dados.value.notificacoes?.length, variante: 'warning' },
]);

const abaPadrao = () => (props.externalView ? 'analises' : 'timeline');
const activeTab = ref(abaPadrao());
const tiraDeAbas = ref(null);

// O que cada aba ainda nao salvou: fechar, sair da tela ou seguir um link pede confirmacao.
const pendentes = reactive({});
const temPendencia = computed(() => props.open && Object.values(pendentes).some(Boolean));
const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();
useAlteracoesNaoSalvas(temPendencia, pedirConfirmacao);

watch(() => props.open, (aberto) => {
  Object.keys(pendentes).forEach((aba) => { pendentes[aba] = false; });
  if (aberto) activeTab.value = abas.value.some(({ id }) => id === props.initialTab) ? props.initialTab : abaPadrao();
});

// Em tela estreita a faixa rola: a aba aberta nunca fica fora dela.
watch([activeTab, () => props.open], async () => {
  await nextTick();
  tiraDeAbas.value?.querySelector('.is-ativa')?.scrollIntoView({ block: 'nearest', inline: 'center' });
});

function abrirEtapa({ tipo, alvo }) {
  if (tipo === 'aba') activeTab.value = alvo;
  else emit(tipo);
}

// A acao "notificar" da proxima etapa diz se ha o que cobrar do empreendedor.
const emissaoDeNotificacao = computed(() => (dados.value.acompanhamento?.proximas_etapas ?? [])
  .find((etapa) => etapa.notifica) ?? null);

// Arquivado, ou com outro analista, fica so para consulta em todas as abas.
const podeEditar = computed(() => props.canEdit && !dados.value.acompanhamento?.arquivado && !dados.value.acompanhamento?.bloqueio);

function eventLabel(tipo) {
  const map = {
    edicao: 'Edição',
    notificacao: 'Notificação',
    analise: 'Análise',
    criacao: 'Criação',
    alerta: 'Alerta',
    status: 'Status',
    atribuicao: 'Atribuição',
  };
  return map[tipo] || 'Evento';
}

function eventBadgeVariant(tipo) {
  const map = {
    edicao: 'warning',
    notificacao: 'warning',
    analise: 'info',
    criacao: 'success',
    alerta: 'danger',
    status: 'info',
  };
  return map[tipo] || 'default';
}

function eventColor(tipo) {
  const map = {
    edicao: 'bg-amber-500/90 text-white',
    notificacao: 'bg-yellow-500/90 text-white',
    analise: 'bg-cyan-500/90 text-white',
    criacao: 'bg-blue-600/90 text-white',
    alerta: 'bg-red-600/90 text-white',
    status: 'bg-indigo-500/90 text-white',
  };
  return map[tipo] || 'bg-slate-600 text-white';
}

function eventIcon(tipo) {
  const map = {
    edicao: PencilIcon,
    notificacao: BellIcon,
    analise: DocumentTextIcon,
    criacao: CheckCircleIcon,
    alerta: ExclamationTriangleIcon,
    status: DocumentTextIcon,
  };
  return map[tipo] || ExclamationTriangleIcon;
}
</script>

