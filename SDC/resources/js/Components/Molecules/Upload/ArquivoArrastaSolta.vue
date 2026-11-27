<script setup>
/**
 * Arrastar e soltar (ou clicar) para UM arquivo, no visual dos anexos do PAE. Confere extensao
 * e tamanho no cliente (o servidor confere de novo) e devolve o arquivo por v-model; com arquivo
 * escolhido, mostra nome e tamanho e deixa tirar.
 */
import { ArrowUpTrayIcon, DocumentIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import { computed, ref } from 'vue';
import { formatFileSize } from '@/utils/fileTypes';

const props = defineProps({
  arquivo: { type: Object, default: null },
  // Extensoes aceitas, sem ponto ('pdf'); vazio aceita qualquer uma.
  extensoes: { type: Array, default: () => [] },
  tamanhoMaximoMb: { type: Number, default: 50 },
  titulo: { type: String, default: 'Arraste o arquivo para cá' },
  dica: { type: String, default: '' },
  // Arquivo que o registro ja tem (edicao): aparece ate outro ser escolhido.
  arquivoAtual: { type: String, default: '' },
  // Linha extra sob o arquivo escolhido (ex.: paginas lidas do PDF).
  detalhe: { type: String, default: '' },
  desabilitada: { type: Boolean, default: false },
});

const emit = defineEmits(['update:arquivo', 'erro']);

const seletor = ref(null);
const arrastando = ref(false);
const aceitos = computed(() => props.extensoes.map((extensao) => `.${extensao}`).join(',') || undefined);

function abrirSeletor() {
  if (!props.desabilitada) seletor.value?.click();
}

function escolher(evento) {
  entregar(evento.target.files?.[0]);
  evento.target.value = '';
}

function soltar(evento) {
  arrastando.value = false;
  if (!props.desabilitada) entregar(evento.dataTransfer?.files?.[0]);
}

function entregar(arquivo) {
  if (!arquivo) return;

  const extensao = arquivo.name.split('.').pop()?.toLowerCase() ?? '';
  if (props.extensoes.length && !props.extensoes.includes(extensao)) {
    emit('erro', `Formato não aceito: envie ${props.extensoes.map((e) => e.toUpperCase()).join(', ')}.`);
    return;
  }
  if (arquivo.size > props.tamanhoMaximoMb * 1024 * 1024) {
    emit('erro', `O arquivo passa de ${props.tamanhoMaximoMb} MB.`);
    return;
  }

  emit('update:arquivo', arquivo);
}
</script>

<template>
  <div>
    <div
      v-if="!arquivo"
      role="button"
      tabindex="0"
      :aria-disabled="desabilitada"
      class="flex flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed px-4 py-7 text-center transition-colors sm:px-6"
      :class="[
        desabilitada ? 'cursor-not-allowed opacity-60' : 'cursor-pointer',
        arrastando
          ? 'border-blue-500 bg-blue-500/10'
          : 'border-slate-300 bg-slate-50 hover:border-blue-500/60 dark:border-slate-700 dark:bg-slate-900/40',
      ]"
      @click="abrirSeletor"
      @keydown.enter.prevent="abrirSeletor"
      @keydown.space.prevent="abrirSeletor"
      @dragover.prevent="arrastando = !desabilitada"
      @dragleave.prevent="arrastando = false"
      @drop.prevent="soltar"
    >
      <span class="flex h-12 w-12 items-center justify-center rounded-full bg-blue-500/15 text-blue-500">
        <ArrowUpTrayIcon class="h-6 w-6" aria-hidden="true" />
      </span>
      <p class="text-sm font-semibold text-slate-900 dark:text-white">
        {{ arrastando ? 'Solte para adicionar' : titulo }}
      </p>
      <p class="text-xs text-slate-500 dark:text-slate-400">
        ou <span class="font-semibold text-blue-600 dark:text-blue-400">clique para escolher</span>
      </p>
      <p v-if="dica" class="text-xs text-slate-500 dark:text-slate-500">{{ dica }}</p>
      <p v-if="arquivoAtual" class="mt-1 max-w-full truncate rounded-full bg-slate-200/70 px-3 py-0.5 text-xs text-slate-600 dark:bg-slate-700/70 dark:text-slate-300">
        Atual: {{ arquivoAtual }}
      </p>
    </div>

    <div
      v-else
      class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-800/50"
    >
      <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-lg bg-blue-500/15 text-blue-500">
        <DocumentIcon class="h-5 w-5" aria-hidden="true" />
      </span>
      <div class="min-w-0 flex-1">
        <p class="truncate text-sm font-semibold text-slate-900 dark:text-white" :title="arquivo.name">{{ arquivo.name }}</p>
        <p class="text-xs text-slate-500 dark:text-slate-400">
          {{ formatFileSize(arquivo.size) }}<template v-if="detalhe"> · {{ detalhe }}</template>
        </p>
      </div>
      <button
        type="button"
        class="flex-shrink-0 rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-red-500 disabled:opacity-40 dark:hover:bg-slate-700"
        :title="`Tirar ${arquivo.name}`"
        :disabled="desabilitada"
        @click="emit('update:arquivo', null)"
      >
        <XMarkIcon class="h-4 w-4" aria-hidden="true" />
      </button>
    </div>

    <input ref="seletor" type="file" class="hidden" :accept="aceitos" @change="escolher">
  </div>
</template>
