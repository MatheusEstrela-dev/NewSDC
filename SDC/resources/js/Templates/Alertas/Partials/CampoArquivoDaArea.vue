<script setup>
import { computed, ref } from 'vue';
import { ArrowPathIcon, CloudArrowUpIcon, DocumentTextIcon } from '@heroicons/vue/24/outline';

/**
 * Escolha do KML/KMZ da area: clique ou arraste.
 *
 * Nao usa o Molecules/Upload/DropZone porque ele e multiplo por padrao, tem
 * cores so do tema escuro (texto slate-200 sumiria no claro) e p-12 fixo, alto
 * demais para dividir a coluna com o mapa. Aqui e um arquivo so, e depois de
 * escolhido o campo encolhe para uma linha que mostra o arquivo e deixa trocar.
 *
 * O input continua nativo (sr-only) e o <label> o aciona: teclado, leitor de
 * tela e o seletor do celular funcionam sem codigo extra.
 */
const props = defineProps({
  inputId: { type: String, default: 'alerta-arquivo-area' },
  nomeArquivo: { type: String, default: '' },
  // Linha de apoio abaixo do nome (nome do documento dentro do KML, por exemplo).
  detalhe: { type: String, default: '' },
  carregando: { type: Boolean, default: false },
  erro: { type: String, default: '' },
  limiteMb: { type: Number, default: 20 },
  accept: { type: String, default: '.kml,.kmz' },
});

const emit = defineEmits(['selecionado']);

const arrastando = ref(false);

const temArquivo = computed(() => Boolean(props.nomeArquivo));

const classesDaBorda = computed(() => {
  if (arrastando.value) {
    return 'border-blue-500 bg-blue-50 dark:border-blue-400 dark:bg-blue-500/10';
  }

  if (props.erro) {
    return 'border-red-400 bg-red-50/60 dark:border-red-500/60 dark:bg-red-500/5';
  }

  return temArquivo.value
    ? 'border-slate-200 bg-white hover:border-blue-400 dark:border-slate-700/60 dark:bg-slate-800/40 dark:hover:border-blue-500'
    : 'border-slate-300 bg-slate-50 hover:border-blue-400 hover:bg-blue-50/40 dark:border-slate-600 dark:bg-slate-800/40 dark:hover:border-blue-500 dark:hover:bg-blue-500/5';
});

function entregar(arquivo) {
  if (arquivo && !props.carregando) {
    emit('selecionado', arquivo);
  }
}

function aoEscolher(evento) {
  entregar(evento.target.files?.[0]);
  // Zera o input: sem isso, escolher de novo o MESMO arquivo (depois de
  // corrigir e reexportar com o mesmo nome) nao dispara change.
  evento.target.value = '';
}

function aoSoltar(evento) {
  arrastando.value = false;
  entregar(evento.dataTransfer?.files?.[0]);
}
</script>

<template>
  <div>
    <input
      :id="inputId"
      type="file"
      class="peer sr-only"
      :accept="accept"
      :disabled="carregando"
      @change="aoEscolher"
    >

    <label
      :for="inputId"
      :class="[
        classesDaBorda,
        carregando ? 'cursor-wait opacity-80' : 'cursor-pointer',
        temArquivo
          ? 'min-h-[64px] items-center gap-3 border px-3 py-2.5'
          : 'min-h-[132px] flex-col items-center justify-center gap-2 border-2 border-dashed px-4 py-6 text-center',
      ]"
      class="flex w-full min-w-0 rounded-xl transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-focus-visible:ring-offset-2 dark:peer-focus-visible:ring-offset-slate-900"
      @dragover.prevent="arrastando = true"
      @dragleave.prevent="arrastando = false"
      @drop.prevent="aoSoltar"
    >
      <!-- Sem arquivo: area de soltar -->
      <template v-if="!temArquivo">
        <span class="flex h-11 w-11 items-center justify-center rounded-full bg-blue-100 text-blue-600 dark:bg-blue-500/15 dark:text-blue-400">
          <CloudArrowUpIcon class="h-6 w-6" />
        </span>
        <span class="text-sm font-semibold text-slate-800 dark:text-slate-100">
          {{ arrastando ? 'Solte o arquivo aqui' : 'Escolha ou arraste o arquivo da área' }}
        </span>
        <span class="max-w-sm text-xs text-slate-500 dark:text-slate-400">
          KML ou KMZ do polígono do boletim, como sai do ArcGIS, QGIS ou Google Earth. Até {{ limiteMb }} MB.
        </span>
      </template>

      <!-- Com arquivo: linha compacta, o clique troca o arquivo -->
      <template v-else>
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-600 dark:bg-blue-500/15 dark:text-blue-400">
          <ArrowPathIcon v-if="carregando" class="h-5 w-5 animate-spin" />
          <DocumentTextIcon v-else class="h-5 w-5" />
        </span>
        <span class="min-w-0 flex-1">
          <span class="block truncate text-sm font-medium text-slate-800 dark:text-slate-100" :title="nomeArquivo">{{ nomeArquivo }}</span>
          <span class="block truncate text-xs text-slate-500 dark:text-slate-400">
            {{ carregando ? 'Calculando a área...' : (erro ? 'Não foi possível usar este arquivo' : (detalhe || 'Área lida')) }}
          </span>
        </span>
        <span v-if="!carregando" class="shrink-0 text-xs font-semibold text-blue-600 dark:text-blue-400">Trocar</span>
      </template>
    </label>

    <p v-if="erro" class="mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ erro }}</p>
  </div>
</template>
