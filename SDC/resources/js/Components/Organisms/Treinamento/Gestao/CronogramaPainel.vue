<script setup>
/**
 * Cronograma do curso (Area do Gestor, issue #86) no calendario que o
 * Plantao ja tem (EscalaCalendario) - o mesmo componente que a agenda de
 * vistorias da TDAP reaproveita, entao a area do gestor nao cria um terceiro.
 *
 * Os itens vem por axios (GestaoCursoConsulta::cronograma, JSON por mes),
 * nao por prop Inertia: o calendario pede de novo a cada mes navegado.
 */
import { computed, defineAsyncComponent, h, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import SecaoRecolhivel from '@/Components/Molecules/Treinamento/SecaoRecolhivel.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import SelectInput from '@/Components/Atoms/Input/SelectInput.vue';
import CronogramaItemModal from '@/Components/Organisms/Treinamento/Gestao/CronogramaItemModal.vue';
import { useToast } from '@/Composables/useToast';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';

// FullCalendar pesa ~240 KB: so baixa quando o cronograma e renderizado. Enquanto chega, um
// espaco da altura do mes (~540px): sem ele a pagina fica curta quando o Inertia rola ate
// #cronograma (atalho dos detalhes do curso) e a secao para no pe da tela, nao no topo.
const EscalaCalendario = defineAsyncComponent({
  loader: () => import('@/Components/Organisms/Plantao/EscalaCalendario.vue'),
  loadingComponent: { render: () => h('div', { class: 'h-[34rem] animate-pulse rounded-lg bg-slate-100 dark:bg-slate-800/60', 'aria-hidden': 'true' }) },
  delay: 0,
});

const props = defineProps({
  treinamentoId: { type: [Number, String], required: true },
  tipoOptions: { type: Array, default: () => [] },
  podeConfigurar: { type: Boolean, default: false },
  // Cronograma por turma: o seletor so aparece com mais de uma turma ativa.
  turmas: { type: Array, default: () => [] },
  padraoId: { type: Number, default: null },
  provasDaVersao: { type: Array, default: () => [] },
});
const emit = defineEmits(['alterado']);

const { show: toast } = useToast();

// Cores literais (FullCalendar nao le classe Tailwind), do mesmo mapa que o
// select de tipo ja usa (`tipoOptions`, vindo de TipoEventoCronograma::toSelectArray()).
const HEX_POR_COR = { blue: '#3b82f6', purple: '#a855f7', yellow: '#eab308', green: '#22c55e', gray: '#64748b' };

function corDoTipo(tipo) {
  const cor = props.tipoOptions.find((o) => o.value === tipo)?.color;
  return HEX_POR_COR[cor] ?? '#64748b';
}

const turmasAtivas = computed(() => props.turmas.filter((turma) => !turma.cancelada));
const turmaId = ref(props.padraoId);
const opcoesDeTurma = computed(() => turmasAtivas.value.map((turma) => ({ value: turma.id, label: turma.nome })));

const carregando = ref(false);
const itens = ref([]);
const competencia = ref({ ano: new Date().getFullYear(), mes: new Date().getMonth() + 1 });

async function carregar({ ano, mes }) {
  competencia.value = { ano, mes };
  carregando.value = true;

  const de = `${ano}-${String(mes).padStart(2, '0')}-01`;
  const ate = new Date(ano, mes, 0).toISOString().slice(0, 10);

  try {
    const { data } = await axios.get(route('treinamentos.gestor.cronograma.index', props.treinamentoId), {
      params: { de, ate, turma_id: turmaId.value ?? undefined },
    });

    itens.value = (data ?? []).map((item) => ({
      id: item.id,
      title: item.titulo,
      start: item.inicio,
      end: item.fim ?? undefined,
      backgroundColor: corDoTipo(item.tipo),
      borderColor: corDoTipo(item.tipo),
      extendedProps: item,
    }));
  } catch (e) {
    toast('Não foi possível carregar o cronograma.', 'error');
  } finally {
    carregando.value = false;
  }
}

onMounted(() => carregar(competencia.value));

// Turma cancelada some da lista: volta para a padrao.
watch(turmasAtivas, (ativas) => {
  if (!ativas.some((turma) => turma.id === Number(turmaId.value))) {
    turmaId.value = props.padraoId;
    carregar(competencia.value);
  }
});

function trocarTurma(valor) {
  turmaId.value = Number(valor);
  carregar(competencia.value);
}

const modalAberto = ref(false);
const itemEmEdicao = ref(null);
const dataParaNovoItem = ref(null);

function novoItem(dia = null) {
  if (!props.podeConfigurar) return;
  itemEmEdicao.value = null;
  dataParaNovoItem.value = dia;
  modalAberto.value = true;
}

function editarItem(evento) {
  if (!props.podeConfigurar) return;
  itemEmEdicao.value = evento;
  dataParaNovoItem.value = null;
  modalAberto.value = true;
}

function aoSalvar() {
  carregar(competencia.value);
  emit('alterado');
}

const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();

function removerItem(item) {
  pedirConfirmacao({
    title: 'Remover do cronograma',
    message: `Remover "${item.titulo}" do cronograma?`,
    variant: 'danger',
    confirmText: 'Remover',
  }, () => router.delete(route('treinamentos.gestor.cronograma.destroy', [props.treinamentoId, item.id]), {
    preserveScroll: true,
    onSuccess: () => carregar(competencia.value),
  }));
}
</script>

<template>
  <SecaoRecolhivel titulo="Cronograma" namespace="treinamento-gestor" secao-id="cronograma">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
      <div v-if="turmasAtivas.length > 1" class="w-full sm:w-64">
        <label class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300">Turma</label>
        <SelectInput :model-value="turmaId" :options="opcoesDeTurma" placeholder="" @update:model-value="trocarTurma" />
      </div>
      <span v-else />
      <Button v-if="podeConfigurar" variant="primary" size="sm" @click="novoItem()">Novo item</Button>
    </div>

    <div :class="{ 'opacity-60 transition-opacity': carregando }">
      <EscalaCalendario
        :eventos="itens"
        :data-inicial="`${competencia.ano}-${String(competencia.mes).padStart(2, '0')}-01`"
        :pode-montar="podeConfigurar"
        texto-vazio="Nenhum item de cronograma neste período."
        @mudar-mes="carregar"
        @selecionar-dia="novoItem"
        @selecionar-vaga="editarItem"
      />
    </div>

    <!-- Remover fica de fora do calendario (o clique no evento abre edicao);
         a lista textual abaixo cobre a acao de remover sem precisar de um
         segundo clique dentro do FullCalendar. -->
    <ul v-if="podeConfigurar && itens.length" class="mt-3 space-y-1">
      <li v-for="evento in itens" :key="evento.id" class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-1.5 text-xs dark:border-slate-700/60">
        <span class="truncate text-slate-600 dark:text-slate-300">{{ evento.title }}</span>
        <button type="button" class="shrink-0 text-red-600 hover:underline dark:text-red-400" @click="removerItem(evento.extendedProps)">
          Remover
        </button>
      </li>
    </ul>

    <CronogramaItemModal
      :show="modalAberto"
      :treinamento-id="treinamentoId"
      :item="itemEmEdicao"
      :tipo-options="tipoOptions"
      :data-inicial="dataParaNovoItem"
      :turma-id="turmaId"
      :provas-da-versao="provasDaVersao"
      @fechar="modalAberto = false"
      @salvo="aoSalvar"
    />
    <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelar" />
  </SecaoRecolhivel>
</template>
