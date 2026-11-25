<script setup>
/**
 * Barra de dentro de uma pasta de categoria: busca por texto e filtro por
 * situacao. Voltar para as pastas e pela trilha do topo (nao se repete aqui).
 * As opcoes do filtro vem de quem usa, so com as situacoes que existem na lista.
 */
import SearchInput from '@/Components/Atoms/Input/SearchInput.vue';

defineProps({
  busca: { type: String, default: '' },
  // [{ chave, rotulo, total }]; a primeira costuma ser "Todas".
  opcoes: { type: Array, default: () => [] },
  situacao: { type: String, default: 'todas' },
  placeholder: { type: String, default: 'Buscar capacitação...' },
  total: { type: String, default: '' },
});

defineEmits(['update:busca', 'update:situacao']);
</script>

<template>
  <div class="mb-5 flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3 dark:border-slate-700/60 dark:bg-slate-800/60">
    <div class="w-full sm:max-w-xs sm:flex-1">
      <SearchInput :model-value="busca" size="sm" :placeholder="placeholder" @update:model-value="$emit('update:busca', $event)" />
    </div>

    <div v-if="opcoes.length > 1" class="flex min-w-0 max-w-full items-center gap-2 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="group" aria-label="Filtrar por situação">
      <button
        v-for="opcao in opcoes"
        :key="opcao.chave"
        type="button"
        class="inline-flex min-h-[44px] shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-3 py-1 text-xs font-medium transition-colors sm:min-h-0"
        :class="situacao === opcao.chave
          ? 'border-blue-600 bg-blue-600 text-white'
          : 'border-slate-300 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700'"
        :aria-pressed="situacao === opcao.chave"
        @click="$emit('update:situacao', opcao.chave)"
      >
        {{ opcao.rotulo }}
        <span class="tabular-nums opacity-80">{{ opcao.total }}</span>
      </button>
    </div>

    <span v-if="total" class="ml-auto rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-700 dark:text-slate-300">{{ total }}</span>
  </div>
</template>
