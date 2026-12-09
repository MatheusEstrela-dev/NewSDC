<script setup>
import { computed } from 'vue';

const props = defineProps({
  status: { type: String, required: true },
  rotulo: { type: String, default: '' },
});

// Cor de UI nunca vem do enum PHP (Tailwind nao escaneia app/**/*.php): o
// backend manda o valor cru e o mapeamento fica aqui, como no Plantao.
const CLASSES = {
  rascunho: 'bg-slate-500/15 text-slate-600 dark:text-slate-300 ring-1 ring-slate-500/25',
  disparando: 'bg-sky-500/15 text-sky-600 dark:text-sky-400 ring-1 ring-sky-500/25',
  disparado: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 ring-1 ring-emerald-500/25',
  parcial: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 ring-1 ring-amber-500/25',
  falhou: 'bg-red-500/15 text-red-600 dark:text-red-400 ring-1 ring-red-500/25',
  cancelado: 'bg-slate-500/15 text-slate-500 dark:text-slate-400 ring-1 ring-slate-500/25 line-through',
};

const ROTULOS = {
  rascunho: 'Rascunho',
  disparando: 'Disparando',
  disparado: 'Disparado',
  parcial: 'Parcial',
  falhou: 'Falhou',
  cancelado: 'Cancelado',
};

const classes = computed(() => CLASSES[props.status] ?? CLASSES.rascunho);
const texto = computed(() => props.rotulo || ROTULOS[props.status] || props.status);
</script>

<template>
  <span :class="classes" class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider">
    {{ texto }}
  </span>
</template>
