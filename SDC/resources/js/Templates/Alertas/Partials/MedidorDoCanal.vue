<script setup>
import { computed } from 'vue';

/**
 * Ocupacao da mensagem num canal: rotulo, contagem por extenso, limite do
 * canal e uma barra. A barra e redundante com o texto de proposito: o texto
 * diz o numero, a barra diz de relance quanto falta para estourar.
 */
const props = defineProps({
  rotulo: { type: String, required: true },
  // Contagem por extenso, ex.: "122 caracteres, 2 SMS".
  resumo: { type: String, required: true },
  // Limite configurado do canal, ex.: "Limite: 1 SMS".
  limite: { type: String, required: true },
  ocupado: { type: Number, default: 0 },
  capacidade: { type: Number, default: 1 },
  estourou: { type: Boolean, default: false },
});

const percentual = computed(() => Math.min(100, Math.round((props.ocupado / Math.max(1, props.capacidade)) * 100)));

const corDaBarra = computed(() => {
  if (props.estourou) {
    return 'bg-red-500';
  }

  return percentual.value >= 85 ? 'bg-amber-500' : 'bg-emerald-500';
});
</script>

<template>
  <div
    :class="estourou
      ? 'border-red-300 bg-red-50/60 dark:border-red-800 dark:bg-red-900/10'
      : 'border-slate-200 bg-slate-50 dark:border-slate-700/50 dark:bg-slate-800/40'"
    class="rounded-lg border px-3 py-2.5"
  >
    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
      <p class="min-w-0 text-sm text-slate-700 dark:text-slate-200">
        <span class="font-semibold text-slate-900 dark:text-slate-100">{{ rotulo }}</span>
        <span class="mx-1.5 text-slate-300 dark:text-slate-600">|</span>
        <span class="tabular-nums">{{ resumo }}</span>
      </p>
      <span
        :class="estourou ? 'text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400'"
        class="text-xs font-medium"
      >
        {{ limite }}
      </span>
    </div>

    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" aria-hidden="true">
      <div :class="corDaBarra" class="h-full rounded-full transition-all duration-300" :style="{ width: `${percentual}%` }" />
    </div>

    <div v-if="$slots.default" class="mt-2 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
      <slot />
    </div>
  </div>
</template>
