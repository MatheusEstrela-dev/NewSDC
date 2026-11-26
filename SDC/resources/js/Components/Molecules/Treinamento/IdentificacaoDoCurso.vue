<script setup>
/**
 * Linha pequena "#id · criado em dd/mm/aaaa" sob o titulo da capacitacao: separa
 * dois cursos com o mesmo nome. Os dois textos vem prontos do cartao.
 */
import { computed } from 'vue';

const props = defineProps({
  numero: { type: String, default: '' },
  criadoEm: { type: String, default: '' },
});

const texto = computed(() => [props.numero, props.criadoEm ? `criado em ${props.criadoEm}` : ''].filter(Boolean).join(' · '));
</script>

<template>
  <p v-if="texto" class="text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ texto }}</p>
</template>
