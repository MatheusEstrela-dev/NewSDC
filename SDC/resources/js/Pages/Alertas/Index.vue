<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import IndexTemplate from '@/Templates/Alertas/IndexTemplate.vue';
import { router } from '@inertiajs/vue3';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
  alertas: { type: Object, default: () => ({ data: [] }) },
  canais: { type: Array, default: () => [] },
  contagens: { type: Object, default: () => ({}) },
  filtros: { type: Object, default: () => ({}) },
});

/*
 * Filtro e pagina vao na query string, entao F5 e link compartilhado mantem o
 * recorte. Status vazio e pagina 1 saem da URL. O status vai por virgula
 * porque um card junta dois (AlertaController::index).
 */
function filtrar({ status = [], page = 1 } = {}) {
  router.get(
    route('alertas.index'),
    {
      status: status.length ? status.join(',') : undefined,
      page: page > 1 ? page : undefined,
    },
    { preserveState: true, preserveScroll: true, replace: true, only: ['alertas', 'contagens', 'filtros'] },
  );
}
</script>

<template>
  <IndexTemplate
    :alertas="alertas"
    :canais="canais"
    :contagens="contagens"
    :filtros="filtros"
    @filtrar="filtrar"
  />
</template>
