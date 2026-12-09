<script setup>
import SectionCard from '@/Components/Atoms/Card/SectionCard.vue';
import { CheckIcon } from '@heroicons/vue/24/outline';

/**
 * Cartao de um passo da criacao do alerta.
 *
 * O numero vira um check quando o passo fecha: a tela e longa no celular, e o
 * operador precisa ver de relance o que ainda falta sem ler o resumo no fim.
 */
defineProps({
  numero: { type: [Number, String], default: null },
  titulo: { type: String, required: true },
  descricao: { type: String, default: '' },
  concluido: { type: Boolean, default: false },
});
</script>

<template>
  <SectionCard>
    <header class="mb-5 flex items-start gap-3">
      <span
        v-if="numero !== null"
        :class="concluido
          ? 'bg-emerald-500 text-white'
          : 'bg-blue-600 text-white dark:bg-blue-500'"
        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold transition-colors"
        :aria-label="concluido ? `Passo ${numero} concluído` : `Passo ${numero}`"
      >
        <CheckIcon v-if="concluido" class="h-4 w-4" />
        <template v-else>{{ numero }}</template>
      </span>

      <div class="min-w-0 flex-1">
        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ titulo }}</h2>
        <p v-if="descricao" class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ descricao }}</p>
      </div>

      <div v-if="$slots.acao" class="shrink-0">
        <slot name="acao" />
      </div>
    </header>

    <slot />
  </SectionCard>
</template>
