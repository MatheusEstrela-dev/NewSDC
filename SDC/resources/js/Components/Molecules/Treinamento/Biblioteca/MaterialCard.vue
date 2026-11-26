<script setup>
import CapaDoMaterial from '@/Components/Molecules/Treinamento/Biblioteca/CapaDoMaterial.vue';

/*
 * Card de capa da Biblioteca: capa 3:4 em cima, titulo e tipo embaixo. Selecionado
 * ganha destaque (anel e sombra). 'lg' e a versao da faixa de destaques (largura fixa).
 */
defineProps({
  material: { type: Object, required: true },
  selecionado: { type: Boolean, default: false },
  tamanho: { type: String, default: 'md', validator: (v) => ['md', 'lg'].includes(v) },
});

defineEmits(['selecionar']);
</script>

<template>
  <button
    type="button"
    :aria-pressed="selecionado"
    :aria-label="`Ver detalhes de ${material.titulo}`"
    class="group flex min-w-0 flex-col rounded-2xl border bg-white p-2.5 text-left shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:bg-slate-800/80"
    :class="[
      tamanho === 'lg' ? 'w-44 shrink-0 sm:w-56' : 'w-full',
      selecionado
        ? 'border-blue-500 shadow-lg ring-2 ring-blue-500/60 dark:border-blue-400'
        : 'border-slate-200 dark:border-slate-700/60',
    ]"
    @click="$emit('selecionar', material)"
  >
    <div class="aspect-[3/4] w-full overflow-hidden rounded-xl">
      <CapaDoMaterial :material="material" :tamanho="tamanho === 'lg' ? 'lg' : 'md'" />
    </div>
    <h3
      class="mt-2.5 line-clamp-2 text-sm font-semibold leading-snug text-slate-900 dark:text-slate-100"
      :title="material.titulo"
    >
      {{ material.titulo }}
    </h3>
    <p class="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">
      {{ material.tipo_label }}<template v-if="material.extensao"> · {{ material.extensao }}</template>
    </p>
  </button>
</template>
