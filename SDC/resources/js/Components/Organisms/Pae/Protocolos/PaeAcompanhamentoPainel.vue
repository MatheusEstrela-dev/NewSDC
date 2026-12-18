<template>
  <div v-if="acompanhamento" class="modal-serie-cartao rounded-xl p-4 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div class="min-w-0">
        <p class="text-xs modal-serie-apoio">Situação atual</p>
        <h4 class="text-base font-semibold modal-serie-titulo">{{ acompanhamento.status_label }}</h4>
      </div>
      <div class="flex items-center gap-2">
        <Badge :variant="varianteTom" size="sm">{{ etapaAtual?.label }}</Badge>
        <Badge v-if="acompanhamento.arquivado" variant="neutral" size="sm">{{ acompanhamento.versao_vigente ? 'Histórico' : 'Arquivado' }}</Badge>
      </div>
    </div>

    <!-- Versao que a devolutiva encerrou: o processo, os prazos e os ciclos seguem na mais nova. -->
    <p v-if="acompanhamento.versao_vigente" class="rounded-lg bg-slate-100 px-3 py-2 text-xs modal-serie-texto dark:bg-slate-800/60">
      Versão anterior do processo, guardada como histórico só para consulta. O processo segue na versão
      <Link :href="route('pae.index', { protocolo_id: acompanhamento.versao_vigente.id })" class="font-semibold tabular-nums text-blue-700 hover:underline dark:text-blue-300">{{ acompanhamento.versao_vigente.num_protocolo }}</Link>.
    </p>

    <ol class="grid grid-cols-3 gap-x-2 gap-y-3 sm:grid-cols-6">
      <li v-for="etapa in acompanhamento.etapas" :key="etapa.value" class="flex flex-col items-center gap-1 text-center">
        <span
          class="flex h-9 w-9 items-center justify-center rounded-full text-xs font-semibold"
          :class="classeEtapa(etapa)"
          :title="emAndamento(etapa) ? 'Ciclo de notificações em andamento: fecha quando a análise for concluída' : undefined"
        >
          <XMarkIcon v-if="etapa.ordem === acompanhamento.etapa && acompanhamento.tom === 'erro'" class="h-4 w-4" />
          <ArrowPathIcon v-else-if="emAndamento(etapa)" class="h-4 w-4" />
          <CheckIcon v-else-if="concluida(etapa)" class="h-4 w-4" />
          <template v-else>{{ etapa.ordem }}</template>
        </span>
        <span class="text-xs font-medium leading-tight modal-serie-titulo">{{ etapa.label }}</span>
        <span v-if="emAndamento(etapa)" class="text-[11px] font-medium leading-tight text-amber-700 dark:text-amber-300">Em andamento</span>
        <span v-else class="text-[11px] leading-tight modal-serie-apoio">{{ etapa.responsavel }}</span>
      </li>
    </ol>

    <div class="flex flex-wrap gap-2">
      <div v-if="acompanhamento.responsavel_agora" class="inline-flex items-center gap-2 modal-serie-pilula rounded-full px-3 py-1 text-xs">
        <UsersIcon class="h-4 w-4 modal-serie-apoio" />
        <span class="modal-serie-apoio">Responsável agora:</span>
        <span class="modal-serie-valor">{{ acompanhamento.responsavel_agora }}</span>
      </div>
      <div v-if="prazoAnalise" class="inline-flex items-center gap-2 modal-serie-pilula rounded-full px-3 py-1 text-xs">
        <ClockIcon class="h-4 w-4 modal-serie-apoio" />
        <span class="modal-serie-apoio">Limite da análise:</span>
        <span class="modal-serie-valor">{{ prazoAnalise }}</span>
      </div>
    </div>

    <!-- Ciclo de notificacoes: o que o analista mais consulta para saber se pode agir. -->
    <div class="rounded-lg border border-slate-200 p-3 dark:border-slate-700/60">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm font-semibold modal-serie-titulo">
          Ciclo de notificações
          <span class="font-normal modal-serie-apoio">
            ({{ notificacoes.length }} de {{ acompanhamento.max_ciclos_automaticos }} automáticos)
          </span>
        </p>
        <Badge v-if="cicloEncerrado" variant="success" size="sm">Encerrado</Badge>
        <Badge v-else-if="ciclosEsgotadosEm" variant="danger" size="sm">Ciclos esgotados</Badge>
        <Badge v-else-if="cicloAberto?.vencida" variant="danger" size="sm">Prazo vencido</Badge>
        <Badge v-else-if="cicloAberto" variant="warning" size="sm">Aguardando resposta</Badge>
        <Badge v-else-if="cicloEmAndamento" variant="warning" size="sm">Em andamento</Badge>
      </div>

      <!-- Um circulo por ciclo, como as etapas acima; o amarelo fica ate a analise concluir. -->
      <ol class="mt-3 flex max-w-md items-start overflow-x-auto pb-1">
        <li
          v-for="(ciclo, indice) in ciclos"
          :key="ciclo.numero"
          class="flex items-start"
          :class="indice < ciclos.length - 1 ? 'min-w-0 flex-1' : 'flex-none'"
        >
          <div class="flex w-24 shrink-0 flex-col items-center gap-1 text-center" :title="ciclo.dica">
            <!-- O sininho identifica a notificacao; a cor e a legenda dizem em que pe ela esta. -->
            <span class="flex h-9 w-9 items-center justify-center rounded-full" :class="classeCiclo(ciclo.estado)">
              <BellIcon class="h-4 w-4" />
            </span>
            <span class="text-xs font-medium leading-tight modal-serie-titulo">{{ ciclo.numero }}º ciclo</span>
            <span class="text-[11px] leading-tight" :class="classeRotuloCiclo(ciclo.estado)">{{ ROTULO_CICLO[ciclo.estado] }}</span>
            <span v-if="variasVersoes && ciclo.versao" class="text-[10px] leading-tight tabular-nums modal-serie-apoio">versão {{ ciclo.versao }}</span>
          </div>
          <span
            v-if="indice < ciclos.length - 1"
            aria-hidden="true"
            class="mt-[17px] h-0.5 min-w-4 flex-1 rounded-full"
            :class="ciclos[indice + 1].estado === 'futuro' ? 'bg-slate-200 dark:bg-slate-700' : 'bg-emerald-500'"
          />
        </li>
      </ol>

      <p class="mt-2 text-xs modal-serie-apoio">{{ resumoCiclo }}</p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import ArrowPathIcon from '@/Components/Icons/ArrowPathIcon.vue';
import BellIcon from '@/Components/Icons/BellIcon.vue';
import CheckIcon from '@/Components/Icons/CheckIcon.vue';
import ClockIcon from '@/Components/Icons/ClockIcon.vue';
import UsersIcon from '@/Components/Icons/UsersIcon.vue';
import XMarkIcon from '@/Components/Icons/XMarkIcon.vue';
import { formatarData } from '@/utils/paeTela';

const props = defineProps({
  // Leitura do fluxo vinda do backend (AcompanhamentoProtocolo).
  acompanhamento: { type: Object, default: null },
  notificacoes: { type: Array, default: () => [] },
  prazos: { type: Object, default: null },
});

const ROTULO_CICLO = {
  respondido: 'respondido',
  em_analise: 'resposta em análise',
  aberto: 'aguardando resposta',
  vencido: 'prazo vencido',
  encerrado: 'sem resposta',
  futuro: 'não emitido',
};

const etapaAtual = computed(() => props.acompanhamento?.etapas.find((e) => e.ordem === props.acompanhamento.etapa));

const varianteTom = computed(() => ({ erro: 'danger', alerta: 'warning' }[props.acompanhamento?.tom] ?? (props.acompanhamento?.concluido ? 'success' : 'info')));

const ciclosEsgotadosEm = computed(() => props.prazos?.ciclos_esgotados_em ?? null);

const prazoAnalise = computed(() => (props.prazos?.limite_analise ? formatarData(props.prazos.limite_analise) : null));

// Notificacao e Analise vao e voltam: o ciclo so fecha quando a analise conclui.
const cicloEmAndamento = computed(() => props.acompanhamento?.ciclo_notificacoes === 'em_andamento');
const cicloEncerrado = computed(() => props.acompanhamento?.ciclo_notificacoes === 'encerrado');

const cicloAberto = computed(() => {
  const ultima = props.notificacoes.at(-1);
  return ultima && !ultima.dt_devolutiva && !ultima.dt_encerramento ? ultima : null;
});

// A ultima resposta segue em analise enquanto o ciclo nao fecha: pode vir outro ciclo.
function estadoDoCiclo(n, ultima) {
  if (n.dt_devolutiva) return ultima && cicloEmAndamento.value ? 'em_analise' : 'respondido';
  if (n.dt_encerramento) return 'encerrado';
  return n.vencida ? 'vencido' : 'aberto';
}

// Cada devolutiva abre uma versao do processo (-001, -002...): o ciclo diz em qual foi emitido.
function sufixoDaVersao(n) {
  return n.num_protocolo?.split('-').pop() ?? null;
}

// Com ciclo emitido em outra versao, cada circulo diz a sua.
const variasVersoes = computed(() => props.notificacoes.some((n) => n.num_protocolo && !n.desta_versao));

function dicaDoCiclo(n) {
  const dilacao = n.dias_dilacao > 0 ? ` (com ${n.dias_dilacao} dias de dilação)` : '';
  const versao = n.num_protocolo ? ` · versão ${n.num_protocolo}` : '';
  return `SEI ${n.num_sei} · notificado em ${formatarData(n.dt_notificacao)} · prazo ${formatarData(n.prazo_final)}${dilacao}${versao}`;
}

// Os ciclos emitidos e, ate o limite automatico, os que ainda podem vir.
const ciclos = computed(() => {
  const emitidos = props.notificacoes.map((n, i, todas) => ({
    numero: n.ciclo,
    estado: estadoDoCiclo(n, i === todas.length - 1),
    dica: dicaDoCiclo(n),
    versao: sufixoDaVersao(n),
  }));
  const limite = props.acompanhamento?.max_ciclos_automaticos ?? 0;
  const futuros = Array.from({ length: Math.max(0, limite - emitidos.length) }, (_, i) => ({
    numero: emitidos.length + i + 1,
    estado: 'futuro',
    dica: 'Ciclo ainda não emitido',
  }));
  return [...emitidos, ...futuros];
});

const resumoCiclo = computed(() => {
  if (cicloEncerrado.value) {
    return 'Ciclo de notificações encerrado: a análise foi concluída.';
  }
  if (ciclosEsgotadosEm.value) {
    return `Ciclos automáticos esgotados em ${formatarData(ciclosEsgotadosEm.value)}: a próxima notificação é decisão da CEDEC.`;
  }
  if (cicloAberto.value) {
    const prazo = formatarData(cicloAberto.value.prazo_final);
    return cicloAberto.value.vencida
      ? `O ${cicloAberto.value.ciclo}º ciclo venceu em ${prazo} sem resposta do empreendedor.`
      : `O empreendedor tem até ${prazo} para responder o ${cicloAberto.value.ciclo}º ciclo.`;
  }
  if (!props.notificacoes.length) {
    return 'Nenhuma notificação emitida para este protocolo.';
  }
  const ultima = props.notificacoes.at(-1);
  if (cicloEmAndamento.value) {
    return ultima.dt_devolutiva
      ? `O empreendedor respondeu o ${ultima.ciclo}º ciclo e a resposta está em análise. Até a análise ser concluída, pode haver outro ciclo.`
      : `A CEDEC encerrou a espera do ${ultima.ciclo}º ciclo sem resposta. Até a análise ser concluída, pode haver outro ciclo.`;
  }
  return ultima.dt_devolutiva
    ? 'Sem ciclo em aberto: a última notificação já foi respondida.'
    : 'A CEDEC encerrou a espera sem resposta do empreendedor.';
});

function emAndamento(etapa) {
  return etapa.value === 'notificacao' && cicloEmAndamento.value;
}

function concluida(etapa) {
  const atual = props.acompanhamento.etapa;
  return etapa.ordem < atual || (etapa.ordem === atual && props.acompanhamento.concluido);
}

function classeEtapa(etapa) {
  if (emAndamento(etapa)) return 'bg-amber-500 text-white ring-4 ring-amber-500/20';
  if (concluida(etapa)) return 'bg-emerald-600 text-white';
  if (etapa.ordem !== props.acompanhamento.etapa) return 'bg-slate-200 text-slate-500 dark:bg-slate-700/60 dark:text-slate-400';

  return {
    erro: 'bg-red-600 text-white ring-4 ring-red-500/20',
    alerta: 'bg-amber-500 text-white ring-4 ring-amber-500/20',
  }[props.acompanhamento.tom] ?? 'bg-blue-600 text-white ring-4 ring-blue-500/20';
}

// Mesmas cores das etapas acima: verde fechou, amarelo em andamento, vermelho venceu.
function classeCiclo(estado) {
  return {
    respondido: 'bg-emerald-600 text-white',
    em_analise: 'bg-amber-500 text-white ring-4 ring-amber-500/20',
    aberto: 'bg-amber-500 text-white ring-4 ring-amber-500/20',
    vencido: 'bg-red-600 text-white ring-4 ring-red-500/20',
    encerrado: 'bg-slate-500 text-white dark:bg-slate-600',
    futuro: 'bg-slate-200 text-slate-500 dark:bg-slate-700/60 dark:text-slate-400',
  }[estado];
}

function classeRotuloCiclo(estado) {
  return {
    em_analise: 'font-medium text-amber-700 dark:text-amber-300',
    aberto: 'font-medium text-amber-700 dark:text-amber-300',
    vencido: 'font-medium text-red-700 dark:text-red-300',
  }[estado] ?? 'modal-serie-apoio';
}
</script>
