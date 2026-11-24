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
    default: () => ({ tipos: [], categorias: [] }),
  },
  publicos: {
    type: Array,
    default: () => [],
  },
  municipios: {
    type: Array,
    default: () => [],
  },
  cursos: {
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
  <TreinamentoEditTemplate :cursos="cursos" :treinamento="treinamento" :filter-options="filterOptions" :publicos="publicos" :municipios="municipios" :modo-options="modoOptions" :redec-options="redecOptions" :lista_vip_total="lista_vip_total" />
</template>
