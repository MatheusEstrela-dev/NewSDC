<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TreinamentoCreateTemplate from '@/Templates/Treinamento/TreinamentoCreateTemplate.vue';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
  filterOptions: {
    type: Object,
    default: () => ({ tipos: [], modalidades: [] }),
  },
  padroes: {
    type: Object,
    default: () => ({}),
  },
  publicos: {
    type: Array,
    default: () => [],
  },
  municipios: {
    type: Array,
    default: () => [],
  },
  pastas: {
    type: Array,
    default: () => [],
  },
  modoOptions: {
    type: Array,
    default: () => [],
  },
  redecOptions: {
    type: Array,
    default: () => [],
  },
});
</script>

<template>
  <TreinamentoCreateTemplate :pastas="pastas" :filter-options="filterOptions" :publicos="publicos" :municipios="municipios" :modo-options="modoOptions" :redec-options="redecOptions" :padroes="padroes" />
</template>
