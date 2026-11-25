<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TreinamentoEditTemplate from '@/Templates/Treinamento/TreinamentoEditTemplate.vue';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
  treinamento: {
    type: Object,
    required: true,
  },
  filterOptions: {
    type: Object,
    default: () => ({ tipos: [], modalidades: [] }),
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
  lista_vip_total: {
    type: Number,
    default: 0,
  },
});
</script>

<template>
  <TreinamentoEditTemplate :pastas="pastas" :treinamento="treinamento" :filter-options="filterOptions" :publicos="publicos" :municipios="municipios" :modo-options="modoOptions" :redec-options="redecOptions" :lista_vip_total="lista_vip_total" />
</template>
