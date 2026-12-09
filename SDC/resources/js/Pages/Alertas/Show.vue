<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ShowTemplate from '@/Templates/Alertas/ShowTemplate.vue';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
  alerta: { type: Object, required: true },
  bbox: { type: Object, default: null },
  cor: { type: String, default: '#dc2626' },
  disparoHabilitado: { type: Boolean, default: false },
  motivoBloqueio: { type: String, default: null },
});
</script>

<template>
  <ShowTemplate
    :alerta="alerta"
    :bbox="bbox"
    :cor="cor"
    :disparo-habilitado="disparoHabilitado"
    :motivo-bloqueio="motivoBloqueio"
  />
</template>
