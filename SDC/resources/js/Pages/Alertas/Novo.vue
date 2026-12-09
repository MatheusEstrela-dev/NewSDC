<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import NovoTemplate from '@/Templates/Alertas/NovoTemplate.vue';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
  canais: { type: Array, required: true },
  dominios: { type: Object, required: true },
  niveisRotulo: { type: Object, default: () => ({}) },
  modelosMensagem: { type: Object, default: () => ({}) },
  limiteMb: { type: Number, default: 20 },
  bbox: { type: Object, default: null },
  disparoHabilitado: { type: Boolean, default: false },
});
</script>

<template>
  <NovoTemplate
    :canais="canais"
    :dominios="dominios"
    :niveis-rotulo="niveisRotulo"
    :modelos-mensagem="modelosMensagem"
    :limite-mb="limiteMb"
    :bbox="bbox"
    :disparo-habilitado="disparoHabilitado"
  />
</template>
