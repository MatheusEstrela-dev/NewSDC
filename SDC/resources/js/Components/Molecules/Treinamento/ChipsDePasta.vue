<script setup>
/**
 * Chips de pasta (categoria de oferta) da lista de capacitacoes: "Todas" mais uma
 * por pasta, com o total. Emite `escolher` com a pasta (ou null para "Todas"); quem usa
 * decide se filtra a lista ou navega (a pasta com `url`, como a Biblioteca, navega).
 */
import { computed } from 'vue';

const props = defineProps({
  // [{ valor, rotulo, total, ativa, url, em_breve }]; as "em breve" nao viram chip.
  pastas: { type: Array, default: () => [] },
});

defineEmits(['escolher']);

const visiveis = computed(() => props.pastas.filter((p) => !p.em_breve));
const nenhumaAtiva = computed(() => !visiveis.value.some((p) => p.ativa));
// "Todas" conta so capacitacoes: a pasta que navega (Biblioteca) traz total de materiais e fica fora da soma.
const totalGeral = computed(() => visiveis.value.filter((p) => !p.url).reduce((soma, p) => soma + Number(p.total ?? 0), 0));

const BASE = 'inline-flex min-h-[44px] items-center gap-1.5 whitespace-nowrap rounded-full border px-3 py-1 text-xs font-medium transition-colors sm:min-h-0';
const ATIVO = 'border-blue-600 bg-blue-600 text-white';
const INATIVO = 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700';
</script>

<template>
  <div v-if="visiveis.length" class="flex flex-wrap items-center gap-2" role="group" aria-label="Filtrar por pasta">
    <button type="button" :class="[BASE, nenhumaAtiva ? ATIVO : INATIVO]" :aria-pressed="nenhumaAtiva" @click="$emit('escolher', null)">
      Todas
      <span class="tabular-nums opacity-80">{{ totalGeral }}</span>
    </button>
    <button
      v-for="pasta in visiveis"
      :key="pasta.valor"
      type="button"
      :class="[BASE, pasta.ativa ? ATIVO : INATIVO]"
      :aria-pressed="pasta.ativa"
      @click="$emit('escolher', pasta)"
    >
      {{ pasta.rotulo }}
      <span class="tabular-nums opacity-80">{{ pasta.total }}</span>
    </button>
  </div>
</template>
