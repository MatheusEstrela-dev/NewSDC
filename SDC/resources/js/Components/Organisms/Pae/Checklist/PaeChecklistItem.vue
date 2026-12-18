<template>
  <div class="min-w-0 space-y-3 border-b border-slate-200 py-4 last:border-b-0 dark:border-slate-700" :class="destaque">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
      <div class="min-w-0 space-y-1">
        <p class="text-sm text-slate-800 dark:text-slate-100">
          <span class="mr-2 font-mono text-xs font-semibold text-slate-500 dark:text-slate-400">{{ item.codigo }}</span>{{ item.texto }}
        </p>
        <p class="break-words text-xs text-slate-500 dark:text-slate-400">Base: {{ item.base }}</p>
      </div>
    </div>

    <div v-if="item.tipo !== 'texto'" class="flex flex-wrap items-center gap-2">
      <div v-if="item.tipo === 'resposta'" class="inline-flex overflow-hidden rounded-lg border border-slate-300 dark:border-slate-600" role="radiogroup" :aria-label="`Resposta do item ${item.codigo}`">
        <button
          v-for="opcao in OPCOES"
          :key="opcao.valor"
          type="button"
          role="radio"
          :aria-checked="modelValue.resposta === opcao.valor"
          :disabled="somenteLeitura"
          class="px-3 py-1.5 text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:cursor-not-allowed [&:not(:first-child)]:border-l [&:not(:first-child)]:border-slate-300 dark:[&:not(:first-child)]:border-slate-600"
          :class="modelValue.resposta === opcao.valor ? corDaOpcao(opcao.valor) : 'bg-white text-slate-600 hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800'"
          @click="alternarResposta(opcao.valor)"
        >{{ opcao.rotulo }}</button>
      </div>
      <label v-else class="inline-flex cursor-pointer items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
        <input type="checkbox" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 dark:border-slate-600 dark:bg-slate-900" :checked="modelValue.resposta === 'sim'" :disabled="somenteLeitura" @change="emitir({ resposta: $event.target.checked ? 'sim' : null })">
        Marcar esta conclusão
      </label>

      <button v-if="!observacaoAberta && !somenteLeitura" type="button" class="text-sm font-medium text-blue-700 hover:underline dark:text-blue-300" @click="abrirObservacao = true">
        Adicionar observação
      </button>
    </div>

    <FormTextarea
      v-if="observacaoAberta"
      :model-value="modelValue.observacao"
      :label="rotuloObservacao"
      :rows="item.tipo === 'texto' ? 5 : 2"
      :maxlength="item.limite"
      :disabled="somenteLeitura"
      :placeholder="pendente ? 'O que precisa ser corrigido ou complementado pelo empreendedor' : ''"
      :hint="semDescricao ? 'Obrigatório para o protocolo avançar de etapa.' : ''"
      @update:model-value="emitir({ observacao: $event })"
    />

    <!-- O checklist recomeca a cada ciclo: a resposta da versao anterior fica ao lado, so para consulta. -->
    <p v-if="anterior" class="break-words rounded-md bg-slate-50 px-2.5 py-1.5 text-xs text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
      <span class="font-medium">Ciclo anterior ({{ item.anterior.versao }}):</span>
      {{ anterior }}
    </p>

    <p v-if="erro" class="text-xs text-red-600 dark:text-red-300">{{ erro }}</p>
    <p v-if="item.atualizado_por && !alterado" class="text-xs text-slate-400 dark:text-slate-500">{{ item.atualizado_por }} · {{ formatarDataHora(item.atualizado_em) }}</p>
  </div>
</template>

<script setup>
import FormTextarea from '@/Components/Molecules/Form/FormTextarea.vue';
import { computed, ref } from 'vue';
import { ehPendencia, faltaDescricao } from '@/Composables/pae/usePaeChecklist';
import { formatarDataHora } from '@/utils/paeTela';

const props = defineProps({
  item: { type: Object, required: true },
  modelValue: { type: Object, required: true },
  somenteLeitura: { type: Boolean, default: false },
  alterado: { type: Boolean, default: false },
  erro: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue']);

const OPCOES = [
  { valor: 'sim', rotulo: 'Sim' },
  { valor: 'nao', rotulo: 'Não' },
  { valor: 'nao_aplicavel', rotulo: 'Não se aplica' },
];

// Vermelho e a resposta que gera pendencia neste item, seja "Nao" ou "Sim".
function corDaOpcao(valor) {
  if (valor === 'nao_aplicavel') return 'bg-slate-600 text-white dark:bg-slate-500';
  if (!props.item.desfavoravel) return 'bg-blue-600 text-white';
  return valor === props.item.desfavoravel ? 'bg-red-600 text-white' : 'bg-green-600 text-white';
}

const pendente = computed(() => ehPendencia(props.item, props.modelValue));
const semDescricao = computed(() => faltaDescricao(props.item, props.modelValue));
const abrirObservacao = ref(false);
const observacaoAberta = computed(() => props.item.tipo === 'texto'
  || abrirObservacao.value
  || pendente.value
  || props.modelValue.resposta === 'nao_aplicavel'
  || !!props.modelValue.observacao);
const rotuloObservacao = computed(() => {
  if (props.item.tipo === 'texto') return props.item.texto;
  if (pendente.value) return 'Pendência';
  return props.modelValue.resposta === 'nao_aplicavel' ? 'Justificativa' : 'Observação';
});
const destaque = computed(() => (pendente.value ? 'bg-red-50/60 -mx-4 px-4 dark:bg-red-500/5' : ''));

// Resposta e observacao que o item teve na versao anterior do processo.
const anterior = computed(() => {
  const { resposta, observacao } = props.item.anterior ?? {};
  const marcada = props.item.tipo === 'marcacao' ? 'Marcada' : OPCOES.find((opcao) => opcao.valor === resposta)?.rotulo;
  const partes = [resposta ? marcada : null, observacao].filter(Boolean);
  return partes.length ? partes.join(' · ') : '';
});

function emitir(parcial) {
  emit('update:modelValue', { ...props.modelValue, ...parcial });
}

// Clicar de novo na resposta marcada limpa o item.
function alternarResposta(valor) {
  emitir({ resposta: props.modelValue.resposta === valor ? null : valor });
}
</script>
