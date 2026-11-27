<template>
  <div class="flex justify-between gap-3" :class="icon || subtitle ? 'items-start' : 'items-center'">
    <div class="flex min-w-0 items-start gap-3">
      <span
        v-if="icon"
        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-500/15 text-blue-600 dark:text-blue-400"
      >
        <component :is="icon" class="h-5 w-5" aria-hidden="true" />
      </span>
      <div class="min-w-0">
        <h3 class="text-lg font-semibold text-slate-900 dark:text-slate-100">{{ title }}</h3>
        <p v-if="subtitle" class="truncate text-sm text-slate-500 dark:text-slate-400">{{ subtitle }}</p>
      </div>
    </div>
    <!-- Alvo de 40px no toque; o -m-2 devolve o espaco para o icone ficar alinhado. -->
    <button
      type="button"
      class="-m-2 flex h-10 w-10 shrink-0 items-center justify-center rounded-lg text-slate-400 transition-colors hover:text-slate-600 dark:hover:text-slate-200"
      aria-label="Fechar"
      @click="$emit('close')"
    >
      <XMarkIcon class="h-5 w-5" aria-hidden="true" />
    </button>
  </div>
</template>

<script setup>
import { XMarkIcon } from '@heroicons/vue/24/outline';

defineProps({
  title: { type: String, required: true },
  // Opcionais: linha de contexto sob o titulo e icone em selo a esquerda.
  subtitle: { type: String, default: '' },
  icon: { type: [Object, Function], default: null },
});
defineEmits(['close']);
</script>
